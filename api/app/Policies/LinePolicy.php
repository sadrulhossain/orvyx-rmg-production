<?php

namespace App\Policies;

use App\Models\User;

/** Superadmin is handled by Gate::before. Permissions are declared in config/permissions.php. */
class LinePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->checkPermissionTo('lines.view');
    }

    public function view(User $user): bool
    {
        return $user->checkPermissionTo('lines.view');
    }

    public function create(User $user): bool
    {
        return $user->checkPermissionTo('lines.create');
    }

    public function update(User $user): bool
    {
        return $user->checkPermissionTo('lines.update');
    }

    public function delete(User $user): bool
    {
        return $user->checkPermissionTo('lines.delete');
    }
}
