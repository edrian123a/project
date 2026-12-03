<?php

namespace App\Enums;

enum UserRole: string
{
    case Admin = 'admin';
    case Faculty = 'faculty';
    case Student = 'student';

    public function label(): string
    {
        return match ($this) {
            self::Admin => 'Research Administrator',
            self::Faculty => 'Faculty',
            self::Student => 'Student',
        };
    }
}
