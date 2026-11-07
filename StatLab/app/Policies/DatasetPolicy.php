<?php

namespace App\Policies;

use App\Models\Dataset;
use App\Models\User;

/**
 * Ringkasan hak akses (guest tidak punya akses dataset sama sekali; semua route dataset ada di balik login):
 *
 *   Aksi              Researcher      Admin
 *   lihat (view)      milik sendiri   semua
 *   unggah (create)   ya              - (admin hanya mengawasi)
 *   ubah / bersihkan  milik sendiri   -
 *   unduh             milik sendiri   semua
 *   hapus             milik sendiri   semua
 */
class DatasetPolicy
{
    public function view(User $user, Dataset $dataset): bool
    {
        return $user->isAdmin() || $user->id === $dataset->user_id;
    }

    public function create(User $user): bool
    {
        return $user->isResearcher();
    }

    public function update(User $user, Dataset $dataset): bool
    {
        return $user->isResearcher() && $user->id === $dataset->user_id;
    }

    public function download(User $user, Dataset $dataset): bool
    {
        return $this->view($user, $dataset);
    }

    public function delete(User $user, Dataset $dataset): bool
    {
        return $this->view($user, $dataset);
    }
}
