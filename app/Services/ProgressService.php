<?php

namespace App\Services;

use App\Enums\AttendanceStatus;
use App\Enums\CommunityServiceStatus;
use App\Enums\RequirementScope;
use App\Enums\RequirementStatus;
use App\Models\AttendanceRecord;
use App\Models\GroupMember;
use App\Models\ResearchTitle;
use App\Models\User;
use App\Support\StudentProgress;
use Illuminate\Support\Collection;

/**
 * Computes compliance progress for research members using a fixed number of queries per research title.
 */
class ProgressService
{
    /** @var array<int, Collection<int, StudentProgress>> */
    private array $cache = [];

    /**
     * @return Collection<int, StudentProgress> keyed by student id
     */
    public function forResearch(ResearchTitle $research): Collection
    {
        if (isset($this->cache[$research->id])) {
            return $this->cache[$research->id];
        }

        $members = $research->activeMembers()
            ->with(['student.studentProfile.academicProgram'])
            ->get();

        if ($members->isEmpty()) {
            return $this->cache[$research->id] = collect();
        }

        $studentIds = $members->pluck('student_id');

        $attendanceTotals = AttendanceRecord::query()
            ->where('research_title_id', $research->id)
            ->whereIn('student_id', $studentIds)
            ->selectRaw('student_id, status, SUM(rendered_hours) as hours, COUNT(*) as records')
            ->groupBy('student_id', 'status')
            ->get()
            ->groupBy('student_id');

        $assignments = $research->requirementAssignments()
            ->with('requirement')
            ->get()
            ->sortBy(fn ($assignment) => $assignment->requirement->sort_order)
            ->values();

        $groupSubmissions = $research->groupSubmissions()->current()->get()->keyBy('research_requirement_assignment_id');

        $individualSubmissions = $research->individualSubmissions()->current()
            ->whereIn('student_id', $studentIds)
            ->get()
            ->groupBy('student_id')
            ->map(fn (Collection $rows) => $rows->keyBy('research_requirement_assignment_id'));

        $certificates = $research->certificates()->whereIn('student_id', $studentIds)->get()->keyBy('student_id');

        return $this->cache[$research->id] = $members->mapWithKeys(function (GroupMember $member) use (
            $research, $attendanceTotals, $assignments, $groupSubmissions, $individualSubmissions, $certificates
        ): array {
            $totals = $attendanceTotals->get($member->student_id, collect())->keyBy(fn ($row) => $row->status instanceof AttendanceStatus ? $row->status->value : $row->status);

            $hours = fn (AttendanceStatus $status): float => round((float) ($totals->get($status->value)?->hours ?? 0), 2);
            $records = fn (AttendanceStatus $status): int => (int) ($totals->get($status->value)?->records ?? 0);

            $requirements = $assignments->map(function ($assignment) use ($member, $groupSubmissions, $individualSubmissions): array {
                $submission = $assignment->requirement->scope === RequirementScope::Group
                    ? $groupSubmissions->get($assignment->id)
                    : $individualSubmissions->get($member->student_id)?->get($assignment->id);

                return [
                    'assignment' => $assignment,
                    'status' => $submission?->status ?? RequirementStatus::NotSubmitted,
                    'submission' => $submission,
                ];
            });

            $attendanceCount = $totals->sum(fn ($row) => (int) $row->records);

            return [$member->student_id => new StudentProgress(
                member: $member,
                student: $member->student,
                research: $research,
                requiredHours: (float) $research->required_hours,
                approvedHours: $hours(AttendanceStatus::Approved),
                pendingHours: $hours(AttendanceStatus::Pending),
                rejectedHours: $hours(AttendanceStatus::Rejected),
                attendanceCount: $attendanceCount,
                pendingAttendanceCount: $records(AttendanceStatus::Pending),
                requirements: $requirements,
                certificate: $certificates->get($member->student_id),
            )];
        });
    }

    public function forStudent(User $student): ?StudentProgress
    {
        $membership = $student->activeMembership()->with('researchTitle')->first();

        if ($membership === null) {
            return null;
        }

        return $this->forResearch($membership->researchTitle)->get($student->id);
    }

    public function forMember(ResearchTitle $research, User $student): ?StudentProgress
    {
        return $this->forResearch($research)->get($student->id);
    }

    /**
     * @param  iterable<ResearchTitle>  $researchTitles
     * @return Collection<int, StudentProgress>
     */
    public function forMany(iterable $researchTitles): Collection
    {
        $all = collect();

        foreach ($researchTitles as $research) {
            $all = $all->merge($this->forResearch($research)->values());
        }

        return $all;
    }

    /**
     * @param  Collection<int, StudentProgress>  $progress
     * @return array<string, int>
     */
    public function statusBreakdown(Collection $progress): array
    {
        $breakdown = [];

        foreach (CommunityServiceStatus::cases() as $status) {
            $breakdown[$status->value] = $progress->filter(fn (StudentProgress $p): bool => $p->status === $status)->count();
        }

        return $breakdown;
    }

    /**
     * Group completion: share of approved members who have received their certificates.
     *
     * @return array{approved: int, completed: int, incomplete: int, percent: int, fully_completed: bool}
     */
    public function groupSummary(ResearchTitle $research): array
    {
        $progress = $this->forResearch($research);
        $approved = $progress->count();
        $completed = $progress->filter(fn (StudentProgress $p): bool => $p->hasCertificate())->count();

        return [
            'approved' => $approved,
            'completed' => $completed,
            'incomplete' => $approved - $completed,
            'percent' => $approved > 0 ? (int) floor(($completed / $approved) * 100) : 0,
            'fully_completed' => $approved > 0 && $approved === $research->member_capacity && $completed === $approved,
        ];
    }

    public function forget(ResearchTitle $research): void
    {
        unset($this->cache[$research->id]);
    }
}
