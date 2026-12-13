<?php

namespace Database\Seeders;

/** Permissions are declared in config/permissions.php; this adds the menu entry. */
class BuildingModuleSeeder extends ModuleSeeder
{
    protected function menus(): array
    {
        return [
            ['title' => 'Floor setup', 'sort' => 28, 'children' => [
                ['title' => 'Buildings', 'permission' => 'buildings.view', 'path' => '/buildings', 'icon' => 'folder', 'sort' => 5],
            ]],
        ];
    }
}
