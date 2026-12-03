<?php

namespace App\Services;

use App\Enums\UserRole;
use App\Models\Permission;
use App\Models\User;
use App\Notifications\SystemNotification;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Notification;

/**
 * Routes in-system notifications to the users relevant to an event.
 */
class Notifier
{
    /**
     * @param  User|iterable<User>|null  $users
     */
    public function send(User|iterable|null $users, SystemNotification $notification): void
    {
        $recipients = collect($users instanceof User ? [$users] : ($users ?? []))
            ->filter(fn (?User $user): bool => $user !== null && $user->is_active)
            ->unique('id');

        if ($recipients->isNotEmpty()) {
            Notification::send($recipients, $notification);
        }
    }

    /**
     * Research Administrators without department-specific issuing duties, who handle membership requests.
     *
     * @return Collection<int, User>
     */
    public function administrators(): Collection
    {
        return User::withRole(UserRole::Admin)->active()->get();
    }

    /**
     * @return Collection<int, User>
     */
    public function certificateIssuers(int $departmentId): Collection
    {
        return User::withRole(UserRole::Admin)
            ->active()
            ->where('department_id', $departmentId)
            ->whereHas('directPermissions', fn ($q) => $q->where('slug', Permission::ISSUE_CERTIFICATES))
            ->get();
    }
}
