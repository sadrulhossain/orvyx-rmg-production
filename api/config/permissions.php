<?php

/*
|--------------------------------------------------------------------------
| Permissions
|--------------------------------------------------------------------------
|
| The only place permissions are declared: module => [action => label]. The
| name is "<module>.<action>". Apply with `php artisan permissions:sync`
| (module seeders run it too). Every admin route must be guarded by one.
|
*/

return [

    'modules' => [
        'dashboard' => [
            'view' => 'View the dashboard',
        ],
        'users' => [
            'view' => 'View users and their sessions',
            'create' => 'Create users',
            'update' => 'Edit, suspend and sign out users',
            'delete' => 'Delete users',
        ],
        'roles' => [
            'view' => 'View roles and permissions',
            'create' => 'Create roles',
            'update' => 'Edit roles and their permissions',
            'delete' => 'Delete roles',
        ],
        'menus' => [
            'view' => 'View the menu tree',
            'update' => 'Rename, reorder and hide menus',
        ],
        'settings' => [
            'view' => 'View settings',
            'update' => 'Edit settings',
        ],
        'audit' => [
            'view' => 'View the audit log',
        ],
        // <make:module permissions> new modules are added above this line
    ],

    /*
    | Default roles => permissions granted when seeding (additive, never revokes). Every role listed here is
    | seeded and can be edited by the client; each module phase adds its permissions to the roles that need them.
    */
    'grants' => [
        'admin' => [
            'dashboard.view',
            'users.view', 'users.create', 'users.update', 'users.delete',
            'roles.view', 'roles.create', 'roles.update', 'roles.delete',
            'menus.view', 'menus.update',
            'settings.view', 'settings.update',
            'audit.view',
        ],
        'general_manager' => ['dashboard.view'],
        'merchandiser' => ['dashboard.view'],
        'planner' => ['dashboard.view'],
        'cutting_incharge' => ['dashboard.view'],
        'line_supervisor' => ['dashboard.view'],
        'quality_inspector' => ['dashboard.view'],
        'finishing_packing_incharge' => ['dashboard.view'],
        'viewer' => ['dashboard.view'],
    ],

    /* Seeded roles that cannot be renamed or deleted (the superadmin role is always protected). */
    'system_roles' => ['admin'],

];
