<?php

namespace App\Enums;

/**
 * Role yang tersimpan di tabel users.
 *
 * "Guest" sengaja tidak ada di sini: guest adalah pengunjung yang belum login
 * (auth()->guest()), jadi tidak punya baris di database.
 */
enum Role: string
{
    case Admin = 'admin';
    case Researcher = 'researcher';

    public function label(): string
    {
        return match ($this) {
            self::Admin => 'Admin',
            self::Researcher => 'Researcher',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Admin => 'danger',
            self::Researcher => 'primary',
        };
    }
}
