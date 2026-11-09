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
    case Researcher = 'researcher';

    public function label(): string
    {
        return match ($this) {
            self::Researcher => 'Researcher',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Researcher => 'primary',
        };
    }
}
