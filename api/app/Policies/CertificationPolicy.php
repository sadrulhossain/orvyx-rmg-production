<?php

namespace App\Policies;

use App\Models\User;

/** Superadmin is handled by Gate::before. Permissions are declared in config/permissions.php. */
class CertificationPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->checkPermissionTo('certifications.view');
    }

    public function view(User $user): bool
    {
        return $user->checkPermissionTo('certifications.view');
    }

    public function create(User $user): bool
    {
        return $user->checkPermissionTo('certifications.create');
    }

    public function update(User $user): bool
    {
        return $user->checkPermissionTo('certifications.update');
    }

    public function delete(User $user): bool
    {
        return $user->checkPermissionTo('certifications.delete');
    }
}
