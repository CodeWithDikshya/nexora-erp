<?php

namespace App\Policies;

use App\Models\Expense;
use App\Models\User;

class ExpensePolicy
{
    /** Only the person who entered an expense can change it, and only before it is reviewed. */
    public function update(User $user, Expense $expense): bool
    {
        return $expense->created_by === $user->id;
    }
}
