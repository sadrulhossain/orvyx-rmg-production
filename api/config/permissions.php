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
        'buyers' => [
            'view' => 'View Buyers',
            'create' => 'Create Buyers',
            'update' => 'Edit Buyers',
            'delete' => 'Delete Buyers',
        ],
        'material_categories' => [
            'view' => 'View Material Categories',
            'create' => 'Create Material Categories',
            'update' => 'Edit Material Categories',
            'delete' => 'Delete Material Categories',
        ],
        'materials' => [
            'view' => 'View Materials',
            'create' => 'Create Materials',
            'update' => 'Edit Materials',
            'delete' => 'Delete Materials',
        ],
        'units' => [
            'view' => 'View Units',
            'create' => 'Create Units',
            'update' => 'Edit Units',
            'delete' => 'Delete Units',
        ],
        'unit_conversions' => [
            'view' => 'View Unit Conversions',
            'create' => 'Create Unit Conversions',
            'update' => 'Edit Unit Conversions',
            'delete' => 'Delete Unit Conversions',
        ],
        'sizes' => [
            'view' => 'View Sizes',
            'create' => 'Create Sizes',
            'update' => 'Edit Sizes',
            'delete' => 'Delete Sizes',
        ],
        'colours' => [
            'view' => 'View Colours',
            'create' => 'Create Colours',
            'update' => 'Edit Colours',
            'delete' => 'Delete Colours',
        ],
        'certifications' => [
            'view' => 'View Certifications',
            'create' => 'Create Certifications',
            'update' => 'Edit Certifications',
            'delete' => 'Delete Certifications',
        ],
        'styles' => [
            'view' => 'View Styles',
            'create' => 'Create Styles',
            'update' => 'Edit Styles',
            'delete' => 'Delete Styles',
        ],
        'orders' => [
            'view' => 'View Orders',
            'create' => 'Create Orders',
            'update' => 'Edit Orders',
            'close' => 'Approve order closing',
            'delete' => 'Delete Orders',
        ],
        'order_plans' => [
            'view' => 'View order plans and batches',
            'create' => 'Plan orders',
            'update' => 'Rebuild order plans',
            'delete' => 'Remove order plans',
        ],
        'material_readiness' => [
            'view' => 'View material received and the shortage list',
            'create' => 'Record material received',
            'delete' => 'Delete receipts',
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
            'buyers.view', 'buyers.create', 'buyers.update', 'buyers.delete',
            'material_categories.view', 'material_categories.create', 'material_categories.update', 'material_categories.delete',
            'materials.view', 'materials.create', 'materials.update', 'materials.delete',
            'units.view', 'units.create', 'units.update', 'units.delete',
            'unit_conversions.view', 'unit_conversions.create', 'unit_conversions.update', 'unit_conversions.delete',
            'sizes.view', 'sizes.create', 'sizes.update', 'sizes.delete',
            'colours.view', 'colours.create', 'colours.update', 'colours.delete',
            'certifications.view', 'certifications.create', 'certifications.update', 'certifications.delete',
            'styles.view', 'styles.create', 'styles.update', 'styles.delete',
            'orders.view', 'orders.create', 'orders.update', 'orders.delete', 'orders.close',
            'order_plans.view', 'order_plans.create', 'order_plans.update', 'order_plans.delete',
            'material_readiness.view', 'material_readiness.create', 'material_readiness.delete',
        ],
        'general_manager' => [
            'dashboard.view',
            'buyers.view', 'material_categories.view', 'materials.view', 'units.view',
            'unit_conversions.view', 'sizes.view', 'colours.view', 'certifications.view',
            'styles.view', 'orders.view', 'orders.close', 'order_plans.view', 'material_readiness.view',
        ],
        'merchandiser' => [
            'dashboard.view',
            'buyers.view', 'buyers.create', 'buyers.update', 'buyers.delete',
            'material_categories.view', 'material_categories.create', 'material_categories.update', 'material_categories.delete',
            'materials.view', 'materials.create', 'materials.update', 'materials.delete',
            'units.view', 'units.create', 'units.update', 'units.delete',
            'unit_conversions.view', 'unit_conversions.create', 'unit_conversions.update', 'unit_conversions.delete',
            'sizes.view', 'sizes.create', 'sizes.update', 'sizes.delete',
            'colours.view', 'colours.create', 'colours.update', 'colours.delete',
            'certifications.view', 'certifications.create', 'certifications.update', 'certifications.delete',
            'styles.view', 'styles.create', 'styles.update', 'styles.delete',
            'orders.view', 'orders.create', 'orders.update', 'orders.delete',
            'order_plans.view', 'material_readiness.view',
        ],
        'planner' => [
            'dashboard.view',
            'buyers.view', 'material_categories.view', 'materials.view', 'units.view',
            'unit_conversions.view', 'sizes.view', 'colours.view', 'certifications.view',
            'styles.view', 'orders.view',
            'order_plans.view', 'order_plans.create', 'order_plans.update', 'order_plans.delete',
            'material_readiness.view', 'material_readiness.create', 'material_readiness.delete',
        ],
        'cutting_incharge' => ['dashboard.view'],
        'line_supervisor' => ['dashboard.view'],
        'quality_inspector' => ['dashboard.view'],
        'finishing_packing_incharge' => ['dashboard.view'],
        'viewer' => ['dashboard.view'],
    ],

    /* Seeded roles that cannot be renamed or deleted (the superadmin role is always protected). */
    'system_roles' => ['admin'],

];
