<?php

namespace App\Policies;

use App\Models\User;

/** Superadmin is handled by Gate::before. Permissions are declared in config/permissions.php. */
class DefectCodePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->checkPermissionTo('defect_codes.view');
    }

    public function view(User $user): bool
    {
        return $user->checkPermissionTo('defect_codes.view');
    }

    public function create(User $user): bool
    {
        return $user->checkPermissionTo('defect_codes.create');
    }

    public function update(User $user): bool
    {
        return $user->checkPermissionTo('defect_codes.update');
    }

    public function delete(User $user): bool
    {
        return $user->checkPermissionTo('defect_codes.delete');
    }
}
