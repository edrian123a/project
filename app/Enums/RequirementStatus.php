<?php

namespace App\Enums;

enum RequirementStatus: string
{
    case NotSubmitted = 'not_submitted';
    case Pending = 'pending';
    case ForRevision = 'for_revision';
    case Approved = 'approved';

    public function label(): string
    {
        return match ($this) {
            self::NotSubmitted => 'Not Submitted',
            self::Pending => 'Pending Review',
            self::ForRevision => 'For Revision',
            self::Approved => 'Approved',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::NotSubmitted => 'secondary',
            self::Pending => 'warning',
            self::ForRevision => 'danger',
            self::Approved => 'success',
        };
    }
}
