<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class ContractPolicy extends CompanyOwnedPolicy
{
    public function view(User $user, Model $contract): bool
    {
        if (! $this->sameCompany($user, $contract)) {
            return false;
        }
        if (! $user->isOwner() && $user->company->agents_see_only_assigned) {
            return (int) $contract->responsible_user_id === (int) $user->id;
        }

        return true;
    }

    public function update(User $user, Model $contract): bool
    {
        return $this->view($user, $contract);
    }

    public function delete(User $user, Model $contract): bool
    {
        return $user->isOwner() && $this->sameCompany($user, $contract);
    }

    /** Solo el owner elimina el PDF original. */
    public function deleteDocument(User $user, Model $contract): bool
    {
        return $user->isOwner() && $this->sameCompany($user, $contract);
    }
}
