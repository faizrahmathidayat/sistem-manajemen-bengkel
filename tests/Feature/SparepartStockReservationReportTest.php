<?php

namespace Tests\Feature;

use App\Exports\SparepartStockReservationExport;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\InventoryReservation;
use App\Models\Mechanic;
use App\Models\Permission;
use App\Models\Sparepart;
use App\Models\SparepartBranch;
use App\Models\User;
use App\Models\UserBranchPermission;
use App\Models\Vehicle;
use App\Models\VehicleBrand;
use App\Models\VehicleCategory;
use App\Models\VehicleType;
use App\Models\WorkOrder;
use App\Models\WorkOrderSparepartLine;
use App\Reports\StockReservationReportQuery;
use App\Services\UserBranchService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ExtractsPdfText;
use Tests\TestCase;

class SparepartStockReservationReportTest extends TestCase
{
    use RefreshDatabase, ExtractsPdfText;

    protected Branch $branch;
    protected Mechanic $mechanic;
    protected VehicleType $beat;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-12-02 10:00:00');
        $this->branch = Branch::create(['code' => 'JKT', 'name' => 'Cabang Jakarta']);
        $this->mechanic = Mechanic::create(['name' => 'Agus']);
        $category = VehicleCategory::create(['name' => 'Motor']);
        $brand = VehicleBrand::create(['category_id' => $category->id, 'name' => 'Honda']);
        $this->beat = VehicleType::create(['brand_id' => $brand->id, 'name' => 'Beat']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    protected function viewer(array $branches = null): User
    {
        $user = User::factory()->create();
        $permission = Permission::firstOrCreate(
            ['code' => 'report.sparepart.view'],
            ['resource' => 'report', 'action' => 'sparepart.view', 'description' => 'report.sparepart.view']
        );

        foreach ($branches ?? [$this->branch] as $branch) {
            (new UserBranchService())->assign($user, $branch);
            UserBranchPermission::create(['user_id' => $user->id, 'branch_id' => $branch->id, 'permission_id' => $permission->id]);
        }

        return User::find($user->id);
    }

    protected function sparepartBranch(string $code, string $name, ?Branch $branch = null): SparepartBranch
    {
        $sparepart = Sparepart::firstOrCreate(['code' => $code], ['name' => $name]);

        return SparepartBranch::create([
            'sparepart_id' => $sparepart->id,
            'branch_id' => ($branch ?? $this->branch)->id,
            'selling_price' => 50000,
        ]);
    }

    protected function workOrder(string $number, ?string $plate, string $customerName, string $status = 'open', ?Branch $branch = null): WorkOrder
    {
        $branch = $branch ?? $this->branch;
        $customer = Customer::create(['customer_type' => 'INDIVIDUAL', 'name' => $customerName, 'stnk_name' => $customerName]);
        $vehicle = Vehicle::create([
            'customer_id' => $customer->id,
            'category_id' => $this->beat->brand->category_id,
            'brand_id' => $this->beat->brand_id,
            'type_id' => $this->beat->id,
            'plate_number' => $plate,
        ]);

        return WorkOrder::create([
            'number' => $number,
            'branch_id' => $branch->id,
            'customer_id' => $customer->id,
            'vehicle_id' => $vehicle->id,
            'mechanic_id' => $this->mechanic->id,
            'work_order_date' => '2026-11-20',
            'status' => $status,
        ]);
    }

    protected function reserve(WorkOrder $workOrder, SparepartBranch $sparepartBranch, float $qty, string $reservedAt, string $status = 'active'): WorkOrderSparepartLine
    {
        $line = WorkOrderSparepartLine::create([
            'work_order_id' => $workOrder->id,
            'sparepart_branch_id' => $sparepartBranch->id,
            'item_code_snapshot' => $sparepartBranch->sparepart->code,
            'item_name_snapshot' => $sparepartBranch->sparepart->name,
            'qty' => $qty,
            'default_unit_price' => 50000,
            'unit_price' => 50000,
            'line_total' => 50000 * $qty,
        ]);

        $this->addReservation($line, $qty, $reservedAt, $status);

        return $line;
    }

    protected function addReservation(WorkOrderSparepartLine $line, float $qty, string $reservedAt, string $status = 'active'): void
    {
        $reservation = InventoryReservation::create([
            'branch_id' => $line->workOrder->branch_id,
            'sparepart_branch_id' => $line->sparepart_branch_id,
            'reservation_type' => 'pkb',
            'reference_type' => 'work_order_sparepart_line',
            'reference_id' => $line->id,
            'qty' => $qty,
            'status' => $status,
        ]);
        DB::table('inventory_reservations')->where('id', $reservation->id)->update(['created_at' => $reservedAt]);
    }

    public function test_reservasi_mode_lists_active_pkb_reservations_with_plate_and_vehicle(): void
    {
        $workOrder = $this->workOrder('PKB-0001', 'B 1234 XYZ', 'Budi Santoso', 'shortage');
        $this->reserve($workOrder, $this->sparepartBranch('OLI-01', 'Oli Mesin'), 2, '2026-11-25 09:00:00');

        $response = $this->actingAs($this->viewer())->get('/reports/sparepart-stock?mode=reservasi');

        $response->assertOk();
        $response->assertSeeInOrder(['OLI-01', 'Oli Mesin', 'Cabang Jakarta', 'Tgl PKB', 'PKB-0001', 'Kurang Stok', 'B 1234 XYZ', 'Honda Beat', 'Budi Santoso']);
        $response->assertSee(route('work-orders.show', $workOrder), false);
        $response->assertSee('20/11/2026');
    }

    public function test_pkb_rows_are_grouped_under_their_sparepart_longest_held_first(): void
    {
        $oli = $this->sparepartBranch('OLI-01', 'Oli Mesin');
        $ban = $this->sparepartBranch('BAN-01', 'Ban Depan');
        $this->reserve($this->workOrder('PKB-A', 'B 1 A', 'Ani'), $oli, 1, '2026-11-25 09:00:00');
        $this->reserve($this->workOrder('PKB-B', 'B 2 B', 'Badu'), $ban, 1, '2026-11-20 09:00:00');
        $this->reserve($this->workOrder('PKB-C', 'B 3 C', 'Cici'), $oli, 1, '2026-11-30 09:00:00');

        $response = $this->actingAs($this->viewer())->get('/reports/sparepart-stock?mode=reservasi');

        $response->assertSeeInOrder(['BAN-01', 'PKB-B', 'OLI-01', 'PKB-A', 'PKB-C']);
        $this->assertSame(1, substr_count($response->getContent(), '<code>OLI-01</code>'));

        $flat = StockReservationReportQuery::build([$this->branch->id], null, null)->pluck('work_order_number')->all();
        $this->assertSame(['PKB-B', 'PKB-A', 'PKB-C'], $flat);
    }

    public function test_pagination_counts_spareparts_not_pkb_rows(): void
    {
        for ($i = 1; $i <= 11; $i++) {
            $sparepartBranch = $this->sparepartBranch(sprintf('PART-%02d', $i), "Part {$i}");
            $this->reserve($this->workOrder("PKB-{$i}-A", "B {$i} A", 'Ani'), $sparepartBranch, 1, sprintf('2026-11-%02d 09:00:00', $i));
            $this->reserve($this->workOrder("PKB-{$i}-B", "B {$i} B", 'Badu'), $sparepartBranch, 1, sprintf('2026-11-%02d 10:00:00', $i));
        }

        $groups = StockReservationReportQuery::paginateGroups(StockReservationReportQuery::build([$this->branch->id], null, null), 10);

        $this->assertSame(11, $groups->total());
        $this->assertCount(10, $groups->items());
        $this->assertSame('PART-01', $groups->items()[0]->sparepart_code);
        $this->assertSame(['PKB-1-A', 'PKB-1-B'], $groups->items()[0]->lines->pluck('work_order_number')->all());

        $page2 = $this->actingAs($this->viewer())->get('/reports/sparepart-stock?mode=reservasi&page=2');
        $page2->assertSee('PKB-11-A');
        $page2->assertSee('PKB-11-B');
        $page2->assertDontSee('PKB-1-A');
    }

    public function test_released_reservations_are_hidden(): void
    {
        $sparepartBranch = $this->sparepartBranch('OLI-01', 'Oli Mesin');
        $this->reserve($this->workOrder('PKB-AKTIF', 'B 1 A', 'Ani'), $sparepartBranch, 1, '2026-11-25 09:00:00');
        $this->reserve($this->workOrder('PKB-LEPAS', 'B 2 B', 'Badu', 'completed'), $sparepartBranch, 1, '2026-11-20 09:00:00', 'released');

        $response = $this->actingAs($this->viewer())->get('/reports/sparepart-stock?mode=reservasi');

        $response->assertSee('PKB-AKTIF');
        $response->assertDontSee('PKB-LEPAS');
    }

    public function test_oldest_reservation_is_listed_first_with_age_in_days(): void
    {
        $sparepartBranch = $this->sparepartBranch('OLI-01', 'Oli Mesin');
        $this->reserve($this->workOrder('PKB-BARU', 'B 1 A', 'Ani'), $sparepartBranch, 1, '2026-12-01 15:00:00');
        $this->reserve($this->workOrder('PKB-LAMA', 'B 2 B', 'Badu'), $sparepartBranch, 1, '2026-11-12 08:00:00');

        $response = $this->actingAs($this->viewer())->get('/reports/sparepart-stock?mode=reservasi');

        $response->assertSeeInOrder(['PKB-LAMA', 'PKB-BARU']);
        $this->assertSame(20, StockReservationReportQuery::ageInDays('2026-11-12 08:00:00'));
        $this->assertSame(0, StockReservationReportQuery::ageInDays('2026-12-02 07:00:00'));
    }

    public function test_two_active_reservations_on_one_line_are_summed_into_one_row(): void
    {
        $line = $this->reserve($this->workOrder('PKB-0001', 'B 1 A', 'Ani'), $this->sparepartBranch('OLI-01', 'Oli Mesin'), 2, '2026-11-25 09:00:00');
        $this->addReservation($line, 3, '2026-11-26 09:00:00');

        $rows = StockReservationReportQuery::build([$this->branch->id], null, null)->get();

        $this->assertCount(1, $rows);
        $this->assertEquals(5, (float) $rows->first()->reserved_qty);
        $this->assertSame('2026-11-25 09:00:00', (string) $rows->first()->reserved_at);
    }

    public function test_reservations_are_scoped_to_permitted_branches(): void
    {
        $otherBranch = Branch::create(['code' => 'BDG', 'name' => 'Cabang Bandung']);
        $this->reserve($this->workOrder('PKB-JKT', 'B 1 A', 'Ani'), $this->sparepartBranch('OLI-01', 'Oli Mesin'), 1, '2026-11-25 09:00:00');
        $this->reserve(
            $this->workOrder('PKB-BDG', 'D 1 A', 'Dodi', 'open', $otherBranch),
            $this->sparepartBranch('OLI-01', 'Oli Mesin', $otherBranch),
            1,
            '2026-11-25 09:00:00'
        );

        $response = $this->actingAs($this->viewer())->get("/reports/sparepart-stock?mode=reservasi&branch_ids[]={$otherBranch->id}");

        $response->assertSee('PKB-JKT');
        $response->assertDontSee('PKB-BDG');
    }

    public function test_filters_by_sparepart_search_and_pkb_search(): void
    {
        $this->reserve($this->workOrder('PKB-0001', 'B 1234 XYZ', 'Ani'), $this->sparepartBranch('OLI-01', 'Oli Mesin'), 1, '2026-11-25 09:00:00');
        $this->reserve($this->workOrder('PKB-0002', 'B 9999 ABC', 'Badu'), $this->sparepartBranch('BAN-01', 'Ban Depan'), 1, '2026-11-25 09:00:00');
        $viewer = $this->viewer();

        $bySparepart = $this->actingAs($viewer)->get('/reports/sparepart-stock?mode=reservasi&search=ban');
        $bySparepart->assertSee('PKB-0002');
        $bySparepart->assertDontSee('PKB-0001');

        $byPlate = $this->actingAs($viewer)->get('/reports/sparepart-stock?mode=reservasi&pkb_search=1234');
        $byPlate->assertSee('PKB-0001');
        $byPlate->assertDontSee('PKB-0002');

        $byNumber = $this->actingAs($viewer)->get('/reports/sparepart-stock?mode=reservasi&pkb_search=PKB-0002');
        $byNumber->assertSee('PKB-0002');
        $byNumber->assertDontSee('PKB-0001');

        $wildcard = $this->actingAs($viewer)->get('/reports/sparepart-stock?mode=reservasi&pkb_search=%25');
        $wildcard->assertOk();
        $wildcard->assertDontSee('PKB-0001');
    }

    public function test_vehicle_without_plate_shows_dash(): void
    {
        $this->reserve($this->workOrder('PKB-0001', null, 'Ani'), $this->sparepartBranch('OLI-01', 'Oli Mesin'), 1, '2026-11-25 09:00:00');

        $rows = StockReservationReportQuery::build([$this->branch->id], null, 'xyz')->get();
        $this->assertCount(0, $rows);

        $response = $this->actingAs($this->viewer())->get('/reports/sparepart-stock?mode=reservasi');
        $response->assertOk();
        $response->assertSee('PKB-0001');
    }

    public function test_summary_counts_pkb_qty_and_oldest_age(): void
    {
        $workOrder = $this->workOrder('PKB-0001', 'B 1 A', 'Ani');
        $oli = $this->sparepartBranch('OLI-01', 'Oli Mesin');
        $this->reserve($workOrder, $oli, 2, '2026-11-22 09:00:00');
        $this->reserve($workOrder, $this->sparepartBranch('BAN-01', 'Ban Depan'), 1, '2026-11-22 09:00:00');
        $this->reserve($this->workOrder('PKB-0002', 'B 2 B', 'Badu'), $oli, 4, '2026-11-30 09:00:00');

        $summary = StockReservationReportQuery::summary(StockReservationReportQuery::build([$this->branch->id], null, null));

        $this->assertSame(2, (int) $summary->total_pkb);
        $this->assertEquals(7, (float) $summary->total_qty);
        $this->assertSame(10, StockReservationReportQuery::ageInDays($summary->oldest_reserved_at));

        $response = $this->actingAs($this->viewer())->get('/reports/sparepart-stock?mode=reservasi');
        $response->assertSeeInOrder(['2', 'PKB Menahan Stok', '7', 'Total Qty Direservasi', '10', 'Reservasi Tertua (hari)']);
    }

    public function test_reservasi_mode_shows_pkb_search_and_hides_stock_status_filter(): void
    {
        $viewer = $this->viewer();

        $reservasi = $this->actingAs($viewer)->get('/reports/sparepart-stock?mode=reservasi');
        $reservasi->assertSee('Reservasi PKB');
        $reservasi->assertSee('name="pkb_search"', false);
        $reservasi->assertSee('data-mode-group="stock" hidden', false);

        $rekap = $this->actingAs($viewer)->get('/reports/sparepart-stock');
        $rekap->assertSee('data-mode-group="reservasi" hidden', false);
    }

    public function test_excel_export_in_reservasi_mode(): void
    {
        $this->reserve($this->workOrder('PKB-0001', 'B 1234 XYZ', 'Budi'), $this->sparepartBranch('OLI-01', 'Oli Mesin'), 2, '2026-11-25 09:00:00');

        $response = $this->actingAs($this->viewer())->get('/reports/sparepart-stock/export-excel?mode=reservasi');
        $response->assertOk();
        $response->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');

        $export = new SparepartStockReservationExport(StockReservationReportQuery::build([$this->branch->id], null, null), 'ringkasan');
        $this->assertSame(
            ['Kode', 'Nama Sparepart', 'Cabang', 'Tgl PKB', 'Umur (hari)', 'No PKB', 'Status PKB', 'Nopol', 'Kendaraan', 'Customer', 'Qty Reservasi'],
            $export->headings()
        );
        $row = StockReservationReportQuery::build([$this->branch->id], null, null)->first();
        $this->assertSame(
            ['OLI-01', 'Oli Mesin', 'Cabang Jakarta', '20/11/2026', 7, 'PKB-0001', 'Dikonfirmasi', 'B 1234 XYZ', 'Honda Beat', 'Budi', 2.0],
            $export->map($row)
        );
    }

    public function test_pdf_preview_in_reservasi_mode(): void
    {
        $sparepartBranch = $this->sparepartBranch('OLI-01', 'Oli Mesin');
        $this->reserve($this->workOrder('PKB-0001', 'B 1234 XYZ', 'Budi'), $sparepartBranch, 2, '2026-11-25 09:00:00');
        $this->reserve($this->workOrder('PKB-LEPAS', 'B 2 B', 'Badu', 'completed'), $sparepartBranch, 1, '2026-11-20 09:00:00', 'released');

        $response = $this->actingAs($this->viewer())->get('/reports/sparepart-stock/pdf-preview?mode=reservasi&pkb_search=B%201234');

        $response->assertOk();
        $this->assertStringContainsString('inline', $response->headers->get('content-disposition'));
        $content = $this->extractPdfText($response->getContent());
        $this->assertStringContainsString('PKB-0001', $content);
        $this->assertStringContainsString('B 1234 XYZ', $content);
        $this->assertStringNotContainsString('PKB-LEPAS', $content);
        $this->assertLessThan(strpos($content, 'PKB-0001'), strpos($content, 'OLI-01'));
    }

    public function test_filter_summary_text_mentions_reservasi_mode(): void
    {
        $controller = new \App\Http\Controllers\SparepartStockReportController();
        $method = new \ReflectionMethod($controller, 'filterSummaryText');
        $method->setAccessible(true);

        $text = $method->invoke($controller, ['branchIds' => [], 'search' => 'oli', 'pkbSearch' => 'B 12', 'stockStatus' => 'semua', 'mode' => 'reservasi']);

        $this->assertSame('Cabang: Semua Cabang · Cari: oli · Nopol/No PKB: B 12 · Tampilan: Reservasi PKB', $text);
    }
}
