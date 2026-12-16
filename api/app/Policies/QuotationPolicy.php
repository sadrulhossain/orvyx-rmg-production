<?php

namespace App\Policies;

use App\Models\User;

/** Superadmin is handled by Gate::before. Permissions are declared in config/permissions.php. */
class QuotationPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->checkPermissionTo('quotations.view');
    }

    public function view(User $user): bool
    {
        return $user->checkPermissionTo('quotations.view');
    }

    public function create(User $user): bool
    {
        return $user->checkPermissionTo('quotations.create');
    }

    public function update(User $user): bool
    {
        return $user->checkPermissionTo('quotations.update');
    }

    public function delete(User $user): bool
    {
        return $user->checkPermissionTo('quotations.delete');
    }
}
