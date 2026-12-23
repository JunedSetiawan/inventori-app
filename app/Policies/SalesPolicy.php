<?php

namespace App\Policies;

use App\Models\Sales;
use App\Models\User;

class SalesPolicy
{
    /**
     * Super admins, managers and sales staff can see the list.
     */
    public function viewAny(User $user): bool
    {
        return $user->isSuperAdmin() || $user->isManager() || $user->isSales();
    }

    /**
     * Super admins and sales staff can record a sale.
     */
    public function create(User $user): bool
    {
        return $user->isSuperAdmin() || $user->isSales();
    }

    /**
     * Super admins can edit any sale; sales staff only their own.
     */
    public function update(User $user, Sales $sales): bool
    {
        return $user->isSuperAdmin()
            || ($user->isSales() && (int) $user->id === (int) $sales->user_id);
    }

    /**
     * Same rule as updating.
     */
    public function delete(User $user, Sales $sales): bool
    {
        return $this->update($user, $sales);
    }
}
