<?php

namespace App\Policies;

use App\Models\User;

/** Superadmin is handled by Gate::before. Permissions are declared in config/permissions.php. */
class BuildingPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->checkPermissionTo('buildings.view');
    }

    public function view(User $user): bool
    {
        return $user->checkPermissionTo('buildings.view');
    }

    public function create(User $user): bool
    {
        return $user->checkPermissionTo('buildings.create');
    }

    public function update(User $user): bool
    {
        return $user->checkPermissionTo('buildings.update');
    }

    public function delete(User $user): bool
    {
        return $user->checkPermissionTo('buildings.delete');
    }
}
