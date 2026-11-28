<?php

namespace App\Policies;

use App\Enums\TeamRole;
use App\Models\FinancialTransaction;
use App\Models\Team;
use App\Models\User;

/**
 * Authorization for the finance module (SEC-AUTHZ): revenue, expenses and
 * reports are visible to and managed by owners and admins only; staff-role
 * members never see financial figures. Tenant scoping applies on top.
 */
class FinancialTransactionPolicy
{
    public function viewAny(User $user, Team $team): bool
    {
        return $this->manages($user, $team);
    }

    public function create(User $user, Team $team): bool
    {
        return $this->manages($user, $team);
    }

    public function update(User $user, FinancialTransaction $transaction): bool
    {
        return $this->manages($user, $transaction->team);
    }

    public function delete(User $user, FinancialTransaction $transaction): bool
    {
        return $this->manages($user, $transaction->team);
    }

    private function manages(User $user, Team $team): bool
    {
        return $user->teamRole($team)?->isAtLeast(TeamRole::Admin) ?? false;
    }
}
