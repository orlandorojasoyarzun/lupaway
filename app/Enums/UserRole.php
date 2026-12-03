<?php

namespace App\Enums;

enum UserRole: string
{
    case User = 'user';
    case Moderator = 'moderator';
    case Admin = 'admin';

    public function canModerate(): bool
    {
        return match ($this) {
            self::Moderator, self::Admin => true,
            default => false,
        };
    }

    public function canAdminister(): bool
    {
        return $this === self::Admin;
    }
}
