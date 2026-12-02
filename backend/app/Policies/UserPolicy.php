<?php

namespace App\Policies;

use App\Models\User;

class UserPolicy
{
    public function view(User $actor, User $user): bool
    {
        return $actor->isOwner() && $actor->company_id === $user->company_id;
    }

    public function update(User $actor, User $user): bool
    {
        return $this->view($actor, $user);
    }

    public function delete(User $actor, User $user): bool
    {
        return $this->view($actor, $user) && $actor->id !== $user->id;
    }
}
