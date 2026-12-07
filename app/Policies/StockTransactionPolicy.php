<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Enums\StockTransactionType;
use App\Models\StockTransaction;
use App\Models\User;

class StockTransactionPolicy
{
    /**
     * Admins, or users given the cancel permission, may cancel a transaction once.
     */
    public function cancel(User $user, StockTransaction $stockTransaction): bool
    {
        return $user->hasPermission(Permission::CancelTransactions) && ! $stockTransaction->isCancelled();
    }

    /**
     * Incoming and outgoing transactions may be edited only while transaction
     * editing is switched on (development), and never once cancelled.
     */
    public function update(User $user, StockTransaction $stockTransaction): bool
    {
        return config('inventory.transaction_editing')
            && ! $stockTransaction->isCancelled()
            && in_array($stockTransaction->type, [StockTransactionType::Masuk, StockTransactionType::Keluar], true);
    }
}
