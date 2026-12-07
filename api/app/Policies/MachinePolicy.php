<?php

namespace App\Policies;

use App\Models\User;

/** Superadmin is handled by Gate::before. Permissions are declared in config/permissions.php. */
class MachinePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->checkPermissionTo('machines.view');
    }

    public function view(User $user): bool
    {
        return $user->checkPermissionTo('machines.view');
    }

    public function create(User $user): bool
    {
        return $user->checkPermissionTo('machines.create');
    }

    public function update(User $user): bool
    {
        return $user->checkPermissionTo('machines.update');
    }

    public function delete(User $user): bool
    {
        return $user->checkPermissionTo('machines.delete');
    }
}
