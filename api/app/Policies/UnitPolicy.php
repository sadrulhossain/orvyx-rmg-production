<?php

namespace App\Policies;

use App\Models\User;

/** Superadmin is handled by Gate::before. Permissions are declared in config/permissions.php. */
class UnitPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->checkPermissionTo('units.view');
    }

    public function view(User $user): bool
    {
        return $user->checkPermissionTo('units.view');
    }

    public function create(User $user): bool
    {
        return $user->checkPermissionTo('units.create');
    }

    public function update(User $user): bool
    {
        return $user->checkPermissionTo('units.update');
    }

    public function delete(User $user): bool
    {
        return $user->checkPermissionTo('units.delete');
    }
}
