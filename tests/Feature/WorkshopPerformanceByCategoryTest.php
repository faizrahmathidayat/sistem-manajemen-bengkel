<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Category;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\InvoiceDetail;
use App\Models\Mechanic;
use App\Models\Permission;
use App\Models\ServiceCatalog;
use App\Models\Sparepart;
use App\Models\SparepartBranch;
use App\Models\User;
use App\Models\UserBranchPermission;
use App\Models\Vehicle;
use App\Models\VehicleBrand;
use App\Models\VehicleCategory;
use App\Models\VehicleType;
use App\Models\WorkOrder;
use App\Models\WorkOrderServiceLine;
use App\Models\WorkOrderSparepartLine;
use App\Reports\WorkshopPerformanceByCategory;
use App\Services\UserBranchService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\Concerns\ExtractsPdfText;
use Tests\TestCase;

class WorkshopPerformanceByCategoryTest extends TestCase
{
    use RefreshDatabase, ExtractsPdfText;

    protected Branch $branch;
    protected Customer $customer;
    protected Vehicle $vehicle;
    /** @var array<string, Category> */
    protected array $jobs = [];
    /** @var array<string, Category> */
    protected array $parts = [];
    protected int $sequence = 0;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-12-02 10:00:00');
        $this->branch = Branch::create(['code' => 'JKT', 'name' => 'Cabang Jakarta']);
        $this->customer = Customer::create(['customer_type' => 'INDIVIDUAL', 'name' => 'Budi', 'stnk_name' => 'Budi']);
        $category = VehicleCategory::create(['name' => 'Motor']);
        $brand = VehicleBrand::create(['category_id' => $category->id, 'name' => 'Honda']);
        $type = VehicleType::create(['brand_id' => $brand->id, 'name' => 'Beat']);
        $this->vehicle = Vehicle::create([
            'customer_id' => $this->customer->id, 'category_id' => $category->id,
            'brand_id' => $brand->id, 'type_id' => $type->id, 'plate_number' => 'B 1 A',
        ]);

        foreach (['PAKET LENGKAP', 'PAKET RINGAN', 'LIGHT REPAIR', 'HEAVY REPAIR', 'GANTI OLI PLUS'] as $name) {
            $this->jobs[$name] = Category::create(['type' => Category::TYPE_SERVICE, 'name' => $name]);
        }
        foreach (['AKI', 'BAN', 'BUSI', 'OLI', 'PART'] as $name) {
            $this->parts[$name] = Category::create(['type' => Category::TYPE_SPAREPART, 'name' => $name]);
        }
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    protected function viewer(): User
    {
        $user = User::factory()->create();
        $permission = Permission::firstOrCreate(
            ['code' => 'report.workshop_performance.view'],
            ['resource' => 'report', 'action' => 'workshop_performance.view', 'description' => 'report.workshop_performance.view']
        );
        (new UserBranchService())->assign($user, $this->branch);
        UserBranchPermission::create(['user_id' => $user->id, 'branch_id' => $this->branch->id, 'permission_id' => $permission->id]);

        return User::find($user->id);
    }

    protected function report(string $source = 'pkb', string $measure = 'unit', int $monthFrom = 12, int $monthTo = 12, int $year = 2026, ?array $branchIds = null): array
    {
        return (new WorkshopPerformanceByCategory($branchIds ?? [$this->branch->id], $year, $monthFrom, $monthTo, $source, $measure))->build();
    }

    protected function workOrder(Mechanic $mechanic, string $date = '2026-12-01', string $status = 'completed', ?Branch $branch = null): WorkOrder
    {
        return WorkOrder::create([
            'number' => 'PKB-' . (++$this->sequence),
            'branch_id' => ($branch ?? $this->branch)->id,
            'customer_id' => $this->customer->id,
            'vehicle_id' => $this->vehicle->id,
            'mechanic_id' => $mechanic->id,
            'work_order_date' => $date,
            'status' => $status,
        ]);
    }

    protected function catalog(?string $job): ServiceCatalog
    {
        return ServiceCatalog::create([
            'code' => 'SVC-' . (++$this->sequence),
            'name' => 'Jasa ' . $this->sequence,
            'category_id' => $job ? $this->jobs[$job]->id : null,
            'default_price' => 50000,
        ]);
    }

    protected function sparepartBranch(?string $part, ?Branch $branch = null): SparepartBranch
    {
        $sparepart = Sparepart::create([
            'code' => 'SP-' . (++$this->sequence),
            'name' => 'Part ' . $this->sequence,
            'category_id' => $part ? $this->parts[$part]->id : null,
        ]);

        return SparepartBranch::create(['sparepart_id' => $sparepart->id, 'branch_id' => ($branch ?? $this->branch)->id, 'selling_price' => 10000]);
    }

    protected function service(WorkOrder $workOrder, ?string $job, float $amount = 50000): void
    {
        WorkOrderServiceLine::create([
            'work_order_id' => $workOrder->id, 'service_catalog_id' => $this->catalog($job)->id,
            'description' => 'Jasa', 'qty' => 1, 'unit_price' => $amount, 'line_total' => $amount,
        ]);
    }

    protected function part(WorkOrder $workOrder, ?string $part, float $qty, float $amount = 10000): void
    {
        $sparepartBranch = $this->sparepartBranch($part, $workOrder->branch);
        WorkOrderSparepartLine::create([
            'work_order_id' => $workOrder->id, 'sparepart_branch_id' => $sparepartBranch->id,
            'item_code_snapshot' => $sparepartBranch->sparepart->code, 'item_name_snapshot' => $sparepartBranch->sparepart->name,
            'qty' => $qty, 'default_unit_price' => $amount, 'unit_price' => $amount, 'line_total' => $qty * $amount,
        ]);
    }

    /**
     * @param array<int, array{0: string, 1: ?string, 2: float, 3: float}> $lines [service|sparepart, category, qty, amount]
     */
    protected function invoice(?WorkOrder $workOrder, string $date, string $status, array $lines): Invoice
    {
        $invoice = Invoice::create([
            'number' => 'INV-' . (++$this->sequence),
            'work_order_id' => $workOrder ? $workOrder->id : null,
            'branch_id' => $this->branch->id,
            'customer_id' => $this->customer->id,
            'invoice_date' => $date,
            'status' => $status,
        ]);

        foreach ($lines as [$itemType, $category, $qty, $amount]) {
            if ($itemType === 'service') {
                $code = $this->catalog($category)->code;
                $sparepartBranchId = null;
            } else {
                $sparepartBranch = $this->sparepartBranch($category);
                $code = $sparepartBranch->sparepart->code;
                $sparepartBranchId = $sparepartBranch->id;
            }

            InvoiceDetail::create([
                'invoice_id' => $invoice->id, 'item_type' => $itemType, 'sparepart_branch_id' => $sparepartBranchId,
                'item_code_snapshot' => $code, 'description' => 'Item', 'qty' => $qty, 'unit_price' => $amount,
                'line_total' => $qty * $amount,
            ]);
        }

        return $invoice;
    }

    protected function rowFor(array $rows, string $label): array
    {
        foreach ($rows as $row) {
            if ($row['label'] === $label) {
                return $row;
            }
        }

        $this->fail("Row {$label} not found");
    }

    protected function cell(array $row, string $category, string $type = 'job'): float
    {
        $id = ($type === 'job' ? $this->jobs : $this->parts)[$category]->id;

        return (float) ($row['cells'][$id] ?? 0);
    }

    public function test_unit_pkb_counts_pkb_per_job_category_and_part_qty_per_group(): void
    {
        $rafi = Mechanic::create(['name' => 'RAFI']);
        $riski = Mechanic::create(['name' => 'RISKI']);

        $first = $this->workOrder($rafi);
        $this->service($first, 'PAKET LENGKAP');
        $this->part($first, 'OLI', 2);

        $second = $this->workOrder($rafi);
        $this->service($second, 'PAKET RINGAN');
        $this->service($second, 'LIGHT REPAIR');

        $third = $this->workOrder($rafi);
        $this->part($third, 'BAN', 1);
        $this->part($third, 'OLI', 1);

        $fourth = $this->workOrder($riski);
        $this->service($fourth, 'PAKET LENGKAP');
        $this->service($fourth, 'PAKET LENGKAP');

        $report = $this->report();

        $this->assertSame(['PAKET LENGKAP', 'PAKET RINGAN', 'LIGHT REPAIR', 'HEAVY REPAIR', 'GANTI OLI PLUS'], array_column($report['serviceColumns'], 'name'));
        $this->assertSame(['AKI', 'BAN', 'BUSI', 'OLI', 'PART'], array_column($report['sparepartColumns'], 'name'));
        $this->assertSame(['RAFI', 'RISKI'], array_column($report['jobRows'], 'label'));

        $rafiJobs = $this->rowFor($report['jobRows'], 'RAFI');
        $this->assertEquals(2, $rafiJobs['entry'], 'the PKB with spareparts only is not a unit entry');
        $this->assertEquals(1, $this->cell($rafiJobs, 'PAKET LENGKAP'));
        $this->assertEquals(1, $this->cell($rafiJobs, 'PAKET RINGAN'));
        $this->assertEquals(1, $this->cell($rafiJobs, 'LIGHT REPAIR'));

        $riskiJobs = $this->rowFor($report['jobRows'], 'RISKI');
        $this->assertEquals(1, $riskiJobs['entry']);
        $this->assertEquals(1, $this->cell($riskiJobs, 'PAKET LENGKAP'), 'two lines of one category in one PKB count once');

        $this->assertEquals(3, $report['jobTotal']['entry']);
        $this->assertEquals(2, $this->cell($report['jobTotal'], 'PAKET LENGKAP'));

        $rafiParts = $this->rowFor($report['partRows'], 'RAFI');
        $this->assertEquals(4, $rafiParts['entry']);
        $this->assertEquals(3, $this->cell($rafiParts, 'OLI', 'part'));
        $this->assertEquals(1, $this->cell($rafiParts, 'BAN', 'part'));
        $this->assertSame(['RAFI', 'Direct Sales'], array_column($report['partRows'], 'label'), 'RISKI sold no parts');
        $this->assertEquals(4, $report['partTotal']['entry']);
    }

    public function test_draft_cancelled_and_out_of_period_pkb_are_not_counted(): void
    {
        $rafi = Mechanic::create(['name' => 'RAFI']);
        $this->service($this->workOrder($rafi, '2026-12-01', 'draft'), 'PAKET LENGKAP');
        $this->service($this->workOrder($rafi, '2026-12-01', 'cancelled'), 'PAKET LENGKAP');
        $this->service($this->workOrder($rafi, '2026-11-30'), 'PAKET RINGAN');
        $this->service($this->workOrder($rafi, '2025-12-10'), 'PAKET RINGAN');
        $this->service($this->workOrder($rafi, '2026-12-15', 'shortage'), 'LIGHT REPAIR');

        $december = $this->report();
        $this->assertEquals(1, $december['jobTotal']['entry']);
        $this->assertEquals(1, $this->cell($december['jobTotal'], 'LIGHT REPAIR'));

        $novemberToDecemberReversed = $this->report('pkb', 'unit', 12, 11);
        $this->assertEquals(2, $novemberToDecemberReversed['jobTotal']['entry']);
        $this->assertEquals(1, $this->cell($novemberToDecemberReversed['jobTotal'], 'PAKET RINGAN'));

        $this->assertSame('November - Desember 2026', WorkshopPerformanceByCategory::periodLabel(2026, 12, 11));
        $this->assertSame('Desember 2026', WorkshopPerformanceByCategory::periodLabel(2026, 12, 12));
    }

    public function test_amount_mode_sums_rupiah(): void
    {
        $rafi = Mechanic::create(['name' => 'RAFI']);
        $workOrder = $this->workOrder($rafi);
        $this->service($workOrder, 'PAKET LENGKAP', 150000);
        $this->service($workOrder, 'LIGHT REPAIR', 75000);
        $this->part($workOrder, 'OLI', 2, 45000);

        $report = $this->report('pkb', 'amount');

        $jobs = $this->rowFor($report['jobRows'], 'RAFI');
        $this->assertEquals(225000, $jobs['entry']);
        $this->assertEquals(150000, $this->cell($jobs, 'PAKET LENGKAP'));
        $this->assertEquals(75000, $this->cell($jobs, 'LIGHT REPAIR'));

        $parts = $this->rowFor($report['partRows'], 'RAFI');
        $this->assertEquals(90000, $parts['entry']);
        $this->assertEquals(90000, $this->cell($parts, 'OLI', 'part'));
    }

    public function test_invoice_source_uses_posted_invoices_and_direct_sales_row(): void
    {
        $rafi = Mechanic::create(['name' => 'RAFI']);
        $this->invoice($this->workOrder($rafi, '2026-11-28'), '2026-12-01', 'posted', [
            ['service', 'HEAVY REPAIR', 1, 200000],
            ['sparepart', 'AKI', 1, 300000],
        ]);
        $this->invoice($this->workOrder($rafi), '2026-12-02', 'paid', [['service', 'HEAVY REPAIR', 1, 100000]]);
        $this->invoice($this->workOrder($rafi), '2026-12-02', 'draft', [['service', 'PAKET LENGKAP', 1, 100000]]);
        $this->invoice($this->workOrder($rafi), '2026-12-02', 'cancelled', [['service', 'PAKET LENGKAP', 1, 100000]]);
        $this->invoice(null, '2026-12-01', 'posted', [
            ['sparepart', 'BUSI', 3, 20000],
            ['service', 'PAKET RINGAN', 1, 40000],
        ]);

        $report = $this->report('invoice');

        $jobs = $this->rowFor($report['jobRows'], 'RAFI');
        $this->assertEquals(2, $jobs['entry']);
        $this->assertEquals(2, $this->cell($jobs, 'HEAVY REPAIR'));
        $this->assertEquals(0, $this->cell($report['jobTotal'], 'PAKET RINGAN'), 'Direct Sales services are not in Type Of Job');
        $this->assertSame(['RAFI'], array_column($report['jobRows'], 'label'));

        $this->assertEquals(1, $this->cell($this->rowFor($report['partRows'], 'RAFI'), 'AKI', 'part'));
        $direct = $this->rowFor($report['partRows'], 'Direct Sales');
        $this->assertEquals(3, $direct['entry']);
        $this->assertEquals(3, $this->cell($direct, 'BUSI', 'part'));
        $this->assertEquals(4, $report['partTotal']['entry']);

        $pkbReport = $this->report('pkb');
        $this->assertEquals(3, $this->rowFor($pkbReport['partRows'], 'Direct Sales')['entry'], 'Direct Sales comes from invoices for Nilai = PKB too');
    }

    public function test_uncategorized_column_only_when_needed(): void
    {
        $rafi = Mechanic::create(['name' => 'RAFI']);
        $workOrder = $this->workOrder($rafi);
        $this->service($workOrder, 'PAKET LENGKAP');
        $this->part($workOrder, 'OLI', 1);

        $report = $this->report();
        $this->assertNotContains('TANPA KATEGORI', array_column($report['serviceColumns'], 'name'));
        $this->assertNotContains('TANPA KATEGORI', array_column($report['sparepartColumns'], 'name'));

        $this->part($workOrder, null, 2);
        $report = $this->report();
        $this->assertNotContains('TANPA KATEGORI', array_column($report['serviceColumns'], 'name'));
        $this->assertSame('TANPA KATEGORI', last($report['sparepartColumns'])['name']);
        $this->assertEquals(2, $this->rowFor($report['partRows'], 'RAFI')['cells'][WorkshopPerformanceByCategory::UNCATEGORIZED]);
        $this->assertEquals(3, $report['partTotal']['entry']);
    }

    public function test_documents_without_any_service_are_left_out_of_type_of_job(): void
    {
        $bambang = Mechanic::create(['name' => 'bambang']);
        $this->part($this->workOrder($bambang), 'PART', 2);
        $this->invoice($this->workOrder($bambang), '2026-12-01', 'posted', [['sparepart', 'PART', 1, 10000]]);

        foreach (['pkb' => 2, 'invoice' => 1] as $source => $parts) {
            $report = $this->report($source);

            $this->assertSame([], $report['jobRows'], "{$source}: a mechanic with only zeros is not listed");
            $this->assertEquals(0, $report['jobTotal']['entry'], $source);
            $this->assertNotContains('TANPA KATEGORI', array_column($report['serviceColumns'], 'name'), $source);
            $this->assertEquals($parts, $this->cell($this->rowFor($report['partRows'], 'bambang'), 'PART', 'part'), "{$source}: parts still count");
        }
    }

    public function test_mechanic_label_shows_nip_and_zero_rows_are_hidden_per_table(): void
    {
        $rohman = Mechanic::create(['name' => 'ROHMAN', 'nip' => '23823829832']);
        $this->service($this->workOrder($rohman), 'HEAVY REPAIR');
        $agus = Mechanic::create(['name' => 'AGUS']);
        $this->part($this->workOrder($agus), 'OLI', 1);

        $report = $this->report();

        $this->assertSame(['23823829832 - ROHMAN'], array_column($report['jobRows'], 'label'));
        $this->assertSame(['AGUS', 'Direct Sales'], array_column($report['partRows'], 'label'), 'ROHMAN sold no parts; Direct Sales always stays');

        $response = $this->actingAs($this->viewer())->get('/reports/workshop-performance?view_type=performance');
        $response->assertSee('23823829832 - ROHMAN');
    }

    public function test_only_selected_branches_are_counted(): void
    {
        $other = Branch::create(['code' => 'BDG', 'name' => 'Cabang Bandung']);
        $rafi = Mechanic::create(['name' => 'RAFI']);
        $this->service($this->workOrder($rafi), 'PAKET LENGKAP');
        $this->service($this->workOrder($rafi, '2026-12-01', 'completed', $other), 'PAKET LENGKAP');

        $this->assertEquals(1, $this->report()['jobTotal']['entry']);
        $this->assertEquals(2, $this->report('pkb', 'unit', 12, 12, 2026, [$this->branch->id, $other->id])['jobTotal']['entry']);
    }

    public function test_performance_view_renders_both_tables_and_its_own_filters(): void
    {
        $rafi = Mechanic::create(['name' => 'RAFI']);
        $workOrder = $this->workOrder($rafi);
        $this->service($workOrder, 'PAKET LENGKAP');
        $this->part($workOrder, 'OLI', 2);
        $this->part($this->workOrder($rafi, '2025-12-01'), 'AKI', 9);

        $response = $this->actingAs($this->viewer())
            ->get('/reports/workshop-performance?view_type=performance&year=2026&month_from=12&month_to=12&measure=unit&source=pkb');

        $response->assertOk();
        $response->assertSeeInOrder([
            'JMS - CABANG JAKARTA', 'Laporan Performance Bengkel',
            'Performance By', 'Unit', 'Bulan', 'Desember 2026', 'Nilai', 'PKB',
            'KETERANGAN', 'UNIT', 'Type Of Job', 'ENTRY', 'PAKET LENGKAP', 'GANTI OLI PLUS', 'RAFI', 'TOTAL',
            'KETERANGAN', 'TOTAL', 'Kelompok Sparepart', 'PART', 'AKI', 'PART', 'RAFI', 'Direct Sales', 'TOTAL',
        ]);
        $response->assertSee('name="month_from"', false);
        $response->assertSee('data-view-group="legacy" hidden', false);
        $this->assertStringNotContainsString('>9<', $response->getContent(), 'last year is not in December 2026');

        $legacy = $this->actingAs($this->viewer())->get('/reports/workshop-performance');
        $legacy->assertOk();
        $legacy->assertSee('data-view-group="performance" hidden', false);
    }

    public function test_performance_view_defaults_to_current_month_and_year(): void
    {
        $rafi = Mechanic::create(['name' => 'RAFI']);
        $this->service($this->workOrder($rafi, '2026-12-01'), 'PAKET LENGKAP');

        $response = $this->actingAs($this->viewer())->get('/reports/workshop-performance?view_type=performance&month_from=99&year=abc');

        $response->assertOk();
        $response->assertSee('Desember 2026');
        $response->assertSee('RAFI');
    }

    public function test_excel_export_matches_the_spreadsheet_layout(): void
    {
        $rafi = Mechanic::create(['name' => 'RAFI']);
        $riski = Mechanic::create(['name' => 'RISKI']);
        $first = $this->workOrder($rafi);
        $this->service($first, 'PAKET LENGKAP');
        $this->part($first, 'OLI', 2);
        $riskiWorkOrder = $this->workOrder($riski);
        $this->service($riskiWorkOrder, 'GANTI OLI PLUS');
        $this->part($riskiWorkOrder, 'BUSI', 1);
        $this->invoice(null, '2026-12-01', 'posted', [['sparepart', 'BAN', 1, 10000]]);

        $response = $this->actingAs($this->viewer())
            ->get('/reports/workshop-performance/export-excel?view_type=performance&year=2026&month_from=12&month_to=12&measure=unit&source=pkb');
        $response->assertOk();

        $sheet = IOFactory::load($response->getFile()->getPathname())->getActiveSheet();

        $this->assertSame('JMS - CABANG JAKARTA', $sheet->getCell('A1')->getValue());
        $this->assertSame('Laporan Performance Bengkel', $sheet->getCell('A2')->getValue());
        $this->assertSame(['Performance By', 'Unit'], [$sheet->getCell('A3')->getValue(), $sheet->getCell('B3')->getValue()]);
        $this->assertSame(['Bulan', 'Desember 2026'], [$sheet->getCell('A4')->getValue(), $sheet->getCell('B4')->getValue()]);
        $this->assertSame(['Nilai', 'PKB'], [$sheet->getCell('A5')->getValue(), $sheet->getCell('B5')->getValue()]);

        $this->assertSame('KETERANGAN', $sheet->getCell('A7')->getValue());
        $this->assertContains('A7:A8', array_keys($sheet->getMergeCells()));
        $this->assertSame(['UNIT', 'ENTRY'], [$sheet->getCell('B7')->getValue(), $sheet->getCell('B8')->getValue()]);
        $this->assertSame('Type Of Job', $sheet->getCell('C7')->getValue());
        $this->assertContains('C7:G7', array_keys($sheet->getMergeCells()));
        $this->assertSame(['PAKET LENGKAP', 'GANTI OLI PLUS'], [$sheet->getCell('C8')->getValue(), $sheet->getCell('G8')->getValue()]);
        $this->assertSame(['RAFI', 'RISKI', 'TOTAL'], [$sheet->getCell('A9')->getValue(), $sheet->getCell('A10')->getValue(), $sheet->getCell('A11')->getValue()]);
        $this->assertEquals(1, $sheet->getCell('B9')->getValue());
        $this->assertEquals(1, $sheet->getCell('C9')->getValue());
        $this->assertSame('=SUM(B9:B10)', $sheet->getCell('B11')->getValue());
        $this->assertEquals(2, $sheet->getCell('B11')->getCalculatedValue());

        $this->assertSame('KETERANGAN', $sheet->getCell('A13')->getValue());
        $this->assertSame(['TOTAL', 'PART'], [$sheet->getCell('B13')->getValue(), $sheet->getCell('B14')->getValue()]);
        $this->assertSame('Kelompok Sparepart', $sheet->getCell('C13')->getValue());
        $this->assertSame(['AKI', 'PART'], [$sheet->getCell('C14')->getValue(), $sheet->getCell('G14')->getValue()]);
        $this->assertSame(['RAFI', 'RISKI', 'Direct Sales', 'TOTAL'], [
            $sheet->getCell('A15')->getValue(), $sheet->getCell('A16')->getValue(), $sheet->getCell('A17')->getValue(), $sheet->getCell('A18')->getValue(),
        ]);
        $this->assertEquals(2, $sheet->getCell('F15')->getValue());
        $this->assertEquals(1, $sheet->getCell('D17')->getValue());
        $this->assertEquals(1, $sheet->getCell('E16')->getValue());
        $this->assertEquals(4, $sheet->getCell('B18')->getCalculatedValue());
    }

    public function test_pdf_preview_shows_both_tables(): void
    {
        $rafi = Mechanic::create(['name' => 'RAFI']);
        $workOrder = $this->workOrder($rafi);
        $this->service($workOrder, 'PAKET LENGKAP');
        $this->part($workOrder, 'OLI', 2);

        $response = $this->actingAs($this->viewer())
            ->get('/reports/workshop-performance/pdf-preview?view_type=performance&year=2026&month_from=12&month_to=12&measure=amount&source=invoice');

        $response->assertOk();
        $text = preg_replace('/\s+/', ' ', $this->extractPdfText($response->getContent()));
        $this->assertStringContainsString('Type Of Job', $text);
        $this->assertStringContainsString('Kelompok Sparepart', $text);
        $this->assertStringContainsString('Direct Sales', $text);
        $this->assertStringContainsString('Amount', $text);
        $this->assertStringContainsString('INVOICE', $text);
    }
}
