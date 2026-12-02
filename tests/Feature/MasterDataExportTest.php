<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Category;
use App\Models\Permission;
use App\Models\Rack;
use App\Models\ServiceCatalog;
use App\Models\Sparepart;
use App\Models\SparepartBranch;
use App\Models\User;
use App\Models\UserBranchPermission;
use App\Models\UserPermission;
use App\Services\UserBranchService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\Concerns\ExtractsPdfText;
use Tests\TestCase;

class MasterDataExportTest extends TestCase
{
    use RefreshDatabase, ExtractsPdfText;

    protected function permission(string $code): Permission
    {
        [$resource, $action] = explode('.', $code, 2);

        return Permission::firstOrCreate(['code' => $code], ['resource' => $resource, 'action' => $action, 'description' => $code]);
    }

    protected function userWithGlobalPermission(string $code): User
    {
        $user = User::factory()->create();
        UserPermission::create(['user_id' => $user->id, 'permission_id' => $this->permission($code)->id]);

        return User::find($user->id);
    }

    protected function grantBranchPermission(User $user, Branch $branch, string $code): void
    {
        (new UserBranchService())->assign($user, $branch);
        UserBranchPermission::create(['user_id' => $user->id, 'branch_id' => $branch->id, 'permission_id' => $this->permission($code)->id]);
    }

    protected function sheetRows($response): array
    {
        return IOFactory::load($response->getFile()->getPathname())->getActiveSheet()->toArray(null, true, false);
    }

    protected function seedServiceCatalogs(): Category
    {
        $tuneUp = Category::create(['type' => Category::TYPE_SERVICE, 'name' => 'TUNE UP']);
        $oli = Category::create(['type' => Category::TYPE_SERVICE, 'name' => 'GANTI OLI']);
        ServiceCatalog::create(['code' => 'TU-01', 'name' => 'Tune Up Mesin', 'category_id' => $tuneUp->id, 'default_price' => 250000]);
        ServiceCatalog::create(['code' => 'OLI-01', 'name' => 'Ganti Oli Mesin', 'category_id' => $oli->id, 'default_price' => 75000]);
        ServiceCatalog::create(['code' => 'BLR-01', 'name' => 'Balancing', 'default_price' => 50000, 'is_active' => false]);

        return $tuneUp;
    }

    public function test_service_catalog_excel_lists_all_columns_without_actions(): void
    {
        $this->seedServiceCatalogs();
        $user = $this->userWithGlobalPermission('service.view');

        $response = $this->actingAs($user)->get('/service-catalogs/export-excel');

        $response->assertOk();
        $rows = $this->sheetRows($response);
        $this->assertSame('Kategori: Semua | Pencarian: -', $rows[0][0]);
        $this->assertSame(['Kode', 'Nama', 'Kategori', 'Harga Default', 'Status'], $rows[1]);
        $this->assertEquals(['BLR-01', 'Balancing', '-', 50000, 'Nonaktif'], $rows[2]);
        $this->assertEquals(['OLI-01', 'Ganti Oli Mesin', 'GANTI OLI', 75000, 'Aktif'], $rows[3]);
        $this->assertEquals(['TU-01', 'Tune Up Mesin', 'TUNE UP', 250000, 'Aktif'], $rows[4]);
        $this->assertCount(5, $rows);
    }

    public function test_service_catalog_excel_follows_search_and_category_filters(): void
    {
        $tuneUp = $this->seedServiceCatalogs();
        $user = $this->userWithGlobalPermission('service.view');

        $response = $this->actingAs($user)->get("/service-catalogs/export-excel?category_id={$tuneUp->id}&q=mesin");

        $rows = $this->sheetRows($response);
        $this->assertSame('Kategori: TUNE UP | Pencarian: mesin', $rows[0][0]);
        $this->assertCount(3, $rows);
        $this->assertSame('TU-01', $rows[2][0]);
    }

    public function test_service_catalog_pdf_preview_and_download(): void
    {
        $this->seedServiceCatalogs();
        $user = $this->userWithGlobalPermission('service.view');

        $preview = $this->actingAs($user)->get('/service-catalogs/pdf-preview?q=oli');
        $preview->assertOk();
        $preview->assertHeader('content-type', 'application/pdf');
        $text = preg_replace('/\s+/', ' ', $this->extractPdfText($preview->getContent()));
        $this->assertStringContainsString('Master Jasa Service', $text);
        $this->assertStringContainsString('Ganti Oli Mesin', $text);
        $this->assertStringContainsString('75.000', $text);
        $this->assertStringNotContainsString('Tune Up Mesin', $text);

        $download = $this->actingAs($user)->get('/service-catalogs/pdf-download');
        $download->assertOk();
        $this->assertStringContainsString('attachment', $download->headers->get('content-disposition'));
    }

    public function test_service_catalog_exports_are_forbidden_without_view_permission(): void
    {
        $user = $this->userWithGlobalPermission('service.create');

        $this->actingAs($user)->get('/service-catalogs/export-excel')->assertForbidden();
        $this->actingAs($user)->get('/service-catalogs/pdf-preview')->assertForbidden();
        $this->actingAs($user)->get('/service-catalogs/pdf-download')->assertForbidden();
    }

    public function test_service_catalog_index_shows_export_buttons_with_current_filters(): void
    {
        $user = $this->userWithGlobalPermission('service.view');

        $response = $this->actingAs($user)->get('/service-catalogs?q=oli');

        $response->assertSee(route('service-catalogs.export-excel', ['q' => 'oli']), false);
        $response->assertSee(route('service-catalogs.pdf-preview', ['q' => 'oli']), false);
        $response->assertSee(route('service-catalogs.pdf-download', ['q' => 'oli']), false);
    }

    protected function makeSparepartBranch(Branch $branch, string $code, string $name, ?Category $category, float $price, float $onHand): SparepartBranch
    {
        $sparepart = Sparepart::firstOrCreate(['code' => $code], ['name' => $name, 'category_id' => optional($category)->id]);
        $sparepartBranch = SparepartBranch::create([
            'sparepart_id' => $sparepart->id, 'branch_id' => $branch->id, 'selling_price' => $price, 'minimum_stock' => 2,
        ]);
        DB::table('sparepart_branch_stocks')->where('sparepart_branch_id', $sparepartBranch->id)->update(['on_hand_qty' => $onHand]);

        return $sparepartBranch;
    }

    public function test_sparepart_excel_lists_the_current_branch_only(): void
    {
        $jakarta = Branch::create(['code' => 'JKT', 'name' => 'Cabang Jakarta']);
        $bandung = Branch::create(['code' => 'BDG', 'name' => 'Cabang Bandung']);
        $aki = Category::create(['type' => Category::TYPE_SPAREPART, 'name' => 'AKI']);
        $rack = Rack::create(['code' => 'A1']);
        $this->makeSparepartBranch($jakarta, 'AKI-01', 'Aki GS 45Ah', $aki, 850000, 4)->update(['rack_id' => $rack->id]);
        $this->makeSparepartBranch($jakarta, 'BAN-01', 'Ban Depan', null, 1250000, 1500)->update(['is_active' => false]);
        $this->makeSparepartBranch($bandung, 'OLI-09', 'Oli Bandung', null, 90000, 3);
        $user = User::factory()->create();
        $this->grantBranchPermission($user, $jakarta, 'sparepart.view');
        $this->grantBranchPermission($user, $bandung, 'sparepart.view');

        $response = $this->actingAs(User::find($user->id))->get("/sparepart-branches/export-excel?branch_id={$jakarta->id}");

        $response->assertOk();
        $rows = $this->sheetRows($response);
        $this->assertSame('Cabang: Cabang Jakarta | Kategori: Semua | Pencarian: -', $rows[0][0]);
        $this->assertSame(['Kode', 'Nama', 'Kategori', 'Rak', 'Harga Jual', 'Stok Min', 'Stok Tersedia', 'Status'], $rows[1]);
        $this->assertEquals(['AKI-01', 'Aki GS 45Ah', 'AKI', 'A1', 850000, 2, 4, 'Aktif'], $rows[2]);
        $this->assertEquals(['BAN-01', 'Ban Depan', '-', '-', 1250000, 2, 1500, 'Nonaktif'], $rows[3]);
        $this->assertCount(4, $rows);
    }

    public function test_sparepart_exports_use_the_branch_remembered_in_the_session(): void
    {
        $jakarta = Branch::create(['code' => 'JKT', 'name' => 'Cabang Jakarta']);
        $bandung = Branch::create(['code' => 'BDG', 'name' => 'Cabang Bandung']);
        $this->makeSparepartBranch($jakarta, 'AKI-01', 'Aki GS 45Ah', null, 850000, 4);
        $this->makeSparepartBranch($bandung, 'OLI-09', 'Oli Bandung', null, 90000, 3);
        $user = User::factory()->create();
        $this->grantBranchPermission($user, $jakarta, 'sparepart.view');
        $this->grantBranchPermission($user, $bandung, 'sparepart.view');

        $response = $this->actingAs(User::find($user->id))
            ->withSession(['current_sparepart_branch_id' => $bandung->id])
            ->get('/sparepart-branches/pdf-preview');

        $response->assertOk();
        $text = preg_replace('/\s+/', ' ', $this->extractPdfText($response->getContent()));
        $this->assertStringContainsString('Master Sparepart', $text);
        $this->assertStringContainsString('Cabang: Cabang Bandung', $text);
        $this->assertStringContainsString('Oli Bandung', $text);
        $this->assertStringNotContainsString('Aki GS 45Ah', $text);
    }

    public function test_sparepart_exports_follow_search_and_category_filters(): void
    {
        $jakarta = Branch::create(['code' => 'JKT', 'name' => 'Cabang Jakarta']);
        $aki = Category::create(['type' => Category::TYPE_SPAREPART, 'name' => 'AKI']);
        $this->makeSparepartBranch($jakarta, 'AKI-01', 'Aki GS 45Ah', $aki, 850000, 4);
        $this->makeSparepartBranch($jakarta, 'AKI-02', 'Aki Yuasa', $aki, 900000, 2);
        $this->makeSparepartBranch($jakarta, 'BAN-01', 'Ban Depan', null, 1250000, 1);
        $user = User::factory()->create();
        $this->grantBranchPermission($user, $jakarta, 'sparepart.view');

        $response = $this->actingAs(User::find($user->id))->get("/sparepart-branches/export-excel?category_id={$aki->id}&q=yuasa");

        $rows = $this->sheetRows($response);
        $this->assertSame('Cabang: Cabang Jakarta | Kategori: AKI | Pencarian: yuasa', $rows[0][0]);
        $this->assertCount(3, $rows);
        $this->assertSame('AKI-02', $rows[2][0]);

        $download = $this->actingAs(User::find($user->id))->get('/sparepart-branches/pdf-download');
        $download->assertOk();
        $this->assertStringContainsString('attachment', $download->headers->get('content-disposition'));
    }

    public function test_sparepart_exports_ignore_a_branch_the_user_cannot_view(): void
    {
        $jakarta = Branch::create(['code' => 'JKT', 'name' => 'Cabang Jakarta']);
        $bandung = Branch::create(['code' => 'BDG', 'name' => 'Cabang Bandung']);
        $this->makeSparepartBranch($jakarta, 'AKI-01', 'Aki GS 45Ah', null, 850000, 4);
        $this->makeSparepartBranch($bandung, 'OLI-09', 'Oli Bandung', null, 90000, 3);
        $user = User::factory()->create();
        $this->grantBranchPermission($user, $jakarta, 'sparepart.view');

        $response = $this->actingAs(User::find($user->id))->get("/sparepart-branches/export-excel?branch_id={$bandung->id}");

        $rows = $this->sheetRows($response);
        $this->assertStringStartsWith('Cabang: Cabang Jakarta', $rows[0][0]);
        $this->assertSame('AKI-01', $rows[2][0]);
        $this->assertCount(3, $rows);
    }

    public function test_sparepart_exports_are_forbidden_without_view_permission(): void
    {
        $jakarta = Branch::create(['code' => 'JKT', 'name' => 'Cabang Jakarta']);
        $user = User::factory()->create();
        $this->grantBranchPermission($user, $jakarta, 'sparepart.create');
        $user = User::find($user->id);

        $this->actingAs($user)->get('/sparepart-branches/export-excel')->assertForbidden();
        $this->actingAs($user)->get('/sparepart-branches/pdf-preview')->assertForbidden();
        $this->actingAs($user)->get('/sparepart-branches/pdf-download')->assertForbidden();
    }

    public function test_sparepart_index_shows_export_buttons(): void
    {
        $jakarta = Branch::create(['code' => 'JKT', 'name' => 'Cabang Jakarta']);
        $user = User::factory()->create();
        $this->grantBranchPermission($user, $jakarta, 'sparepart.view');

        $response = $this->actingAs(User::find($user->id))->get('/sparepart-branches?q=aki');

        $response->assertSee(route('sparepart-branches.export-excel', ['q' => 'aki']), false);
        $response->assertSee(route('sparepart-branches.pdf-preview', ['q' => 'aki']), false);
        $response->assertSee(route('sparepart-branches.pdf-download', ['q' => 'aki']), false);
    }
}
