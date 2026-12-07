<?php

namespace App\Policies;

use App\Models\User;

/** Superadmin is handled by Gate::before. Permissions are declared in config/permissions.php. */
class OrderPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->checkPermissionTo('orders.view');
    }

    public function view(User $user): bool
    {
        return $user->checkPermissionTo('orders.view');
    }

    public function create(User $user): bool
    {
        return $user->checkPermissionTo('orders.create');
    }

    public function update(User $user): bool
    {
        return $user->checkPermissionTo('orders.update');
    }

    public function close(User $user): bool
    {
        return $user->checkPermissionTo('orders.close');
    }

    public function delete(User $user): bool
    {
        return $user->checkPermissionTo('orders.delete');
    }
}
