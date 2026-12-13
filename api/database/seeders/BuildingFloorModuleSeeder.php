<?php

namespace Database\Seeders;

/** Permissions are declared in config/permissions.php; this adds the menu entry. */
class BuildingFloorModuleSeeder extends ModuleSeeder
{
    protected function menus(): array
    {
        return [
            ['title' => 'Floor setup', 'sort' => 28, 'children' => [
                ['title' => 'Building floors', 'permission' => 'building_floors.view', 'path' => '/building-floors', 'icon' => 'layers', 'sort' => 6],
            ]],
        ];
    }
}
