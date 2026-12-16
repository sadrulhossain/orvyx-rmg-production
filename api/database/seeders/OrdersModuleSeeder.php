<?php

namespace Database\Seeders;

/** Styles, orders and the planner's shortage list. */
class OrdersModuleSeeder extends ModuleSeeder
{
    protected function menus(): array
    {
        return [
            ['title' => 'Orders', 'sort' => 10, 'children' => [
                ['title' => 'Orders', 'permission' => 'orders.view', 'path' => '/orders', 'icon' => 'file-text', 'sort' => 10],
                ['title' => 'Quotations', 'permission' => 'quotations.view', 'path' => '/quotations', 'icon' => 'list', 'sort' => 15],
                ['title' => 'Styles', 'permission' => 'styles.view', 'path' => '/styles', 'icon' => 'tag', 'sort' => 20],
            ]],
            ['title' => 'Planning', 'sort' => 20, 'children' => [
                ['title' => 'Shortage list', 'permission' => 'material_readiness.view', 'path' => '/shortages', 'icon' => 'info', 'sort' => 10],
            ]],
        ];
    }
}
