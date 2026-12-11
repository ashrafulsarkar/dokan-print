<?php

namespace App\Policies;

use App\Models\CreditCustomer;
use App\Models\User;

/** Owner and staff keep the credit ledger; never another shop's customers (§8.10, §15). */
class CreditCustomerPolicy
{
    public function view(User $user, CreditCustomer $customer): bool
    {
        return $user->belongsToShop($customer->shop_id);
    }

    public function update(User $user, CreditCustomer $customer): bool
    {
        return $user->belongsToShop($customer->shop_id);
    }

    /** Deleting a customer with history is owner-only. */
    public function delete(User $user, CreditCustomer $customer): bool
    {
        return $customer->shop && $user->isOwnerOf($customer->shop);
    }
}
