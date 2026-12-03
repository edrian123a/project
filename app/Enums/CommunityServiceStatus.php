<?php

namespace App\Enums;

enum CommunityServiceStatus: string
{
    case NotStarted = 'not_started';
    case Ongoing = 'ongoing';
    case PendingApproval = 'pending_approval';
    case IncompleteRequirements = 'incomplete_requirements';
    case PendingCertificate = 'pending_certificate';
    case Completed = 'completed';

    public function label(): string
    {
        return match ($this) {
            self::NotStarted => 'Not Started',
            self::Ongoing => 'Ongoing',
            self::PendingApproval => 'Pending Approval',
            self::IncompleteRequirements => 'Incomplete Requirements',
            self::PendingCertificate => 'Pending Certificate',
            self::Completed => 'Completed',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::NotStarted => 'secondary',
            self::Ongoing, self::PendingApproval => 'warning',
            self::IncompleteRequirements => 'danger',
            self::PendingCertificate => 'primary',
            self::Completed => 'success',
        };
    }

    /**
     * Hex colour used for charts, aligned with the badge colours.
     */
    public function hex(): string
    {
        return match ($this) {
            self::NotStarted => '#6c757d',
            self::Ongoing => '#ffc107',
            self::PendingApproval => '#fd7e14',
            self::IncompleteRequirements => '#dc3545',
            self::PendingCertificate => '#0d6efd',
            self::Completed => '#198754',
        };
    }
}
