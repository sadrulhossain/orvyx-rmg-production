<?php

namespace App\Policies;

use App\Models\User;

/** Superadmin is handled by Gate::before. Permissions are declared in config/permissions.php. */
class StylePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->checkPermissionTo('styles.view');
    }

    public function view(User $user): bool
    {
        return $user->checkPermissionTo('styles.view');
    }

    public function create(User $user): bool
    {
        return $user->checkPermissionTo('styles.create');
    }

    public function update(User $user): bool
    {
        return $user->checkPermissionTo('styles.update');
    }

    public function delete(User $user): bool
    {
        return $user->checkPermissionTo('styles.delete');
    }
}
