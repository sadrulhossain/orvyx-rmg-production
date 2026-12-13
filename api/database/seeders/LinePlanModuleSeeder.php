<?php

namespace Database\Seeders;

/** Permissions are declared in config/permissions.php; this adds the menu entry. */
class LinePlanModuleSeeder extends ModuleSeeder
{
    protected function menus(): array
    {
        return [
            ['title' => 'Planning', 'sort' => 20, 'children' => [
                ['title' => 'Line setup', 'permission' => 'line_plans.view', 'path' => '/line-setup', 'icon' => 'settings', 'sort' => 6],
            ]],
        ];
    }
}
