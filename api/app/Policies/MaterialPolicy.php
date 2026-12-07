<?php

namespace App\Policies;

use App\Models\User;

/** Superadmin is handled by Gate::before. Permissions are declared in config/permissions.php. */
class MaterialPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->checkPermissionTo('materials.view');
    }

    public function view(User $user): bool
    {
        return $user->checkPermissionTo('materials.view');
    }

    public function create(User $user): bool
    {
        return $user->checkPermissionTo('materials.create');
    }

    public function update(User $user): bool
    {
        return $user->checkPermissionTo('materials.update');
    }

    public function delete(User $user): bool
    {
        return $user->checkPermissionTo('materials.delete');
    }
}
