<?php

namespace App\Policies;

use App\Models\User;

/** Superadmin is handled by Gate::before. Permissions are declared in config/permissions.php. */
class ColourPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->checkPermissionTo('colours.view');
    }

    public function view(User $user): bool
    {
        return $user->checkPermissionTo('colours.view');
    }

    public function create(User $user): bool
    {
        return $user->checkPermissionTo('colours.create');
    }

    public function update(User $user): bool
    {
        return $user->checkPermissionTo('colours.update');
    }

    public function delete(User $user): bool
    {
        return $user->checkPermissionTo('colours.delete');
    }
}
