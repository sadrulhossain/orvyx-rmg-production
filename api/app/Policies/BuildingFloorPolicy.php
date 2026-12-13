<?php

namespace App\Policies;

use App\Models\User;

/** Superadmin is handled by Gate::before. Permissions are declared in config/permissions.php. */
class BuildingFloorPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->checkPermissionTo('building_floors.view');
    }

    public function view(User $user): bool
    {
        return $user->checkPermissionTo('building_floors.view');
    }

    public function create(User $user): bool
    {
        return $user->checkPermissionTo('building_floors.create');
    }

    public function update(User $user): bool
    {
        return $user->checkPermissionTo('building_floors.update');
    }

    public function delete(User $user): bool
    {
        return $user->checkPermissionTo('building_floors.delete');
    }
}
