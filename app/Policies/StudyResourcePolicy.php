<?php

namespace App\Policies;

use App\Models\StudyResource;
use App\Models\User;

class StudyResourcePolicy
{
    public function viewAny(User $user): bool
    {
        return ! $user->isBlocked();
    }

    public function view(User $user, StudyResource $resource): bool
    {
        return $this->viewAny($user) && (int) $resource->user_id === (int) $user->id;
    }

    public function update(User $user, StudyResource $resource): bool
    {
        return $this->view($user, $resource);
    }

    public function delete(User $user, StudyResource $resource): bool
    {
        return $this->view($user, $resource);
    }
}
