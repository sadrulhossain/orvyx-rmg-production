<?php

namespace Database\Seeders;

/** Floor setup, line loading and cutting. */
class ProductionModuleSeeder extends ModuleSeeder
{
    protected function menus(): array
    {
        return [
            ['title' => 'Planning', 'sort' => 20, 'children' => [
                ['title' => 'Line loading', 'permission' => 'line_loading.view', 'path' => '/line-loading', 'icon' => 'layers', 'sort' => 5],
            ]],
            ['title' => 'Production', 'sort' => 25, 'children' => [
                ['title' => 'Cutting', 'permission' => 'cutting.view', 'path' => '/cutting', 'icon' => 'briefcase', 'sort' => 10],
            ]],
            ['title' => 'Floor setup', 'sort' => 28, 'children' => [
                ['title' => 'Sections', 'permission' => 'sections.view', 'path' => '/sections', 'icon' => 'folder', 'sort' => 10],
                ['title' => 'Lines', 'permission' => 'lines.view', 'path' => '/lines', 'icon' => 'list', 'sort' => 20],
                ['title' => 'Machines', 'permission' => 'machines.view', 'path' => '/machines', 'icon' => 'settings', 'sort' => 30],
                ['title' => 'Operations', 'permission' => 'operations.view', 'path' => '/operations', 'icon' => 'check', 'sort' => 40],
                ['title' => 'Process templates', 'permission' => 'process_templates.view', 'path' => '/process-templates', 'icon' => 'globe', 'sort' => 50],
            ]],
        ];
    }
}
