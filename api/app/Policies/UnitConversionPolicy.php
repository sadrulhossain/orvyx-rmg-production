<?php

namespace App\Policies;

use App\Models\User;

/** Superadmin is handled by Gate::before. Permissions are declared in config/permissions.php. */
class UnitConversionPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->checkPermissionTo('unit_conversions.view');
    }

    public function view(User $user): bool
    {
        return $user->checkPermissionTo('unit_conversions.view');
    }

    public function create(User $user): bool
    {
        return $user->checkPermissionTo('unit_conversions.create');
    }

    public function update(User $user): bool
    {
        return $user->checkPermissionTo('unit_conversions.update');
    }

    public function delete(User $user): bool
    {
        return $user->checkPermissionTo('unit_conversions.delete');
    }
}
