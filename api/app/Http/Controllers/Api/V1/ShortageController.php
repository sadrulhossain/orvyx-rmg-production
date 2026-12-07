<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class ShortageController extends Controller
{
    /**
     * List material shortages
     *
     * Planned and running orders whose received quantity is below the requirement, the earliest need-by date first.
     * `search` matches the order number and the material.
     */
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('material_readiness.view');
        $request->validate(['search' => ['nullable', 'string', 'max:100']]);

        $received = DB::table('material_readiness')->groupBy('order_id', 'material_id')->selectRaw('order_id, material_id, sum(quantity) as total');
        $term = trim((string) $request->query('search'));

        $page = DB::table('plan_materials as p')
            ->join('order_plans as op', 'op.id', '=', 'p.order_plan_id')
            ->join('orders as o', 'o.id', '=', 'op.order_id')
            ->join('buyers as b', 'b.id', '=', 'o.buyer_id')
            ->join('materials as m', 'm.id', '=', 'p.material_id')
            ->join('units as u', 'u.id', '=', 'm.unit_id')
            ->leftJoinSub($received, 'r', fn ($join) => $join->on('r.order_id', '=', 'o.id')->on('r.material_id', '=', 'p.material_id'))
            ->whereIn('o.status', ['planned', 'in_production'])
            ->whereRaw('p.required_quantity > coalesce(r.total, 0)')
            ->when($term !== '', function ($q) use ($term): void {
                $like = '%'.addcslashes($term, '%_\\').'%';
                $q->where(fn ($w) => $w->where('o.number', 'ilike', $like)->orWhere('m.code', 'ilike', $like)->orWhere('m.name', 'ilike', $like));
            })
            ->orderBy('op.material_need_by')->orderBy('o.number')->orderBy('m.code')
            ->select([
                'p.id', 'o.id as order_id', 'o.number as order_number', 'b.name as buyer_name',
                'm.code as material_code', 'm.name as material_name', 'u.code as unit_code', 'p.required_quantity', 'op.material_need_by as need_by',
            ])
            ->selectRaw('coalesce(r.total, 0)::numeric(18,4) as received_quantity, (p.required_quantity - coalesce(r.total, 0))::numeric(18,4) as shortage_quantity, op.material_need_by < current_date as overdue')
            ->paginate(15);

        return response()->json([
            'data' => $page->items(),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()],
        ]);
    }
}
