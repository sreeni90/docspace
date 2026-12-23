<?php

namespace App\Enums;

enum Role: string
{
    /** DocSpace: reads private collections in the help center; no workspace screens. */
    case Reader = 'reader';

    case Member = 'member';
    case Manager = 'manager';
    case Owner = 'owner';

    /** Roles that can be stored on a membership row or granted by an invitation. */
    public static function assignable(): array
    {
        return [self::Reader->value, self::Member->value, self::Manager->value];
    }

    public function rank(): int
    {
        return match ($this) {
            self::Reader => 0,
            self::Member => 1,
            self::Manager => 2,
            self::Owner => 3,
        };
    }

    public function atLeast(self $role): bool
    {
        return $this->rank() >= $role->rank();
    }

    public function label(): string
    {
        return ucfirst($this->value);
    }
}
