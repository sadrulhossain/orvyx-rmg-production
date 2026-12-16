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
        'sections' => [
            'view' => 'View Sections',
            'create' => 'Create Sections',
            'update' => 'Edit Sections',
            'delete' => 'Delete Sections',
        ],
        'lines' => [
            'view' => 'View Lines',
            'create' => 'Create Lines',
            'update' => 'Edit Lines',
            'delete' => 'Delete Lines',
        ],
        'machines' => [
            'view' => 'View Machines',
            'create' => 'Create Machines',
            'update' => 'Edit Machines',
            'delete' => 'Delete Machines',
        ],
        'operations' => [
            'view' => 'View Operations',
            'create' => 'Create Operations',
            'update' => 'Edit Operations',
            'delete' => 'Delete Operations',
        ],
        'process_templates' => [
            'view' => 'View process templates',
            'update' => 'Change process templates',
        ],
        'line_loading' => [
            'view' => 'View line loading and targets',
            'create' => 'Load orders on lines',
            'delete' => 'Take orders off lines',
        ],
        'line_plans' => [
            'view' => 'View line setups',
            'create' => 'Set orders up on lines and save setups',
            'update' => 'Change line setups and assign machines and operators',
            'delete' => 'Delete line setups',
        ],
        'cutting' => [
            'view' => 'View lays and bundles',
            'create' => 'Plan lays',
            'update' => 'Cut lays and replace panels',
            'delete' => 'Delete and reopen lays',
        ],
        'defect_codes' => [
            'view' => 'View Defect Codes',
            'create' => 'Create Defect Codes',
            'update' => 'Edit Defect Codes',
            'delete' => 'Delete Defect Codes',
        ],
        'floor_tracking' => [
            'view' => 'View stage counts, hourly output and work in progress',
            'create' => 'Record stage counts',
            'delete' => 'Remove wrong stage counts',
            'all_lines' => 'Work on every line, not only assigned ones',
        ],
        'outsourced_jobs' => [
            'view' => 'View outsourced work',
            'create' => 'Add outsourced jobs',
            'update' => 'Send and receive outsourced work',
            'delete' => 'Delete outsourced jobs',
        ],
        'quality' => [
            'view' => 'View defects and rework',
            'create' => 'Record defects and rework results',
            'delete' => 'Remove wrong defect entries',
        ],
        'inspections' => [
            'view' => 'View final inspections',
            'create' => 'Open final inspections',
            'update' => 'Record inspection results',
            'delete' => 'Delete pending inspections',
        ],
        'line_staff' => [
            'view' => 'View who works on each line',
            'update' => 'Assign users to lines',
        ],
        'cartons' => [
            'view' => 'View cartons and packing lists',
            'create' => 'Pack cartons',
            'update' => 'Make packing lists and close packing',
            'delete' => 'Remove cartons and packing lists',
        ],
        'deliveries' => [
            'view' => 'View deliveries and buyer returns',
            'create' => 'Dispatch deliveries',
            'update' => 'Record buyer returns',
            'delete' => 'Remove wrong deliveries and returns',
        ],
        'analytics' => [
            'view' => 'View live dashboards and the wall board',
        ],
        'planner_list' => [
            'view' => 'View the planner list',
        ],
        'notifications' => [
            'view' => 'Receive alerts',
        ],
        'reports' => [
            'view' => 'View and export reports',
        ],
        'operators' => [
            'view' => 'View operators and station computers',
            'create' => 'Add operators',
            'update' => 'Change operators, reset PINs and set station computers',
            'delete' => 'Delete operators',
        ],
        'buildings' => [
            'view' => 'View Buildings',
            'create' => 'Create Buildings',
            'update' => 'Edit Buildings',
            'delete' => 'Delete Buildings',
        ],
        'building_floors' => [
            'view' => 'View Building Floors',
            'create' => 'Create Building Floors',
            'update' => 'Edit Building Floors',
            'delete' => 'Delete Building Floors',
        ],
        'quotations' => [
            'view' => 'View Quotations',
            'create' => 'Create Quotations',
            'update' => 'Edit Quotations',
            'delete' => 'Delete Quotations',
        ],
        'stations' => [
            'view' => 'View the stations after sewing and their checks',
            'record' => 'Record station counts and quality checks',
            'assign' => 'Set who records each station',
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
            'stations.view', 'stations.record', 'stations.assign',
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
            'quotations.view', 'quotations.create', 'quotations.update', 'quotations.delete',
            'order_plans.view', 'order_plans.create', 'order_plans.update', 'order_plans.delete',
            'material_readiness.view', 'material_readiness.create', 'material_readiness.delete',
            'sections.view', 'sections.create', 'sections.update', 'sections.delete',
            'buildings.view', 'buildings.create', 'buildings.update', 'buildings.delete',
            'building_floors.view', 'building_floors.create', 'building_floors.update', 'building_floors.delete',
            'lines.view', 'lines.create', 'lines.update', 'lines.delete',
            'machines.view', 'machines.create', 'machines.update', 'machines.delete',
            'operations.view', 'operations.create', 'operations.update', 'operations.delete',
            'process_templates.view', 'process_templates.update',
            'line_loading.view', 'line_loading.create', 'line_loading.delete',
            'line_plans.view', 'line_plans.create', 'line_plans.update', 'line_plans.delete',
            'cutting.view', 'cutting.create', 'cutting.update', 'cutting.delete',
            'defect_codes.view', 'defect_codes.create', 'defect_codes.update', 'defect_codes.delete',
            'floor_tracking.view', 'floor_tracking.create', 'floor_tracking.delete', 'floor_tracking.all_lines',
            'outsourced_jobs.view', 'outsourced_jobs.create', 'outsourced_jobs.update', 'outsourced_jobs.delete',
            'quality.view', 'quality.create', 'quality.delete',
            'inspections.view', 'inspections.create', 'inspections.update', 'inspections.delete',
            'line_staff.view', 'line_staff.update',
            'cartons.view', 'cartons.create', 'cartons.update', 'cartons.delete',
            'deliveries.view', 'deliveries.create', 'deliveries.update', 'deliveries.delete',
            'analytics.view', 'planner_list.view', 'notifications.view',
            'reports.view', 'operators.view', 'operators.create', 'operators.update', 'operators.delete',
        ],
        'general_manager' => [
            'dashboard.view', 'stations.view',
            'buyers.view', 'material_categories.view', 'materials.view', 'units.view',
            'unit_conversions.view', 'sizes.view', 'colours.view', 'certifications.view',
            'styles.view', 'orders.view', 'orders.close', 'order_plans.view', 'material_readiness.view', 'quotations.view',
            'sections.view', 'buildings.view', 'building_floors.view', 'lines.view', 'machines.view', 'operations.view', 'line_plans.view',
            'process_templates.view', 'line_loading.view', 'cutting.view',
            'defect_codes.view', 'floor_tracking.view', 'floor_tracking.all_lines', 'outsourced_jobs.view', 'quality.view', 'inspections.view', 'line_staff.view', 'cartons.view', 'deliveries.view',
            'analytics.view', 'planner_list.view', 'notifications.view',
            'reports.view', 'operators.view',
        ],
        'merchandiser' => [
            'dashboard.view', 'stations.view',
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
            'quotations.view', 'quotations.create', 'quotations.update', 'quotations.delete',
            'process_templates.view', 'line_loading.view',
            'line_plans.view',
            'floor_tracking.view', 'floor_tracking.all_lines', 'outsourced_jobs.view', 'quality.view', 'inspections.view', 'cartons.view', 'deliveries.view', 'deliveries.update',
            'analytics.view', 'planner_list.view',
            'reports.view',
        ],
        'planner' => [
            'dashboard.view', 'stations.view', 'stations.assign',
            'buyers.view', 'material_categories.view', 'materials.view', 'units.view',
            'unit_conversions.view', 'sizes.view', 'colours.view', 'certifications.view',
            'styles.view', 'orders.view',
            'order_plans.view', 'order_plans.create', 'order_plans.update', 'order_plans.delete',
            'material_readiness.view', 'material_readiness.create', 'material_readiness.delete',
            'sections.view', 'sections.create', 'sections.update', 'sections.delete',
            'buildings.view', 'buildings.create', 'buildings.update', 'buildings.delete',
            'building_floors.view', 'building_floors.create', 'building_floors.update', 'building_floors.delete',
            'lines.view', 'lines.create', 'lines.update', 'lines.delete',
            'machines.view', 'machines.create', 'machines.update', 'machines.delete',
            'operations.view', 'operations.create', 'operations.update', 'operations.delete',
            'process_templates.view', 'process_templates.update',
            'line_loading.view', 'line_loading.create', 'line_loading.delete',
            'line_plans.view', 'line_plans.create', 'line_plans.update', 'line_plans.delete',
            'cutting.view',
            'defect_codes.view', 'floor_tracking.view', 'floor_tracking.all_lines', 'outsourced_jobs.view', 'outsourced_jobs.create', 'outsourced_jobs.update', 'outsourced_jobs.delete',
            'quality.view', 'inspections.view', 'line_staff.view', 'line_staff.update', 'cartons.view', 'deliveries.view',
            'analytics.view', 'planner_list.view', 'notifications.view',
            'reports.view',
        ],
        'cutting_incharge' => [
            'dashboard.view',
            'styles.view', 'orders.view', 'materials.view', 'colours.view', 'sizes.view',
            'line_loading.view',
            'cutting.view', 'cutting.create', 'cutting.update', 'cutting.delete',
            'analytics.view',
        ],
        'line_supervisor' => ['dashboard.view', 'line_loading.view', 'floor_tracking.view', 'floor_tracking.create', 'floor_tracking.delete', 'quality.view', 'analytics.view', 'notifications.view'],
        'quality_inspector' => [
            'dashboard.view', 'stations.view', 'stations.record', 'floor_tracking.view', 'floor_tracking.create', 'floor_tracking.delete',
            'quality.view', 'quality.create', 'quality.delete', 'inspections.view', 'inspections.create', 'inspections.update', 'defect_codes.view',
            'analytics.view',
        ],
        'finishing_packing_incharge' => [
            'dashboard.view', 'stations.view', 'stations.record', 'floor_tracking.view', 'floor_tracking.create', 'floor_tracking.delete',
            'cartons.view', 'cartons.create', 'cartons.update', 'cartons.delete', 'deliveries.view', 'deliveries.create', 'deliveries.update',
            'analytics.view', 'notifications.view',
        ],
        'viewer' => ['dashboard.view', 'analytics.view', 'floor_tracking.all_lines'],
    ],

    /* Seeded roles that cannot be renamed or deleted (the superadmin role is always protected). */
    'system_roles' => ['admin'],

];
