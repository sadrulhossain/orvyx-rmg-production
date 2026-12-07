<?php

namespace Database\Seeders;

use App\Models\Menu;
use App\Support\PermissionCatalog;
use Illuminate\Database\Seeder;

/**
 * Base class for module seeders. Permissions and default role grants are declared in
 * config/permissions.php (applied here through `permissions:sync`); a module seeder adds
 * its menu rows. Register it in DatabaseSeeder.
 *
 * Menu node: ['title' => string, 'permission' => ?string, 'path' => ?string,
 *             'icon' => ?string, 'sort' => ?int, 'children' => list<node>]
 * A node without 'permission' is a group.
 */
abstract class ModuleSeeder extends Seeder
{
    public const GUARD = PermissionCatalog::GUARD;

    /** @return list<array<string, mixed>> */
    abstract protected function menus(): array;

    public function run(): void
    {
        PermissionCatalog::sync();

        $this->seedMenus($this->menus(), null);
    }

    /**
     * Adds missing rows and keeps what the client changed (name, icon, order, visibility, group).
     * Only the path follows the code.
     *
     * @param  list<array<string, mixed>>  $nodes
     */
    private function seedMenus(array $nodes, ?int $parentId): void
    {
        foreach ($nodes as $i => $node) {
            $permission = $node['permission'] ?? null;
            $menu = $permission !== null
                ? Menu::query()->firstOrNew(['permission_name' => $permission])
                : $this->group($node, $parentId);

            if (! $menu->exists) {
                $menu->fill([
                    'parent_id' => $parentId,
                    'title' => $node['title'],
                    'icon' => $node['icon'] ?? null,
                    'sort' => $node['sort'] ?? ($i + 1) * 10,
                ]);
            }

            $menu->path = $node['path'] ?? null;
            $menu->save();

            $this->seedMenus($node['children'] ?? [], $menu->id);
        }
    }

    /**
     * A renamed group is found through one of its entries, so it is not created a second time.
     *
     * @param  array<string, mixed>  $node
     */
    private function group(array $node, ?int $parentId): Menu
    {
        $children = array_filter(array_column($node['children'] ?? [], 'permission'));
        $known = Menu::query()->whereIn('permission_name', $children)->whereNotNull('parent_id')->first();

        return $known?->parent
            ?? Menu::query()->firstOrNew(['permission_name' => null, 'parent_id' => $parentId, 'title' => $node['title']]);
    }
}
