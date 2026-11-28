<?php

namespace App\Policies;

use App\Enums\TeamRole;
use App\Models\Customer;
use App\Models\Team;
use App\Models\User;

/**
 * Authorization for the customers module (SEC-AUTHZ): every member of the
 * clinic may look clients up, only owners and admins create or edit them
 * and their administrative notes. Customers are additionally tenant-scoped
 * by the BelongsToTenant trait (SEC-TENANT).
 */
class CustomerPolicy
{
    public function viewAny(User $user, Team $team): bool
    {
        return $user->belongsToTeam($team);
    }

    public function view(User $user, Customer $customer): bool
    {
        return $user->belongsToTeam($customer->team);
    }

    public function create(User $user, Team $team): bool
    {
        return $this->manages($user, $team);
    }

    public function update(User $user, Customer $customer): bool
    {
        return $this->manages($user, $customer->team);
    }

    private function manages(User $user, Team $team): bool
    {
        return $user->teamRole($team)?->isAtLeast(TeamRole::Admin) ?? false;
    }
}
