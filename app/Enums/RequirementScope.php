<?php

namespace App\Enums;

enum RequirementScope: string
{
    case Group = 'group';
    case Individual = 'individual';

    public function label(): string
    {
        return ucfirst($this->value);
    }
}
