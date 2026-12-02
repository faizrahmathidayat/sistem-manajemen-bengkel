<?php

namespace Tests\Feature;

use App\Exports\ServiceCatalogImportTemplateExport;
use App\Exports\SparepartMasterImportTemplateExport;
use App\Models\Branch;
use App\Models\Category;
use App\Models\Permission;
use App\Models\User;
use App\Models\UserBranchPermission;
use App\Models\UserPermission;
use App\Services\UserBranchService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class CategoryImportTest extends TestCase
{
    use RefreshDatabase;

    protected function serviceUser(): User
    {
        $user = User::factory()->create();
        $permission = Permission::firstOrCreate(
            ['code' => 'service.create'],
            ['resource' => 'service', 'action' => 'create', 'description' => 'service.create']
        );
        UserPermission::create(['user_id' => $user->id, 'permission_id' => $permission->id]);

        return User::find($user->id);
    }

    protected function sparepartUser(Branch $branch): User
    {
        $user = User::factory()->create();
        (new UserBranchService())->assign($user, $branch);
        $permission = Permission::firstOrCreate(
            ['code' => 'sparepart.create'],
            ['resource' => 'sparepart', 'action' => 'create', 'description' => 'sparepart.create']
        );
        UserBranchPermission::create(['user_id' => $user->id, 'branch_id' => $branch->id, 'permission_id' => $permission->id]);

        return User::find($user->id);
    }

    protected function makeUploadedXlsx(array $headings, array $rows): UploadedFile
    {
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->fromArray($headings, null, 'A1', true);
        $sheet->fromArray($rows, null, 'A2', true);

        $path = tempnam(sys_get_temp_dir(), 'category_import') . '.xlsx';
        (new Xlsx($spreadsheet))->save($path);

        return new UploadedFile($path, 'import.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
    }

    public function test_templates_include_category_column(): void
    {
        $this->assertContains('Kategori', (new ServiceCatalogImportTemplateExport())->headings());
        $this->assertContains('Kategori', (new SparepartMasterImportTemplateExport())->headings());
    }

    public function test_service_import_matches_category_name_ignoring_case_and_spaces(): void
    {
        $paket = Category::create(['type' => Category::TYPE_SERVICE, 'name' => 'PAKET RINGAN']);
        $file = $this->makeUploadedXlsx(
            ['Kode Jasa', 'Nama Jasa', 'Kategori', 'Harga Default'],
            [['SVC-01', 'Servis Ringan', '  paket ringan ', 50000], ['SVC-02', 'Cuci', '', 20000]]
        );

        $response = $this->actingAs($this->serviceUser())->post('/service-catalogs/import-lines', ['file' => $file]);

        $response->assertOk();
        $response->assertJson(['lines' => [
            ['code' => 'SVC-01', 'category_id' => $paket->id, 'category_name' => 'PAKET RINGAN'],
            ['code' => 'SVC-02', 'category_id' => null],
        ]]);
    }

    public function test_service_import_rejects_sparepart_or_unknown_category(): void
    {
        Category::create(['type' => Category::TYPE_SPAREPART, 'name' => 'AKI']);
        $file = $this->makeUploadedXlsx(
            ['Kode Jasa', 'Nama Jasa', 'Kategori', 'Harga Default'],
            [['SVC-01', 'Servis', 'AKI', 50000], ['SVC-02', 'Servis 2', 'TIDAK ADA', 50000]]
        );

        $response = $this->actingAs($this->serviceUser())->post('/service-catalogs/import-lines', ['file' => $file]);

        $response->assertStatus(422);
        $response->assertJson(['errors' => [
            'Baris 2: Kategori "AKI" tidak ditemukan atau tidak aktif untuk jasa.',
            'Baris 3: Kategori "TIDAK ADA" tidak ditemukan atau tidak aktif untuk jasa.',
        ]]);
    }

    public function test_service_import_without_category_column_still_works(): void
    {
        $file = $this->makeUploadedXlsx(['Kode Jasa', 'Nama Jasa', 'Harga Default'], [['SVC-01', 'Servis', 50000]]);

        $response = $this->actingAs($this->serviceUser())->post('/service-catalogs/import-lines', ['file' => $file]);

        $response->assertOk();
        $response->assertJson(['lines' => [['code' => 'SVC-01', 'category_id' => null]]]);
    }

    public function test_service_store_bulk_saves_category_and_rejects_wrong_type(): void
    {
        $paket = Category::create(['type' => Category::TYPE_SERVICE, 'name' => 'PAKET RINGAN']);
        $aki = Category::create(['type' => Category::TYPE_SPAREPART, 'name' => 'AKI']);
        $user = $this->serviceUser();

        $this->actingAs($user)->post('/service-catalogs/import', ['lines' => [
            ['code' => 'SVC-01', 'name' => 'Servis', 'default_price' => 50000, 'category_id' => $aki->id],
        ]])->assertSessionHasErrors(['lines.0.category_id']);

        $this->actingAs($user)->post('/service-catalogs/import', ['lines' => [
            ['code' => 'SVC-01', 'name' => 'Servis', 'default_price' => 50000, 'category_id' => $paket->id],
            ['code' => 'SVC-02', 'name' => 'Cuci', 'default_price' => 20000, 'category_id' => ''],
        ]])->assertRedirect(route('service-catalogs.index'));

        $this->assertDatabaseHas('service_catalogs', ['code' => 'SVC-01', 'category_id' => $paket->id]);
        $this->assertDatabaseHas('service_catalogs', ['code' => 'SVC-02', 'category_id' => null]);
    }

    public function test_sparepart_import_matches_category_and_rejects_service_category(): void
    {
        $branch = Branch::create(['code' => 'JKT', 'name' => 'Cabang Jakarta']);
        $oli = Category::create(['type' => Category::TYPE_SPAREPART, 'name' => 'OLI']);
        Category::create(['type' => Category::TYPE_SERVICE, 'name' => 'GANTI OLI PLUS']);
        $user = $this->sparepartUser($branch);
        $headings = ['Kode Sparepart', 'Nama Sparepart', 'Kategori', 'Kode Rak', 'Harga Jual', 'Stok Minimum'];

        $ok = $this->actingAs($user)->post('/sparepart-branches/import-lines', [
            'branch_id' => $branch->id,
            'file' => $this->makeUploadedXlsx($headings, [['OLI-01', 'Oli Mesin', ' oli ', '', 90000, 0]]),
        ]);
        $ok->assertOk();
        $ok->assertJson(['lines' => [['code' => 'OLI-01', 'category_id' => $oli->id, 'category_name' => 'OLI']]]);

        $bad = $this->actingAs($user)->post('/sparepart-branches/import-lines', [
            'branch_id' => $branch->id,
            'file' => $this->makeUploadedXlsx($headings, [['OLI-02', 'Oli Gardan', 'GANTI OLI PLUS', '', 90000, 0]]),
        ]);
        $bad->assertStatus(422);
        $bad->assertJson(['errors' => ['Baris 2: Kategori "GANTI OLI PLUS" tidak ditemukan atau tidak aktif untuk sparepart.']]);
    }

    public function test_sparepart_store_bulk_saves_category_and_rejects_wrong_type(): void
    {
        $branch = Branch::create(['code' => 'JKT', 'name' => 'Cabang Jakarta']);
        $oli = Category::create(['type' => Category::TYPE_SPAREPART, 'name' => 'OLI']);
        $service = Category::create(['type' => Category::TYPE_SERVICE, 'name' => 'GANTI OLI PLUS']);
        $user = $this->sparepartUser($branch);

        $this->actingAs($user)->post('/sparepart-branches/import', ['branch_id' => $branch->id, 'lines' => [
            ['code' => 'OLI-01', 'name' => 'Oli Mesin', 'selling_price' => 90000, 'category_id' => $service->id],
        ]])->assertSessionHasErrors(['lines.0.category_id']);

        $this->actingAs($user)->post('/sparepart-branches/import', ['branch_id' => $branch->id, 'lines' => [
            ['code' => 'OLI-01', 'name' => 'Oli Mesin', 'selling_price' => 90000, 'category_id' => $oli->id],
        ]])->assertRedirect(route('sparepart-branches.index'));

        $this->assertDatabaseHas('spareparts', ['code' => 'OLI-01', 'category_id' => $oli->id]);
    }

    public function test_import_pages_render_category_options(): void
    {
        $branch = Branch::create(['code' => 'JKT', 'name' => 'Cabang Jakarta']);
        Category::create(['type' => Category::TYPE_SPAREPART, 'name' => 'BUSI']);
        Category::create(['type' => Category::TYPE_SERVICE, 'name' => 'LIGHT REPAIR']);

        $this->actingAs($this->serviceUser())->get('/service-catalogs/import')
            ->assertOk()->assertSee('LIGHT REPAIR')->assertDontSee('BUSI');

        $this->actingAs($this->sparepartUser($branch))->get('/sparepart-branches/import')
            ->assertOk()->assertSee('BUSI')->assertDontSee('LIGHT REPAIR');
    }
}
