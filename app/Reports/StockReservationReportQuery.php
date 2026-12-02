<?php

namespace App\Reports;

use App\Support\WorkOrderStatus;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Active stock reservations held by PKB (work order) sparepart lines, one row per
 * line, grouped per sparepart (longest-held sparepart first, oldest line first
 * within it) — used by the "Reservasi PKB" mode of the stock report to trace work
 * orders that keep holding stock and the vehicle they are for.
 */
class StockReservationReportQuery
{
    public static function build(array $branchIds, ?string $sparepartSearch, ?string $pkbSearch): Builder
    {
        $columns = [
            'work_order_sparepart_lines.id',
            'work_orders.id',
            'work_orders.number',
            'work_orders.work_order_date',
            'work_orders.status',
            'vehicles.plate_number',
            'vehicle_brands.name',
            'vehicle_types.name',
            'customers.name',
            'sparepart_branches.id',
            'spareparts.code',
            'spareparts.name',
            'branches.name',
        ];

        return DB::table('inventory_reservations')
            ->join('work_order_sparepart_lines', 'work_order_sparepart_lines.id', '=', 'inventory_reservations.reference_id')
            ->join('work_orders', 'work_orders.id', '=', 'work_order_sparepart_lines.work_order_id')
            ->join('vehicles', 'vehicles.id', '=', 'work_orders.vehicle_id')
            ->join('vehicle_brands', 'vehicle_brands.id', '=', 'vehicles.brand_id')
            ->join('vehicle_types', 'vehicle_types.id', '=', 'vehicles.type_id')
            ->join('customers', 'customers.id', '=', 'work_orders.customer_id')
            ->join('sparepart_branches', 'sparepart_branches.id', '=', 'inventory_reservations.sparepart_branch_id')
            ->join('spareparts', 'spareparts.id', '=', 'sparepart_branches.sparepart_id')
            ->join('branches', 'branches.id', '=', 'inventory_reservations.branch_id')
            ->where('inventory_reservations.status', 'active')
            ->where('inventory_reservations.reservation_type', 'pkb')
            ->where('inventory_reservations.reference_type', 'work_order_sparepart_line')
            ->whereIn('inventory_reservations.branch_id', $branchIds)
            ->when($sparepartSearch, function ($query, $term) {
                $escaped = addcslashes($term, '%_\\');
                $query->where(function ($inner) use ($escaped) {
                    $inner->where('spareparts.code', 'like', "%{$escaped}%")
                        ->orWhere('spareparts.name', 'like', "%{$escaped}%");
                });
            })
            ->when($pkbSearch, function ($query, $term) {
                $escaped = addcslashes($term, '%_\\');
                $compact = addcslashes(str_replace(' ', '', $term), '%_\\');
                $query->where(function ($inner) use ($escaped, $compact) {
                    $inner->where('work_orders.number', 'like', "%{$escaped}%")
                        ->orWhere('vehicles.plate_number', 'like', "%{$escaped}%")
                        // "B1234XYZ" should still find "B 1234 XYZ".
                        ->orWhereRaw("REPLACE(vehicles.plate_number, ' ', '') LIKE ?", ["%{$compact}%"]);
                });
            })
            ->select([
                'work_order_sparepart_lines.id as work_order_sparepart_line_id',
                'work_orders.id as work_order_id',
                'work_orders.number as work_order_number',
                'work_orders.work_order_date',
                'work_orders.status as work_order_status',
                'vehicles.plate_number',
                'vehicle_brands.name as brand_name',
                'vehicle_types.name as type_name',
                'customers.name as customer_name',
                'sparepart_branches.id as sparepart_branch_id',
                'spareparts.code as sparepart_code',
                'spareparts.name as sparepart_name',
                'branches.name as branch_name',
            ])
            ->selectRaw('SUM(inventory_reservations.qty) as reserved_qty')
            ->selectRaw('MIN(inventory_reservations.created_at) as reserved_at')
            // Oldest reservation of the whole sparepart group, so rows come out grouped
            // per sparepart with the longest-held sparepart first.
            ->selectRaw('MIN(MIN(inventory_reservations.created_at)) OVER (PARTITION BY sparepart_branches.id) as group_reserved_at')
            ->groupBy($columns)
            ->orderBy('group_reserved_at')
            ->orderBy('sparepart_branches.id')
            ->orderBy('reserved_at')
            ->orderBy('work_order_sparepart_lines.id');
    }

    /**
     * One row per sparepart (per branch) that has reservations in $rows, oldest
     * reservation first — the unit the web view paginates on.
     */
    public static function groups(Builder $rows): Builder
    {
        return DB::query()
            ->fromSub((clone $rows)->reorder(), 'reservation_rows')
            ->select(['sparepart_branch_id', 'sparepart_code', 'sparepart_name', 'branch_name'])
            ->selectRaw('MIN(reserved_at) as oldest_reserved_at')
            ->groupBy(['sparepart_branch_id', 'sparepart_code', 'sparepart_name', 'branch_name'])
            ->orderBy('oldest_reserved_at')
            ->orderBy('sparepart_branch_id');
    }

    /**
     * Paginated sparepart groups, each carrying its PKB rows in `lines`.
     */
    public static function paginateGroups(Builder $rows, int $perPage): \Illuminate\Contracts\Pagination\LengthAwarePaginator
    {
        $groups = self::groups($rows)->paginate($perPage);
        $lines = (clone $rows)
            ->whereIn('sparepart_branches.id', $groups->pluck('sparepart_branch_id')->all())
            ->get()
            ->groupBy('sparepart_branch_id');

        $groups->getCollection()->each(function ($group) use ($lines) {
            $group->lines = $lines->get($group->sparepart_branch_id, collect());
        });

        return $groups;
    }

    /**
     * @return object{total_pkb:int, total_qty:float|string, oldest_reserved_at:?string}
     */
    public static function summary(Builder $rows): object
    {
        return DB::query()
            ->fromSub((clone $rows)->reorder(), 'reservation_rows')
            ->selectRaw('COUNT(DISTINCT work_order_id) as total_pkb')
            ->selectRaw('COALESCE(SUM(reserved_qty), 0) as total_qty')
            ->selectRaw('MIN(reserved_at) as oldest_reserved_at')
            ->first();
    }

    /** Whole calendar days the stock has been held; reserved today = 0. */
    public static function ageInDays(?string $reservedAt): int
    {
        if (! $reservedAt) {
            return 0;
        }

        return (int) Carbon::parse($reservedAt)->startOfDay()->diffInDays(Carbon::now()->startOfDay());
    }

    public static function statusLabel(string $status): string
    {
        return [
            WorkOrderStatus::DRAFT => 'Draft',
            WorkOrderStatus::OPEN => 'Dikonfirmasi',
            WorkOrderStatus::SHORTAGE => 'Kurang Stok',
            WorkOrderStatus::COMPLETED => 'Selesai',
            WorkOrderStatus::CANCELLED => 'Dibatalkan',
        ][$status] ?? $status;
    }

    public static function vehicleName(object $row): string
    {
        return trim("{$row->brand_name} {$row->type_name}") ?: '-';
    }
}
