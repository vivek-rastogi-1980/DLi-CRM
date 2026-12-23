<?php

namespace App\Enums;

enum Role: string
{
    case Admin = 'admin';
    case Rep = 'rep';

    public function label(): string
    {
        return match ($this) {
            self::Admin => 'Admin',
            self::Rep => 'Sales rep',
        };
    }
}
