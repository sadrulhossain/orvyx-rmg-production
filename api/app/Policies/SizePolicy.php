<?php

namespace App\Policies;

use App\Models\User;

/** Superadmin is handled by Gate::before. Permissions are declared in config/permissions.php. */
class SizePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->checkPermissionTo('sizes.view');
    }

    public function view(User $user): bool
    {
        return $user->checkPermissionTo('sizes.view');
    }

    public function create(User $user): bool
    {
        return $user->checkPermissionTo('sizes.create');
    }

    public function update(User $user): bool
    {
        return $user->checkPermissionTo('sizes.update');
    }

    public function delete(User $user): bool
    {
        return $user->checkPermissionTo('sizes.delete');
    }
}
