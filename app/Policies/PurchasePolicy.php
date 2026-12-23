<?php

namespace App\Policies;

use App\Models\Purchase;
use App\Models\User;

class PurchasePolicy
{
    /**
     * Super admins, managers and purchase staff can see the list.
     */
    public function viewAny(User $user): bool
    {
        return $user->isSuperAdmin() || $user->isManager() || $user->isPurchase();
    }

    /**
     * Super admins and purchase staff can record a purchase.
     */
    public function create(User $user): bool
    {
        return $user->isSuperAdmin() || $user->isPurchase();
    }

    /**
     * Super admins can edit any purchase; purchase staff only their own.
     */
    public function update(User $user, Purchase $purchase): bool
    {
        return $user->isSuperAdmin()
            || ($user->isPurchase() && (int) $user->id === (int) $purchase->user_id);
    }

    /**
     * Same rule as updating.
     */
    public function delete(User $user, Purchase $purchase): bool
    {
        return $this->update($user, $purchase);
    }
}
