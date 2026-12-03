<?php

namespace App\Services;

use App\Enums\AttendanceStatus;
use App\Enums\MemberStatus;
use App\Exceptions\BusinessRuleException;
use App\Models\AttendanceApprovalHistory;
use App\Models\AttendanceRecord;
use App\Models\ResearchTitle;
use App\Models\User;
use App\Notifications\SystemNotification;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Handles attendance capture, hour computation, overlap prevention and faculty approval.
 */
class AttendanceService
{
    public function __construct(
        private ActivityLogger $logger,
        private Notifier $notifier,
        private ReferenceGenerator $references,
        private CertificateService $certificates,
    ) {}

    /**
     * Rendered Hours = Time Out − Time In − Break Duration.
     */
    public function calculateHours(string $timeIn, string $timeOut, int $breakMinutes = 0): float
    {
        $in = CarbonImmutable::createFromFormat('H:i', substr($timeIn, 0, 5));
        $out = CarbonImmutable::createFromFormat('H:i', substr($timeOut, 0, 5));

        if ($in === null || $out === null) {
            throw new BusinessRuleException('Time In and Time Out must be valid times.');
        }

        if ($out->lessThanOrEqualTo($in)) {
            throw new BusinessRuleException('Time Out must be later than Time In.');
        }

        if ($breakMinutes < 0) {
            throw new BusinessRuleException('Break duration cannot be negative.');
        }

        $workedMinutes = $in->diffInMinutes($out) - $breakMinutes;

        if ($workedMinutes <= 0) {
            throw new BusinessRuleException('Break duration must be shorter than the time between Time In and Time Out.');
        }

        return round($workedMinutes / 60, 2);
    }

    /**
     * Prevent duplicate or overlapping attendance entries for the same student and date.
     */
    public function assertNoOverlap(User $student, string $date, string $timeIn, ?string $timeOut, ?int $ignoreId = null): void
    {
        $timeIn = substr($timeIn, 0, 5).':00';
        $timeOut = $timeOut ? substr($timeOut, 0, 5).':00' : '23:59:59';

        $overlap = AttendanceRecord::query()
            ->where('student_id', $student->id)
            ->whereDate('attendance_date', $date)
            ->when($ignoreId, fn ($q) => $q->whereKeyNot($ignoreId))
            ->where('time_in', '<', $timeOut)
            ->where(fn ($q) => $q->whereNull('time_out')->orWhere('time_out', '>', $timeIn))
            ->first();

        if ($overlap !== null) {
            throw new BusinessRuleException(
                "This entry overlaps attendance record {$overlap->reference_no} ({$overlap->timeInLabel()} – {$overlap->timeOutLabel()}) on the same date."
            );
        }
    }

    public function activeResearchFor(User $student): ResearchTitle
    {
        $membership = $student->memberships()->where('status', MemberStatus::Active->value)->with('researchTitle')->first();

        if ($membership === null) {
            throw new BusinessRuleException('You must be an approved member of a research group to record attendance.');
        }

        if ($membership->researchTitle->isArchived()) {
            throw new BusinessRuleException('Your research title has been archived.');
        }

        return $membership->researchTitle;
    }

    /**
     * Record Time In now; the entry stays open until the student records Time Out.
     */
    public function timeIn(User $student): AttendanceRecord
    {
        $research = $this->activeResearchFor($student);
        $this->assertNotCompleted($research, $student);

        if ($student->attendanceRecords()->where('status', AttendanceStatus::Open->value)->exists()) {
            throw new BusinessRuleException('You already have an open Time In. Record your Time Out first.');
        }

        $now = now();
        $this->assertNoOverlap($student, $now->toDateString(), $now->format('H:i'), null);

        $record = AttendanceRecord::create([
            'reference_no' => $this->references->attendanceReference(),
            'research_title_id' => $research->id,
            'student_id' => $student->id,
            'attendance_date' => $now->toDateString(),
            'time_in' => $now->format('H:i:00'),
            'status' => AttendanceStatus::Open,
        ]);

        $this->history($record, 'time_in', null, AttendanceStatus::Open, $student);
        $this->logger->log('attendance.time_in', "{$student->full_name} recorded Time In ({$record->reference_no}).", $record, $research);

        return $record;
    }

    /**
     * Record Time Out for an open entry and submit it for faculty approval.
     *
     * @param  array{activity_performed: string, location: string, break_minutes?: int|null}  $data
     */
    public function timeOut(AttendanceRecord $record, User $student, array $data, ?UploadedFile $evidence = null): AttendanceRecord
    {
        if ($record->student_id !== $student->id || $record->status !== AttendanceStatus::Open) {
            throw new BusinessRuleException('This attendance entry is not open.');
        }

        $timeOut = now()->format('H:i');

        if (! $record->attendance_date->isToday()) {
            throw new BusinessRuleException('This Time In is from a previous day. Please correct it using the manual entry form.');
        }

        return $this->fillAndSubmit($record, $student, [
            'attendance_date' => $record->attendance_date->toDateString(),
            'time_in' => substr($record->time_in, 0, 5),
            'time_out' => $timeOut,
            'break_minutes' => (int) ($data['break_minutes'] ?? 0),
            'activity_performed' => $data['activity_performed'],
            'location' => $data['location'],
        ], $evidence, 'time_out');
    }

    /**
     * Submit a complete attendance entry (date, Time In and Time Out) for approval.
     *
     * @param  array{attendance_date: string, time_in: string, time_out: string, break_minutes?: int|null, activity_performed: string, location: string}  $data
     */
    public function submit(User $student, array $data, ?UploadedFile $evidence = null): AttendanceRecord
    {
        $research = $this->activeResearchFor($student);
        $this->assertNotCompleted($research, $student);

        $record = new AttendanceRecord([
            'reference_no' => $this->references->attendanceReference(),
            'research_title_id' => $research->id,
            'student_id' => $student->id,
        ]);
        $record->setRelation('researchTitle', $research);

        return $this->fillAndSubmit($record, $student, $data, $evidence, 'submitted');
    }

    /**
     * Correct and resubmit a rejected (or still open) record.
     *
     * @param  array{attendance_date: string, time_in: string, time_out: string, break_minutes?: int|null, activity_performed: string, location: string}  $data
     */
    public function resubmit(AttendanceRecord $record, User $student, array $data, ?UploadedFile $evidence = null): AttendanceRecord
    {
        if ($record->student_id !== $student->id || ! $record->isEditableByStudent()) {
            throw new BusinessRuleException('Only rejected or open attendance records can be corrected. Approved records are locked.');
        }

        $isResubmission = $record->status === AttendanceStatus::Rejected;

        if ($isResubmission) {
            $record->resubmission_count++;
        }

        return $this->fillAndSubmit($record, $student, $data, $evidence, $isResubmission ? 'resubmitted' : 'submitted');
    }

    /**
     * @param  array{attendance_date: string, time_in: string, time_out: string, break_minutes?: int|null, activity_performed: string, location: string}  $data
     */
    private function fillAndSubmit(AttendanceRecord $record, User $student, array $data, ?UploadedFile $evidence, string $action): AttendanceRecord
    {
        $research = $record->researchTitle;
        $breakMinutes = (int) ($data['break_minutes'] ?? 0);
        $hours = $this->calculateHours($data['time_in'], $data['time_out'], $breakMinutes);

        if (CarbonImmutable::parse($data['attendance_date'])->isFuture()) {
            throw new BusinessRuleException('Attendance date cannot be in the future.');
        }

        if ($research->evidence_required && $evidence === null && $record->evidence_path === null) {
            throw new BusinessRuleException('Supporting evidence is required for this research group.');
        }

        $this->assertNoOverlap($student, $data['attendance_date'], $data['time_in'], $data['time_out'], $record->id);

        return DB::transaction(function () use ($record, $student, $data, $evidence, $breakMinutes, $hours, $action, $research): AttendanceRecord {
            $previousStatus = $record->exists ? $record->status : null;

            if ($evidence !== null) {
                if ($record->evidence_path) {
                    Storage::disk('local')->delete($record->evidence_path);
                }

                $record->evidence_path = $evidence->store("attendance/{$research->code}", 'local');
                $record->evidence_original_name = $evidence->getClientOriginalName();
            }

            $record->fill([
                'attendance_date' => $data['attendance_date'],
                'time_in' => substr($data['time_in'], 0, 5).':00',
                'time_out' => substr($data['time_out'], 0, 5).':00',
                'break_minutes' => $breakMinutes,
                'activity_performed' => $data['activity_performed'],
                'location' => $data['location'],
                'rendered_hours' => $hours,
                'status' => AttendanceStatus::Pending,
                'approved_by' => null,
                'approved_at' => null,
                'remarks' => null,
                'submitted_at' => now(),
            ])->save();

            $this->history($record, $action, $previousStatus, AttendanceStatus::Pending, $student);
            $this->logger->log("attendance.{$action}", "{$student->full_name} {$action} attendance {$record->reference_no} ({$hours} hrs).", $record, $research);

            $this->notifier->send($research->faculty, new SystemNotification(
                title: $action === 'resubmitted' ? 'Attendance resubmitted' : 'New attendance submission',
                message: "{$student->full_name} submitted {$hours} hour(s) for {$record->attendance_date->format('M d, Y')}.",
                url: route('faculty.attendance.index'),
                category: 'attendance',
                icon: 'bi-clock-history',
                color: 'warning',
            ));

            return $record;
        });
    }

    public function approve(AttendanceRecord $record, User $faculty, ?string $remarks = null): void
    {
        $this->review($record, $faculty, AttendanceStatus::Approved, $remarks);
    }

    public function reject(AttendanceRecord $record, User $faculty, string $remarks): void
    {
        $this->review($record, $faculty, AttendanceStatus::Rejected, $remarks);
    }

    /**
     * @param  Collection<int, AttendanceRecord>  $records
     */
    public function bulkApprove(Collection $records, User $faculty, ?string $remarks = null): int
    {
        $approved = 0;

        foreach ($records as $record) {
            if ($record->status === AttendanceStatus::Pending && $record->researchTitle->faculty_id === $faculty->id) {
                $this->approve($record, $faculty, $remarks);
                $approved++;
            }
        }

        return $approved;
    }

    private function review(AttendanceRecord $record, User $faculty, AttendanceStatus $decision, ?string $remarks): void
    {
        DB::transaction(function () use ($record, $faculty, $decision, $remarks): void {
            $record = AttendanceRecord::whereKey($record->id)->lockForUpdate()->with(['researchTitle', 'student'])->firstOrFail();
            $research = $record->researchTitle;

            if ($research->faculty_id !== $faculty->id) {
                throw new BusinessRuleException('Only the faculty assigned to this research title can review its attendance records.');
            }

            if ($record->status !== AttendanceStatus::Pending) {
                throw new BusinessRuleException("Attendance {$record->reference_no} is not pending approval.");
            }

            $record->update([
                'status' => $decision,
                'approved_by' => $faculty->id,
                'approved_at' => now(),
                'remarks' => $remarks,
            ]);

            $verb = $decision === AttendanceStatus::Approved ? 'approved' : 'rejected';

            $this->history($record, $verb, AttendanceStatus::Pending, $decision, $faculty, $remarks);
            $this->logger->log("attendance.{$verb}", "{$faculty->full_name} {$verb} attendance {$record->reference_no} of {$record->student->full_name}.", $record, $research, ['remarks' => $remarks]);

            $this->notifier->send($record->student, new SystemNotification(
                title: 'Attendance '.$verb,
                message: "Your attendance on {$record->attendance_date->format('M d, Y')} ({$record->rendered_hours} hrs) was {$verb}.".($remarks ? " Remarks: {$remarks}" : ''),
                url: route('student.attendance.index'),
                category: 'attendance',
                icon: $decision === AttendanceStatus::Approved ? 'bi-check-circle' : 'bi-x-circle',
                color: $decision === AttendanceStatus::Approved ? 'success' : 'danger',
            ));

            if ($decision === AttendanceStatus::Approved) {
                $this->certificates->notifyIfEligible($research, $record->student);
            }
        });
    }

    private function assertNotCompleted(ResearchTitle $research, User $student): void
    {
        if ($research->certificates()->where('student_id', $student->id)->exists()) {
            throw new BusinessRuleException('Your community service is already completed.');
        }
    }

    private function history(AttendanceRecord $record, string $action, ?AttendanceStatus $from, ?AttendanceStatus $to, User $user, ?string $remarks = null): void
    {
        AttendanceApprovalHistory::create([
            'attendance_record_id' => $record->id,
            'action' => $action,
            'from_status' => $from?->value,
            'to_status' => $to?->value,
            'performed_by' => $user->id,
            'remarks' => $remarks,
            'snapshot' => [
                'attendance_date' => $record->attendance_date?->toDateString(),
                'time_in' => $record->time_in,
                'time_out' => $record->time_out,
                'break_minutes' => $record->break_minutes,
                'rendered_hours' => (string) $record->rendered_hours,
                'activity_performed' => $record->activity_performed,
                'location' => $record->location,
            ],
        ]);
    }
}
