<?php

namespace Paymenter\Extensions\Others\BloxentStock;

use App\Models\User;

class StockPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('admin.bxstock.view');
    }

    public function view(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $user->hasPermission('admin.bxstock.update');
    }

    public function update(User $user): bool
    {
        return $this->create($user);
    }

    public function delete(User $user): bool
    {
        return $this->create($user);
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
