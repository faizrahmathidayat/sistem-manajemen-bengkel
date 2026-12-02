<?php

namespace App\Reports;

use App\Models\Category;
use App\Support\InvoiceDetailItemType;
use App\Support\InvoiceStatus;
use App\Support\WorkOrderStatus;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * "Performance Bengkel" view of the workshop performance report: per mechanic, how many PKB /
 * invoices (or how much Rupiah) per service category ("Type Of Job"), and how many parts (or how
 * much Rupiah) per sparepart category ("Kelompok Sparepart"), plus a Direct Sales row for parts.
 */
class WorkshopPerformanceByCategory
{
    public const SOURCE_PKB = 'pkb';
    public const SOURCE_INVOICE = 'invoice';
    public const MEASURE_UNIT = 'unit';
    public const MEASURE_AMOUNT = 'amount';

    /** Column key for lines whose item has no category. */
    public const UNCATEGORIZED = 'none';

    public const MONTHS = [
        1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April', 5 => 'Mei', 6 => 'Juni',
        7 => 'Juli', 8 => 'Agustus', 9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
    ];

    protected const COUNTED_WORK_ORDER_STATUSES = [WorkOrderStatus::OPEN, WorkOrderStatus::SHORTAGE, WorkOrderStatus::COMPLETED];
    protected const COUNTED_INVOICE_STATUSES = [InvoiceStatus::POSTED, InvoiceStatus::PARTIALLY_PAID, InvoiceStatus::PAID];

    protected array $branchIds;
    protected string $source;
    protected string $measure;
    protected string $dateFrom;
    protected string $dateTo;

    public function __construct(array $branchIds, int $year, int $monthFrom, int $monthTo, string $source, string $measure)
    {
        $this->branchIds = $branchIds;
        $this->source = $source === self::SOURCE_INVOICE ? self::SOURCE_INVOICE : self::SOURCE_PKB;
        $this->measure = $measure === self::MEASURE_AMOUNT ? self::MEASURE_AMOUNT : self::MEASURE_UNIT;
        $this->dateFrom = Carbon::create($year, min($monthFrom, $monthTo), 1)->toDateString();
        $this->dateTo = Carbon::create($year, max($monthFrom, $monthTo), 1)->endOfMonth()->toDateString();
    }

    /**
     * @return array{
     *   serviceColumns: array<int, array{key: int|string, name: string}>,
     *   sparepartColumns: array<int, array{key: int|string, name: string}>,
     *   jobRows: array<int, array{label: string, entry: float, cells: array}>,
     *   jobTotal: array{label: string, entry: float, cells: array},
     *   partRows: array<int, array{label: string, entry: float, cells: array}>,
     *   partTotal: array{label: string, entry: float, cells: array}
     * }
     */
    public function build(): array
    {
        $isUnit = $this->measure === self::MEASURE_UNIT;

        $documents = $this->documentsPerMechanic();
        $services = $this->serviceLinesPerMechanic();
        // UNIT ENTRY counts only PKB / invoices with at least one service line; one that sells
        // spareparts only is left out of "Type Of Job" (its parts still count under "Kelompok Sparepart").
        $entries = $this->documentsPerMechanic(true);
        $spareparts = $this->sparepartLinesPerMechanic($this->mechanicDocuments());
        $directSales = $this->sparepartLinesPerMechanic($this->directSaleDocuments(), true);

        $mechanics = DB::table('mechanics')
            ->whereIn('id', $documents->keys()->all())
            ->orderBy('name')
            ->get(['id', 'name', 'nip']);

        $serviceColumns = $this->columns(Category::TYPE_SERVICE, $services->flatten(1));
        $sparepartColumns = $this->columns(Category::TYPE_SPAREPART, $spareparts->flatten(1)->merge($directSales->flatten(1)));

        $jobRows = [];
        $partRows = [];
        foreach ($mechanics as $mechanic) {
            // Same "NIP - Nama" label as Mechanic::display_label.
            $label = $mechanic->nip ? "{$mechanic->nip} - {$mechanic->name}" : $mechanic->name;

            $serviceCells = $this->cells($services->get($mechanic->id, collect()), $isUnit ? 'documents' : 'amount');
            $jobRow = [
                'label' => $label,
                'entry' => $isUnit ? (float) $entries->get($mechanic->id, 0) : array_sum($serviceCells),
                'cells' => $serviceCells,
            ];
            // A mechanic with nothing to show in a table (e.g. sparepart-only PKB in "Type Of Job") is left out of it.
            if (! $this->isEmptyRow($jobRow)) {
                $jobRows[] = $jobRow;
            }

            $partCells = $this->cells($spareparts->get($mechanic->id, collect()), $isUnit ? 'qty' : 'amount');
            $partRow = ['label' => $label, 'entry' => array_sum($partCells), 'cells' => $partCells];
            if (! $this->isEmptyRow($partRow)) {
                $partRows[] = $partRow;
            }
        }

        $directCells = $this->cells($directSales->flatten(1), $isUnit ? 'qty' : 'amount');
        $partRows[] = ['label' => 'Direct Sales', 'entry' => array_sum($directCells), 'cells' => $directCells];

        return [
            'serviceColumns' => $serviceColumns,
            'sparepartColumns' => $sparepartColumns,
            'jobRows' => $jobRows,
            'jobTotal' => $this->totalRow($jobRows),
            'partRows' => $partRows,
            'partTotal' => $this->totalRow($partRows),
        ];
    }

    public static function periodLabel(int $year, int $monthFrom, int $monthTo): string
    {
        $from = min($monthFrom, $monthTo);
        $to = max($monthFrom, $monthTo);

        return $from === $to
            ? self::MONTHS[$from] . " {$year}"
            : self::MONTHS[$from] . ' - ' . self::MONTHS[$to] . " {$year}";
    }

    /** Rupiah without decimals for Amount; counts / qty keep up to 3 decimals (0,5 L) without trailing zeros. */
    public static function formatValue(float $value, string $measure): string
    {
        if ($measure === self::MEASURE_AMOUNT) {
            return number_format($value, 0, ',', '.');
        }

        $formatted = number_format($value, 3, ',', '.');

        return rtrim(rtrim($formatted, '0'), ',');
    }

    /**
     * PKB / invoices per mechanic; with $withServicesOnly, only those holding at least one service line.
     * All documents decide which mechanics get a row; the service-only count is UNIT ENTRY.
     */
    protected function documentsPerMechanic(bool $withServicesOnly = false): Collection
    {
        $query = $this->mechanicDocuments();

        if ($withServicesOnly && $this->source === self::SOURCE_PKB) {
            $query->whereExists(function ($lines) {
                $lines->selectRaw('1')->from('work_order_service_lines')
                    ->whereColumn('work_order_service_lines.work_order_id', 'work_orders.id');
            });
        } elseif ($withServicesOnly) {
            $query->whereExists(function ($lines) {
                $lines->selectRaw('1')->from('invoice_details')
                    ->whereColumn('invoice_details.invoice_id', 'invoices.id')
                    ->where('invoice_details.item_type', InvoiceDetailItemType::SERVICE);
            });
        }

        return $query
            ->select('work_orders.mechanic_id')
            ->selectRaw('COUNT(*) as total')
            ->groupBy('work_orders.mechanic_id')
            ->pluck('total', 'mechanic_id');
    }

    /** PKB or invoices that belong to a mechanic (through their PKB), in period and counted status. */
    protected function mechanicDocuments(): Builder
    {
        if ($this->source === self::SOURCE_PKB) {
            return DB::table('work_orders')
                ->whereIn('work_orders.branch_id', $this->branchIds)
                ->whereIn('work_orders.status', self::COUNTED_WORK_ORDER_STATUSES)
                ->whereBetween('work_orders.work_order_date', [$this->dateFrom, $this->dateTo]);
        }

        return DB::table('invoices')
            ->join('work_orders', 'work_orders.id', '=', 'invoices.work_order_id')
            ->whereIn('invoices.branch_id', $this->branchIds)
            ->whereIn('invoices.status', self::COUNTED_INVOICE_STATUSES)
            ->whereBetween('invoices.invoice_date', [$this->dateFrom, $this->dateTo]);
    }

    /** Direct Sales invoices (no PKB, so no mechanic), always taken from invoices. */
    protected function directSaleDocuments(): Builder
    {
        return DB::table('invoices')
            ->whereNull('invoices.work_order_id')
            ->whereIn('invoices.branch_id', $this->branchIds)
            ->whereIn('invoices.status', self::COUNTED_INVOICE_STATUSES)
            ->whereBetween('invoices.invoice_date', [$this->dateFrom, $this->dateTo]);
    }

    /** @return Collection<int, Collection> mechanic id => rows {category_id, documents, amount} */
    protected function serviceLinesPerMechanic(): Collection
    {
        $query = $this->mechanicDocuments();

        if ($this->source === self::SOURCE_PKB) {
            $query->join('work_order_service_lines as lines', 'lines.work_order_id', '=', 'work_orders.id')
                ->leftJoin('service_catalogs', 'service_catalogs.id', '=', 'lines.service_catalog_id')
                ->selectRaw('COUNT(DISTINCT work_orders.id) as documents');
        } else {
            $query->join('invoice_details as lines', 'lines.invoice_id', '=', 'invoices.id')
                ->where('lines.item_type', InvoiceDetailItemType::SERVICE)
                ->leftJoin('service_catalogs', 'service_catalogs.code', '=', 'lines.item_code_snapshot')
                ->selectRaw('COUNT(DISTINCT invoices.id) as documents');
        }

        return $query
            ->addSelect(['work_orders.mechanic_id', 'service_catalogs.category_id'])
            ->selectRaw('COALESCE(SUM(lines.line_total), 0) as amount')
            ->groupBy('work_orders.mechanic_id', 'service_catalogs.category_id')
            ->get()
            ->groupBy('mechanic_id');
    }

    /** @return Collection<int|string, Collection> mechanic id (or '' for Direct Sales) => rows {category_id, qty, amount} */
    protected function sparepartLinesPerMechanic(Builder $documents, bool $isDirectSale = false): Collection
    {
        if (! $isDirectSale && $this->source === self::SOURCE_PKB) {
            $documents->join('work_order_sparepart_lines as lines', 'lines.work_order_id', '=', 'work_orders.id');
        } else {
            $documents->join('invoice_details as lines', 'lines.invoice_id', '=', 'invoices.id')
                ->where('lines.item_type', InvoiceDetailItemType::SPAREPART);
        }

        return $documents
            ->leftJoin('sparepart_branches', 'sparepart_branches.id', '=', 'lines.sparepart_branch_id')
            ->leftJoin('spareparts', 'spareparts.id', '=', 'sparepart_branches.sparepart_id')
            ->addSelect([$isDirectSale ? DB::raw("'' as mechanic_id") : 'work_orders.mechanic_id', 'spareparts.category_id'])
            ->selectRaw('COALESCE(SUM(lines.qty), 0) as qty')
            ->selectRaw('COALESCE(SUM(lines.line_total), 0) as amount')
            ->when(! $isDirectSale, fn ($query) => $query->groupBy('work_orders.mechanic_id'))
            ->groupBy('spareparts.category_id')
            ->get()
            ->groupBy('mechanic_id');
    }

    /**
     * Active categories of the type (seeder order) plus any inactive one that has data, then the
     * "TANPA KATEGORI" column when uncategorized lines exist.
     */
    protected function columns(string $type, Collection $lines): array
    {
        $usedIds = $lines->pluck('category_id')->filter()->unique()->values()->all();

        $columns = Category::ofType($type)
            ->where(function ($query) use ($usedIds) {
                $query->where('is_active', true)->orWhereIn('id', $usedIds);
            })
            ->orderBy('id')
            ->get()
            ->map(fn (Category $category) => ['key' => $category->id, 'name' => $category->name])
            ->all();

        if ($lines->contains(fn ($line) => $line->category_id === null)) {
            $columns[] = ['key' => self::UNCATEGORIZED, 'name' => 'TANPA KATEGORI'];
        }

        return $columns;
    }

    protected function cells(Collection $lines, string $field): array
    {
        $cells = [];
        foreach ($lines as $line) {
            $key = $line->category_id ?? self::UNCATEGORIZED;
            $cells[$key] = ($cells[$key] ?? 0) + (float) $line->{$field};
        }

        return $cells;
    }

    protected function isEmptyRow(array $row): bool
    {
        return (float) $row['entry'] === 0.0
            && collect($row['cells'])->every(fn ($value) => (float) $value === 0.0);
    }

    protected function totalRow(array $rows): array
    {
        $cells = [];
        foreach ($rows as $row) {
            foreach ($row['cells'] as $key => $value) {
                $cells[$key] = ($cells[$key] ?? 0) + $value;
            }
        }

        return ['label' => 'TOTAL', 'entry' => array_sum(array_column($rows, 'entry')), 'cells' => $cells];
    }
}
