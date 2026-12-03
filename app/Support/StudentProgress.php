<?php

namespace App\Support;

use App\Enums\CommunityServiceStatus;
use App\Enums\RequirementStatus;
use App\Models\Certificate;
use App\Models\GroupMember;
use App\Models\RequirementAssignment;
use App\Models\ResearchTitle;
use App\Models\Submission;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Computed community service compliance snapshot for one approved research member.
 */
class StudentProgress
{
    public readonly float $remainingHours;

    public readonly CommunityServiceStatus $status;

    /**
     * @param  Collection<int, array{assignment: RequirementAssignment, status: RequirementStatus, submission: ?Submission}>  $requirements
     */
    public function __construct(
        public readonly GroupMember $member,
        public readonly User $student,
        public readonly ResearchTitle $research,
        public readonly float $requiredHours,
        public readonly float $approvedHours,
        public readonly float $pendingHours,
        public readonly float $rejectedHours,
        public readonly int $attendanceCount,
        public readonly int $pendingAttendanceCount,
        public readonly Collection $requirements,
        public readonly ?Certificate $certificate,
    ) {
        $this->remainingHours = max(0.0, round($requiredHours - $approvedHours, 2));
        $this->status = $this->determineStatus();
    }

    /**
     * @return Collection<int, array{assignment: RequirementAssignment, status: RequirementStatus, submission: ?Submission}>
     */
    public function mandatoryRequirements(): Collection
    {
        return $this->requirements->filter(fn (array $row): bool => $row['assignment']->is_mandatory);
    }

    public function countRequirements(RequirementStatus $status, bool $mandatoryOnly = false): int
    {
        $rows = $mandatoryOnly ? $this->mandatoryRequirements() : $this->requirements;

        return $rows->filter(fn (array $row): bool => $row['status'] === $status)->count();
    }

    public function missingRequirementsCount(): int
    {
        return $this->countRequirements(RequirementStatus::NotSubmitted, true);
    }

    public function forRevisionCount(): int
    {
        return $this->countRequirements(RequirementStatus::ForRevision);
    }

    public function pendingRequirementsCount(): int
    {
        return $this->countRequirements(RequirementStatus::Pending);
    }

    public function approvedRequirementsCount(): int
    {
        return $this->countRequirements(RequirementStatus::Approved);
    }

    public function submittedRequirementsCount(): int
    {
        return $this->requirements->filter(fn (array $row): bool => $row['status'] !== RequirementStatus::NotSubmitted)->count();
    }

    public function hasCompletedHours(): bool
    {
        return $this->requiredHours > 0 && $this->approvedHours >= $this->requiredHours;
    }

    public function hasCompletedMandatoryRequirements(): bool
    {
        return $this->mandatoryRequirements()->every(fn (array $row): bool => $row['status'] === RequirementStatus::Approved);
    }

    public function isEligibleForCertificate(): bool
    {
        return $this->hasCompletedHours() && $this->hasCompletedMandatoryRequirements();
    }

    public function hasCertificate(): bool
    {
        return $this->certificate !== null;
    }

    public function hoursPercent(): int
    {
        if ($this->requiredHours <= 0) {
            return 0;
        }

        return (int) min(100, floor(($this->approvedHours / $this->requiredHours) * 100));
    }

    public function requirementsPercent(): int
    {
        $mandatory = $this->mandatoryRequirements()->count();

        if ($mandatory === 0) {
            return 100;
        }

        return (int) floor(($this->countRequirements(RequirementStatus::Approved, true) / $mandatory) * 100);
    }

    /**
     * Combined hours and requirements progress, reaching 100 only once the certificate is issued.
     */
    public function overallPercent(): int
    {
        if ($this->hasCertificate()) {
            return 100;
        }

        return min(99, (int) floor(($this->hoursPercent() + $this->requirementsPercent()) / 2));
    }

    public function certificateStatusLabel(): string
    {
        return match (true) {
            $this->hasCertificate() => 'Issued',
            $this->isEligibleForCertificate() => 'Awaiting Issuance',
            default => 'Not Yet Eligible',
        };
    }

    public function certificateStatusColor(): string
    {
        return match (true) {
            $this->hasCertificate() => 'success',
            $this->isEligibleForCertificate() => 'primary',
            default => 'secondary',
        };
    }

    private function determineStatus(): CommunityServiceStatus
    {
        if ($this->hasCertificate()) {
            return CommunityServiceStatus::Completed;
        }

        if ($this->isEligibleForCertificate()) {
            return CommunityServiceStatus::PendingCertificate;
        }

        if ($this->pendingAttendanceCount > 0 || $this->pendingRequirementsCount() > 0) {
            return CommunityServiceStatus::PendingApproval;
        }

        if ($this->attendanceCount === 0 && $this->submittedRequirementsCount() === 0) {
            return CommunityServiceStatus::NotStarted;
        }

        if ($this->forRevisionCount() > 0 || ($this->hasCompletedHours() && ! $this->hasCompletedMandatoryRequirements())) {
            return CommunityServiceStatus::IncompleteRequirements;
        }

        return CommunityServiceStatus::Ongoing;
    }
}
