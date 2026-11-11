<?php

namespace App\Policies;

use App\Models\Dataset;
use App\Models\User;

class DatasetPolicy
{
    public function view(User $user, Dataset $dataset): bool
    {
        return $user->id === $dataset->user_id;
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
