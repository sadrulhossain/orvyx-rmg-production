<?php

namespace App\Policies;

use App\Models\User;

/** Superadmin is handled by Gate::before. Permissions are declared in config/permissions.php. */
class SectionPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->checkPermissionTo('sections.view');
    }

    public function view(User $user): bool
    {
        return $user->checkPermissionTo('sections.view');
    }

    public function create(User $user): bool
    {
        return $user->checkPermissionTo('sections.create');
    }

    public function update(User $user): bool
    {
        return $user->checkPermissionTo('sections.update');
    }

    public function delete(User $user): bool
    {
        return $user->checkPermissionTo('sections.delete');
    }
}
