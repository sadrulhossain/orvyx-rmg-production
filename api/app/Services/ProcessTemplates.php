<?php

namespace App\Services;

use App\Models\Order;
use App\Models\OrderStage;
use App\Models\ProcessTemplate;

/** Process templates: the config default, or the client's version of it. */
class ProcessTemplates
{
    /**
     * Stages in the order they are listed; a stage only follows stages listed before it.
     *
     * @return list<array{key: string, label: string, type: string, after: list<string>, rework_to: ?string, optional: bool, outsourceable: bool}>
     */
    public function stages(string $garmentType): array
    {
        $stored = ProcessTemplate::query()->where('garment_type', $garmentType)->first();

        return $stored !== null ? array_map(self::stage(...), $stored->stages) : $this->defaults($garmentType);
    }

    /** @return list<array{key: string, label: string, type: string, after: list<string>, rework_to: ?string, optional: bool, outsourceable: bool}> */
    public function defaults(string $garmentType): array
    {
        $stages = config("process_templates.defaults.{$garmentType}.stages", []);

        return array_map(fn (string $key) => self::stage(['key' => $key, ...$stages[$key]]), array_keys($stages));
    }

    /** Gives the order its own copy, once: a later template change never alters it. */
    public function copyTo(Order $order): void
    {
        if ($order->stages()->exists()) {
            return;
        }

        foreach ($this->stages($order->style->garment_type) as $sort => $stage) {
            $order->stages()->create([...$stage, 'sort' => $sort]);
        }
    }

    /** @return array<string, OrderStage> the order's stages that are switched on, by key */
    public function active(Order $order): array
    {
        return $order->stages()->where('enabled', true)->orderBy('sort')->get()->keyBy('key')->all();
    }

    /**
     * @param  array<string, mixed>  $stage
     * @return array{key: string, label: string, type: string, after: list<string>, rework_to: ?string, optional: bool, outsourceable: bool}
     */
    private static function stage(array $stage): array
    {
        return [
            'key' => (string) $stage['key'],
            'label' => (string) $stage['label'],
            'type' => (string) $stage['type'],
            'after' => array_values($stage['after'] ?? []),
            'rework_to' => $stage['rework_to'] ?? null,
            'optional' => (bool) ($stage['optional'] ?? false),
            'outsourceable' => (bool) ($stage['outsourceable'] ?? false),
        ];
    }
}
