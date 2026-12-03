<?php

namespace App\Enums;

enum ResearchStatus: string
{
    case Active = 'active';
    case Completed = 'completed';
    case Archived = 'archived';

    public function label(): string
    {
        return ucfirst($this->value);
    }

    public function color(): string
    {
        return match ($this) {
            self::Active => 'warning',
            self::Completed => 'success',
            self::Archived => 'secondary',
        };
    }
}
