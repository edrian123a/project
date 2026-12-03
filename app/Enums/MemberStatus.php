<?php

namespace App\Enums;

enum MemberStatus: string
{
    case Active = 'active';
    case Removed = 'removed';

    public function label(): string
    {
        return ucfirst($this->value);
    }

    public function color(): string
    {
        return $this === self::Active ? 'success' : 'secondary';
    }
}
