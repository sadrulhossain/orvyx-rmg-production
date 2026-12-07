<?php

namespace App\Policies;

use App\Models\User;

/** Superadmin is handled by Gate::before. Permissions are declared in config/permissions.php. */
class OperationPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->checkPermissionTo('operations.view');
    }

    public function view(User $user): bool
    {
        return $user->checkPermissionTo('operations.view');
    }

    public function create(User $user): bool
    {
        return $user->checkPermissionTo('operations.create');
    }

    public function update(User $user): bool
    {
        return $user->checkPermissionTo('operations.update');
    }

    public function delete(User $user): bool
    {
        return $user->checkPermissionTo('operations.delete');
    }
}
