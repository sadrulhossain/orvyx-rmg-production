<?php

namespace Database\Seeders;

use App\Models\Certification;
use App\Models\MaterialCategory;
use App\Models\Size;
use App\Models\Unit;
use App\Models\UnitConversion;

/**
 * Menu entries and starting records. Categories, units and sizes are the client's own once seeded, so they are only
 * written into an empty table. Standard certifications are added when missing and never overwritten.
 */
class MasterDataModuleSeeder extends ModuleSeeder
{
    public function run(): void
    {
        parent::run();

        if (MaterialCategory::query()->doesntExist()) {
            foreach (['FABRIC' => 'Fabric', 'YARN' => 'Yarn', 'THREAD' => 'Sewing thread', 'TRIM' => 'Trims and accessories', 'LABEL' => 'Labels and tags', 'PACKING' => 'Packing materials'] as $code => $name) {
                MaterialCategory::query()->create(compact('code', 'name'));
            }
        }

        if (Unit::query()->doesntExist()) {
            foreach (['pcs' => 'Piece', 'doz' => 'Dozen', 'grs' => 'Gross', 'm' => 'Metre', 'yd' => 'Yard', 'kg' => 'Kilogram', 'g' => 'Gram', 'cone' => 'Cone', 'roll' => 'Roll'] as $code => $name) {
                Unit::query()->create(compact('code', 'name'));
            }

            $id = Unit::query()->pluck('id', 'code');

            foreach ([['doz', 'pcs', '12'], ['grs', 'pcs', '144'], ['yd', 'm', '0.9144'], ['kg', 'g', '1000']] as [$from, $to, $factor]) {
                UnitConversion::query()->create(['from_unit_id' => $id[$from], 'to_unit_id' => $id[$to], 'factor' => $factor]);
            }
        }

        if (Size::query()->doesntExist()) {
            foreach (['XS', 'S', 'M', 'L', 'XL', 'XXL'] as $i => $code) {
                Size::query()->create(['code' => $code, 'name' => $code, 'sort_order' => ($i + 1) * 10]);
            }
        }

        foreach (config('certifications.defaults') as $code => $name) {
            Certification::query()->firstOrCreate(compact('code'), compact('name'));
        }
    }

    protected function menus(): array
    {
        $item = fn (string $title, string $module, string $icon): array => [
            'title' => $title, 'permission' => "{$module}.view", 'path' => '/'.str_replace('_', '-', $module), 'icon' => $icon,
        ];

        return [
            ['title' => 'Master data', 'sort' => 30, 'children' => [
                $item('Buyers', 'buyers', 'briefcase'),
                $item('Materials', 'materials', 'layers'),
                $item('Material categories', 'material_categories', 'folder'),
                $item('Sizes', 'sizes', 'list'),
                $item('Colours', 'colours', 'image'),
                $item('Units', 'units', 'tag'),
                $item('Unit conversions', 'unit_conversions', 'history'),
                $item('Certifications', 'certifications', 'shield'),
            ]],
        ];
    }
}
