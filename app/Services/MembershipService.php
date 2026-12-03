<?php

namespace App\Services;

use App\Enums\MembershipRequestStatus;
use App\Enums\MemberStatus;
use App\Enums\ResearchStatus;
use App\Exceptions\BusinessRuleException;
use App\Models\GroupMember;
use App\Models\MembershipRequest;
use App\Models\ResearchTitle;
use App\Models\User;
use App\Notifications\SystemNotification;
use Illuminate\Support\Facades\DB;

/**
 * Enforces research membership rules: requests, capacity-safe approvals and audit history.
 */
class MembershipService
{
    public function __construct(
        private ActivityLogger $logger,
        private Notifier $notifier,
    ) {}

    public function request(User $student, ResearchTitle $research, ?string $message = null): MembershipRequest
    {
        if (! $student->isStudent()) {
            throw new BusinessRuleException('Only students can request research membership.');
        }

        return DB::transaction(function () use ($student, $research, $message): MembershipRequest {
            $research = ResearchTitle::whereKey($research->id)->lockForUpdate()->firstOrFail();

            if ($research->status !== ResearchStatus::Active) {
                throw new BusinessRuleException('This research title is not accepting membership requests.');
            }

            if ($student->memberships()->where('status', MemberStatus::Active->value)->exists()) {
                throw new BusinessRuleException('You are already an approved member of a research group.');
            }

            $pending = $student->membershipRequests()->where('status', MembershipRequestStatus::Pending->value)->with('researchTitle')->first();

            if ($pending !== null) {
                throw new BusinessRuleException($pending->research_title_id === $research->id
                    ? 'You already have a pending request for this research title.'
                    : 'You already have a pending membership request for "'.$pending->researchTitle->title.'". Cancel it first to request another research group.');
            }

            if ($research->isFull()) {
                throw new BusinessRuleException('This research group has no available membership slots.');
            }

            $request = MembershipRequest::create([
                'research_title_id' => $research->id,
                'student_id' => $student->id,
                'status' => MembershipRequestStatus::Pending,
                'message' => $message,
            ]);

            $this->logger->log('membership.requested', "{$student->full_name} requested to join {$research->code}.", $request, $research);

            $this->notifier->send($this->notifier->administrators(), new SystemNotification(
                title: 'New membership request',
                message: "{$student->full_name} requested to join \"{$research->title}\".",
                url: route('research.show', ['research' => $research, 'tab' => 'requests']),
                category: 'membership',
                icon: 'bi-person-plus',
                color: 'warning',
            ));

            return $request;
        });
    }

    /**
     * Approve a request inside a transaction that locks the research row so the configured capacity can never be exceeded.
     */
    public function approve(MembershipRequest $request, User $admin, ?string $remarks = null): GroupMember
    {
        return DB::transaction(function () use ($request, $admin, $remarks): GroupMember {
            $research = ResearchTitle::whereKey($request->research_title_id)->lockForUpdate()->firstOrFail();
            $request = MembershipRequest::whereKey($request->id)->lockForUpdate()->firstOrFail();

            if (! $request->isPending()) {
                throw new BusinessRuleException('Only pending requests can be approved.');
            }

            if ($research->status !== ResearchStatus::Active) {
                throw new BusinessRuleException('Memberships cannot be approved for a research title that is not active.');
            }

            $approvedCount = $research->activeMembers()->count();

            if ($approvedCount >= $research->member_capacity) {
                throw new BusinessRuleException("The membership capacity of {$research->member_capacity} has already been reached.");
            }

            $alreadyMember = GroupMember::where('student_id', $request->student_id)
                ->where('status', MemberStatus::Active->value)
                ->lockForUpdate()
                ->exists();

            if ($alreadyMember) {
                throw new BusinessRuleException('The student is already an approved member of a research group.');
            }

            $member = GroupMember::updateOrCreate(
                ['research_title_id' => $research->id, 'student_id' => $request->student_id],
                [
                    'membership_request_id' => $request->id,
                    'approved_by' => $admin->id,
                    'joined_at' => now(),
                    'status' => MemberStatus::Active,
                    'removed_at' => null,
                    'remarks' => $remarks,
                ],
            );

            $request->update([
                'status' => MembershipRequestStatus::Approved,
                'remarks' => $remarks,
                'reviewed_by' => $admin->id,
                'reviewed_at' => now(),
            ]);

            $student = $request->student;

            $this->logger->log('membership.approved', "Approved {$student->full_name} as a member of {$research->code}.", $request, $research, [
                'approved_members' => $approvedCount + 1,
                'capacity' => $research->member_capacity,
            ]);

            $this->notifier->send($student, new SystemNotification(
                title: 'Membership approved',
                message: "Your request to join \"{$research->title}\" has been approved.",
                url: route('student.dashboard'),
                category: 'membership',
                icon: 'bi-check-circle',
                color: 'success',
            ));

            $this->notifier->send($research->faculty, new SystemNotification(
                title: 'New research member',
                message: "{$student->full_name} joined \"{$research->title}\".",
                url: route('research.show', $research),
                category: 'membership',
                icon: 'bi-people',
            ));

            return $member;
        });
    }

    public function reject(MembershipRequest $request, User $admin, string $remarks): void
    {
        DB::transaction(function () use ($request, $admin, $remarks): void {
            $request = MembershipRequest::whereKey($request->id)->lockForUpdate()->firstOrFail();

            if (! $request->isPending()) {
                throw new BusinessRuleException('Only pending requests can be rejected.');
            }

            $request->update([
                'status' => MembershipRequestStatus::Rejected,
                'remarks' => $remarks,
                'reviewed_by' => $admin->id,
                'reviewed_at' => now(),
            ]);

            $research = $request->researchTitle;

            $this->logger->log('membership.rejected', "Rejected {$request->student->full_name}'s request to join {$research->code}.", $request, $research, ['remarks' => $remarks]);

            $this->notifier->send($request->student, new SystemNotification(
                title: 'Membership request rejected',
                message: "Your request to join \"{$research->title}\" was rejected. Remarks: {$remarks}",
                url: route('student.membership.index'),
                category: 'membership',
                icon: 'bi-x-circle',
                color: 'danger',
            ));
        });
    }

    public function cancel(MembershipRequest $request, User $student): void
    {
        if ($request->student_id !== $student->id || ! $request->isPending()) {
            throw new BusinessRuleException('This request can no longer be cancelled.');
        }

        $request->update(['status' => MembershipRequestStatus::Cancelled]);

        $this->logger->log('membership.cancelled', "{$student->full_name} cancelled a membership request for {$request->researchTitle->code}.", $request, $request->researchTitle);
    }

    public function removeMember(GroupMember $member, User $admin, string $remarks): void
    {
        if ($member->status !== MemberStatus::Active) {
            throw new BusinessRuleException('The member is no longer active.');
        }

        if ($member->researchTitle->certificates()->where('student_id', $member->student_id)->exists()) {
            throw new BusinessRuleException('Members who have already received a Certificate of Completion cannot be removed.');
        }

        $member->update([
            'status' => MemberStatus::Removed,
            'removed_at' => now(),
            'remarks' => $remarks,
        ]);

        $research = $member->researchTitle;

        $this->logger->log('membership.removed', "Removed {$member->student->full_name} from {$research->code}.", $member, $research, ['remarks' => $remarks]);

        $this->notifier->send($member->student, new SystemNotification(
            title: 'Removed from research group',
            message: "You were removed from \"{$research->title}\". Remarks: {$remarks}",
            url: route('student.membership.index'),
            category: 'membership',
            icon: 'bi-person-dash',
            color: 'danger',
        ));
    }

    /**
     * Change the configured capacity; it may not exceed the maximum or fall below the approved member count.
     */
    public function updateCapacity(ResearchTitle $research, int $capacity, User $admin): void
    {
        DB::transaction(function () use ($research, $capacity): void {
            $research = ResearchTitle::whereKey($research->id)->lockForUpdate()->firstOrFail();
            $approved = $research->activeMembers()->count();

            if ($capacity < 1 || $capacity > ResearchTitle::MAX_MEMBERS) {
                throw new BusinessRuleException('Membership capacity must be between 1 and '.ResearchTitle::MAX_MEMBERS.'.');
            }

            if ($capacity < $approved) {
                throw new BusinessRuleException("Capacity cannot be lower than the {$approved} approved member(s).");
            }

            $previous = $research->member_capacity;

            if ($previous === $capacity) {
                return;
            }

            $research->update(['member_capacity' => $capacity]);

            $this->logger->log('membership.capacity_updated', "Membership capacity of {$research->code} changed from {$previous} to {$capacity}.", $research, $research, [
                'from' => $previous,
                'to' => $capacity,
            ]);
        });
    }
}
