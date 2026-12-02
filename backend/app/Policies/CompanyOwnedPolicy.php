<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/** Política base: el recurso debe ser de la empresa del usuario. */
abstract class CompanyOwnedPolicy
{
    protected function sameCompany(User $user, Model $model): bool
    {
        return (int) $model->company_id === (int) $user->company_id;
    }

    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Model $model): bool
    {
        return $this->sameCompany($user, $model);
    }

    public function create(User $user): bool
    {
        return true;
    }

    public function update(User $user, Model $model): bool
    {
        return $this->sameCompany($user, $model);
    }

    public function delete(User $user, Model $model): bool
    {
        return $this->sameCompany($user, $model);
    }
}
