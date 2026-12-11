<?php

namespace App\Enums;

enum UserRole: string
{
    case Admin = 'admin';
    case SubAdmin = 'sub_admin';
    case Sekretaris = 'sekretaris';

    public function label(): string
    {
        return match ($this) {
            self::Admin => 'Admin',
            self::SubAdmin => 'Sub Admin',
            self::Sekretaris => 'Sekretaris',
        };
    }
}
