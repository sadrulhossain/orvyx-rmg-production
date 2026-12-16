<?php

namespace Database\Seeders;

use App\Models\DefectCode;

/** Floor setup, line loading, cutting, floor tracking, quality, packing and live figures. Standard defect codes are added when missing. */
class ProductionModuleSeeder extends ModuleSeeder
{
    public function run(): void
    {
        parent::run();

        foreach (config('defect_codes.defaults') as $code => $default) {
            DefectCode::query()->firstOrCreate(compact('code'), [
                'name' => $default['label'], 'category' => $default['category'], 'severity' => $default['severity'],
            ]);
        }
    }

    protected function menus(): array
    {
        return [
            ['title' => 'Live dashboard', 'permission' => 'analytics.view', 'path' => '/live', 'icon' => 'home', 'sort' => 1],
            ['title' => 'Reports', 'permission' => 'reports.view', 'path' => '/reports', 'icon' => 'list', 'sort' => 30],
            ['title' => 'Operators', 'permission' => 'operators.view', 'path' => '/operators', 'icon' => 'users', 'sort' => 31],
            ['title' => 'Planning', 'sort' => 20, 'children' => [
                ['title' => 'Planner list', 'permission' => 'planner_list.view', 'path' => '/planner-list', 'icon' => 'check', 'sort' => 1],
                ['title' => 'Line loading', 'permission' => 'line_loading.view', 'path' => '/line-loading', 'icon' => 'layers', 'sort' => 5],
            ]],
            ['title' => 'Production', 'sort' => 25, 'children' => [
                ['title' => 'Cutting', 'permission' => 'cutting.view', 'path' => '/cutting', 'icon' => 'briefcase', 'sort' => 10],
                ['title' => 'Floor tracking', 'permission' => 'floor_tracking.view', 'path' => '/floor', 'icon' => 'list', 'sort' => 20],
                ['title' => 'Hourly report', 'permission' => 'floor_tracking.view', 'path' => '/hourly', 'icon' => 'list', 'sort' => 25],
                ['title' => 'Outsourced work', 'permission' => 'outsourced_jobs.view', 'path' => '/outsourced', 'icon' => 'globe', 'sort' => 30],
                ['title' => 'Quality', 'permission' => 'quality.view', 'path' => '/quality', 'icon' => 'shield', 'sort' => 40],
                ['title' => 'Finishing stations', 'permission' => 'stations.view', 'path' => '/stations', 'icon' => 'check', 'sort' => 45],
                ['title' => 'Final inspections', 'permission' => 'inspections.view', 'path' => '/inspections', 'icon' => 'check', 'sort' => 50],
                ['title' => 'Packing and delivery', 'permission' => 'cartons.view', 'path' => '/packing', 'icon' => 'folder', 'sort' => 60],
            ]],
            ['title' => 'Floor setup', 'sort' => 28, 'children' => [
                ['title' => 'Sections', 'permission' => 'sections.view', 'path' => '/sections', 'icon' => 'folder', 'sort' => 10],
                ['title' => 'Lines', 'permission' => 'lines.view', 'path' => '/lines', 'icon' => 'list', 'sort' => 20],
                ['title' => 'Machines', 'permission' => 'machines.view', 'path' => '/machines', 'icon' => 'settings', 'sort' => 30],
                ['title' => 'Operations', 'permission' => 'operations.view', 'path' => '/operations', 'icon' => 'check', 'sort' => 40],
                ['title' => 'Process templates', 'permission' => 'process_templates.view', 'path' => '/process-templates', 'icon' => 'globe', 'sort' => 50],
                ['title' => 'Defect codes', 'permission' => 'defect_codes.view', 'path' => '/defect-codes', 'icon' => 'list', 'sort' => 60],
                ['title' => 'Line staff', 'permission' => 'line_staff.view', 'path' => '/line-staff', 'icon' => 'folder', 'sort' => 70],
            ]],
        ];
    }
}
