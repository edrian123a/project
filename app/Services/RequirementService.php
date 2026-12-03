<?php

namespace App\Services;

use App\Enums\MemberStatus;
use App\Enums\RequirementScope;
use App\Enums\RequirementStatus;
use App\Exceptions\BusinessRuleException;
use App\Models\GroupSubmission;
use App\Models\IndividualSubmission;
use App\Models\RequirementApprovalHistory;
use App\Models\RequirementAssignment;
use App\Models\Submission;
use App\Models\User;
use App\Notifications\SystemNotification;
use App\Support\StudentProgress;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/**
 * Manages versioned documentary submissions and faculty review.
 */
class RequirementService
{
    public const ALLOWED_MIMES = 'pdf,doc,docx,xls,xlsx,ppt,pptx,jpg,jpeg,png';

    public const MAX_KILOBYTES = 10240;

    public function __construct(
        private ActivityLogger $logger,
        private Notifier $notifier,
        private CertificateService $certificates,
        private ProgressService $progress,
    ) {}

    public function currentSubmission(RequirementAssignment $assignment, User $student): ?Submission
    {
        return $assignment->isGroup()
            ? $assignment->groupSubmissions()->current()->first()
            : $assignment->individualSubmissions()->current()->where('student_id', $student->id)->first();
    }

    public function submit(User $student, RequirementAssignment $assignment, UploadedFile $file, ?string $notes = null): Submission
    {
        $research = $assignment->researchTitle;

        $isMember = $research->members()
            ->where('student_id', $student->id)
            ->where('status', MemberStatus::Active->value)
            ->exists();

        if (! $isMember) {
            throw new BusinessRuleException('Only approved members of this research group can submit its requirements.');
        }

        if ($research->isArchived()) {
            throw new BusinessRuleException('This research title has been archived.');
        }

        return DB::transaction(function () use ($student, $assignment, $file, $notes, $research): Submission {
            $current = $assignment->isGroup()
                ? $assignment->groupSubmissions()->current()->lockForUpdate()->first()
                : $assignment->individualSubmissions()->current()->where('student_id', $student->id)->lockForUpdate()->first();

            if ($current?->status === RequirementStatus::Approved) {
                throw new BusinessRuleException('This requirement has already been approved and can no longer be replaced.');
            }

            if ($current?->status === RequirementStatus::Pending) {
                throw new BusinessRuleException('This requirement is already awaiting faculty review.');
            }

            $path = $file->store("requirements/{$research->code}", 'local');

            $attributes = [
                'research_requirement_assignment_id' => $assignment->id,
                'research_title_id' => $research->id,
                'version' => ($current?->version ?? 0) + 1,
                'file_path' => $path,
                'original_name' => $file->getClientOriginalName(),
                'mime_type' => $file->getMimeType(),
                'file_size' => $file->getSize(),
                'notes' => $notes,
                'status' => RequirementStatus::Pending,
                'is_current' => true,
            ];

            $current?->update(['is_current' => false]);

            $submission = $assignment->isGroup()
                ? GroupSubmission::create($attributes + ['submitted_by' => $student->id])
                : IndividualSubmission::create($attributes + ['student_id' => $student->id]);

            $action = $current ? 'resubmitted' : 'submitted';
            $requirementName = $assignment->requirement->name;

            $this->history($submission, $action, $current?->status, RequirementStatus::Pending, $student);
            $this->logger->log("requirement.{$action}", "{$student->full_name} {$action} \"{$requirementName}\" (v{$submission->version}).", $submission, $research);

            $this->notifier->send($research->faculty, new SystemNotification(
                title: 'New documentary submission',
                message: "{$student->full_name} {$action} \"{$requirementName}\" for {$research->code}.",
                url: route('faculty.requirements.index'),
                category: 'requirement',
                icon: 'bi-file-earmark-arrow-up',
                color: 'warning',
            ));

            return $submission;
        });
    }

    public function approve(Submission $submission, User $faculty, ?string $remarks = null): void
    {
        $this->review($submission, $faculty, RequirementStatus::Approved, $remarks);
    }

    public function returnForRevision(Submission $submission, User $faculty, string $remarks): void
    {
        $this->review($submission, $faculty, RequirementStatus::ForRevision, $remarks);
    }

    private function review(Submission $submission, User $faculty, RequirementStatus $decision, ?string $remarks): void
    {
        DB::transaction(function () use ($submission, $faculty, $decision, $remarks): void {
            $submission = $submission->newQuery()->whereKey($submission->id)->lockForUpdate()->firstOrFail();
            $research = $submission->researchTitle;

            if ($research->faculty_id !== $faculty->id) {
                throw new BusinessRuleException('Only the faculty assigned to this research title can review its requirements.');
            }

            if (! $submission->is_current || $submission->status !== RequirementStatus::Pending) {
                throw new BusinessRuleException('Only the latest pending submission can be reviewed.');
            }

            $submission->update([
                'status' => $decision,
                'reviewed_by' => $faculty->id,
                'reviewed_at' => now(),
                'remarks' => $remarks,
            ]);

            $verb = $decision === RequirementStatus::Approved ? 'approved' : 'returned for revision';
            $event = $decision === RequirementStatus::Approved ? 'requirement.approved' : 'requirement.returned';
            $name = $submission->assignment->requirement->name;

            $this->history($submission, $decision === RequirementStatus::Approved ? 'approved' : 'returned', RequirementStatus::Pending, $decision, $faculty, $remarks);
            $this->logger->log($event, "{$faculty->full_name} {$verb} \"{$name}\" ({$submission->typeKey()}, v{$submission->version}).", $submission, $research, ['remarks' => $remarks]);

            $recipients = $submission instanceof GroupSubmission
                ? $research->activeMembers()->with('student')->get()->pluck('student')
                : collect([$submission->student]);

            $this->notifier->send($recipients, new SystemNotification(
                title: $decision === RequirementStatus::Approved ? 'Requirement approved' : 'Requirement returned for revision',
                message: "\"{$name}\" was {$verb}.".($remarks ? " Remarks: {$remarks}" : ''),
                url: route('student.requirements.index'),
                category: 'requirement',
                icon: $decision === RequirementStatus::Approved ? 'bi-check-circle' : 'bi-arrow-repeat',
                color: $decision === RequirementStatus::Approved ? 'success' : 'danger',
            ));

            if ($decision === RequirementStatus::Approved) {
                foreach ($recipients as $student) {
                    $this->certificates->notifyIfEligible($research, $student);
                }
            }
        });
    }

    /**
     * Send reminders to members with missing mandatory requirements.
     *
     * @param  iterable<StudentProgress>  $progressList
     */
    public function remindMissing(iterable $progressList): int
    {
        $sent = 0;

        foreach ($progressList as $progress) {
            if ($progress->hasCertificate()) {
                continue;
            }

            $missing = $progress->mandatoryRequirements()
                ->filter(fn (array $row): bool => in_array($row['status'], [RequirementStatus::NotSubmitted, RequirementStatus::ForRevision], true))
                ->map(fn (array $row): string => $row['assignment']->requirement->name);

            if ($missing->isEmpty()) {
                continue;
            }

            $this->notifier->send($progress->student, new SystemNotification(
                title: 'Missing documentary requirements',
                message: 'Please submit: '.$missing->implode(', ').'.',
                url: route('student.requirements.index'),
                category: 'requirement',
                icon: 'bi-exclamation-triangle',
                color: 'danger',
            ));
            $sent++;
        }

        return $sent;
    }

    public static function scopeFor(RequirementAssignment $assignment): RequirementScope
    {
        return $assignment->requirement->scope;
    }

    private function history(Submission $submission, string $action, ?RequirementStatus $from, ?RequirementStatus $to, User $user, ?string $remarks = null): void
    {
        RequirementApprovalHistory::create([
            'submission_type' => $submission->getMorphClass(),
            'submission_id' => $submission->id,
            'action' => $action,
            'from_status' => $from?->value,
            'to_status' => $to?->value,
            'performed_by' => $user->id,
            'remarks' => $remarks,
        ]);
    }
}
