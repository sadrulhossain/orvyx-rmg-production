<?php

namespace App\Policies;

use App\Models\User;

/** Superadmin is handled by Gate::before. Permissions are declared in config/permissions.php. */
class MaterialCategoryPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->checkPermissionTo('material_categories.view');
    }

    public function view(User $user): bool
    {
        return $user->checkPermissionTo('material_categories.view');
    }

    public function create(User $user): bool
    {
        return $user->checkPermissionTo('material_categories.create');
    }

    public function update(User $user): bool
    {
        return $user->checkPermissionTo('material_categories.update');
    }

    public function delete(User $user): bool
    {
        return $user->checkPermissionTo('material_categories.delete');
    }
}
