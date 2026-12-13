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

    /**
     * The name in the language being used.
     */
    public function label(): string
    {
        return __("roles.$this->value");
    }

    /**
     * What the role can do, in a line, in the language being used.
     */
    public function description(): string
    {
        return __("roles.descriptions.$this->value");
    }

    /**
     * Every role as value => name, in the language being used, for a dropdown.
     *
     * @return array<string, string>
     */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $role) => [$role->value => $role->label()])->all();
    }
}
