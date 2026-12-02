<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Permission;
use App\Models\ServiceCatalog;
use App\Models\User;
use App\Models\UserPermission;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ServiceCatalogManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function userWithPermissions(array $codes): User
    {
        $user = User::factory()->create();

        foreach ($codes as $code) {
            [$resource, $action] = explode('.', $code, 2);
            $permission = Permission::firstOrCreate(
                ['code' => $code],
                ['resource' => $resource, 'action' => $action, 'description' => $code]
            );
            UserPermission::create(['user_id' => $user->id, 'permission_id' => $permission->id]);
        }

        return User::find($user->id);
    }

    public function test_index_lists_service_catalogs_for_authorized_user(): void
    {
        ServiceCatalog::create(['code' => 'GANTI-OLI', 'name' => 'Ganti Oli', 'default_price' => 75000]);
        $user = $this->userWithPermissions(['service.view']);

        $response = $this->actingAs($user)->get('/service-catalogs');

        $response->assertOk();
        $response->assertSee('Ganti Oli');
    }

    public function test_index_is_forbidden_without_permission(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->get('/service-catalogs');

        $response->assertForbidden();
    }

    public function test_store_creates_service_catalog(): void
    {
        $user = $this->userWithPermissions(['service.create']);

        $response = $this->actingAs($user)->post('/service-catalogs', [
            'code' => 'GANTI-OLI',
            'name' => 'Ganti Oli',
            'default_price' => '75000',
            'is_active' => '1',
        ]);

        $response->assertRedirect('/service-catalogs');
        $this->assertDatabaseHas('service_catalogs', ['code' => 'GANTI-OLI', 'name' => 'Ganti Oli']);
    }

    public function test_store_validates_required_fields(): void
    {
        $user = $this->userWithPermissions(['service.create']);

        $response = $this->actingAs($user)->post('/service-catalogs', []);

        $response->assertSessionHasErrors(['code', 'name', 'default_price']);
    }

    public function test_store_rejects_duplicate_code(): void
    {
        ServiceCatalog::create(['code' => 'GANTI-OLI', 'name' => 'Ganti Oli', 'default_price' => 75000]);
        $user = $this->userWithPermissions(['service.create']);

        $response = $this->actingAs($user)->post('/service-catalogs', [
            'code' => 'GANTI-OLI',
            'name' => 'Ganti Oli Lagi',
            'default_price' => '50000',
        ]);

        $response->assertSessionHasErrors(['code']);
    }

    public function test_store_is_forbidden_without_permission(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post('/service-catalogs', [
            'code' => 'GANTI-OLI',
            'name' => 'Ganti Oli',
            'default_price' => '75000',
        ]);

        $response->assertForbidden();
    }

    public function test_update_edits_service_catalog_and_can_deactivate(): void
    {
        $service = ServiceCatalog::create(['code' => 'GANTI-OLI', 'name' => 'Ganti Oli', 'default_price' => 75000]);
        $user = $this->userWithPermissions(['service.edit']);

        $response = $this->actingAs($user)->put("/service-catalogs/{$service->id}", [
            'code' => 'GANTI-OLI',
            'name' => 'Ganti Oli Mesin',
            'default_price' => '80000',
            'is_active' => '0',
        ]);

        $response->assertRedirect('/service-catalogs');
        $this->assertDatabaseHas('service_catalogs', [
            'id' => $service->id,
            'name' => 'Ganti Oli Mesin',
            'is_active' => false,
        ]);
    }

    public function test_update_allows_keeping_the_same_code(): void
    {
        $service = ServiceCatalog::create(['code' => 'GANTI-OLI', 'name' => 'Ganti Oli', 'default_price' => 75000]);
        $user = $this->userWithPermissions(['service.edit']);

        $response = $this->actingAs($user)->put("/service-catalogs/{$service->id}", [
            'code' => 'GANTI-OLI',
            'name' => 'Ganti Oli',
            'default_price' => '75000',
            'is_active' => '1',
        ]);

        $response->assertRedirect('/service-catalogs');
        $response->assertSessionDoesntHaveErrors();
    }

    public function test_update_is_forbidden_without_permission(): void
    {
        $service = ServiceCatalog::create(['code' => 'GANTI-OLI', 'name' => 'Ganti Oli', 'default_price' => 75000]);
        $user = User::factory()->create();

        $response = $this->actingAs($user)->put("/service-catalogs/{$service->id}", [
            'code' => 'GANTI-OLI',
            'name' => 'Ganti Oli Edited',
            'default_price' => '75000',
        ]);

        $response->assertForbidden();
    }

    public function test_index_search_by_code_filters_results(): void
    {
        ServiceCatalog::create(['code' => 'GANTI-OLI', 'name' => 'Ganti Oli', 'default_price' => 75000]);
        ServiceCatalog::create(['code' => 'TUNE-UP', 'name' => 'Tune Up', 'default_price' => 150000]);
        $user = $this->userWithPermissions(['service.view']);

        $response = $this->actingAs($user)->get('/service-catalogs?q=GANTI-OLI');

        $response->assertOk();
        $response->assertSee('Ganti Oli');
        $response->assertDontSee('Tune Up');
    }

    public function test_index_search_by_name_filters_results(): void
    {
        ServiceCatalog::create(['code' => 'GANTI-OLI', 'name' => 'Ganti Oli', 'default_price' => 75000]);
        ServiceCatalog::create(['code' => 'TUNE-UP', 'name' => 'Tune Up', 'default_price' => 150000]);
        $user = $this->userWithPermissions(['service.view']);

        $response = $this->actingAs($user)->get('/service-catalogs?q=Tune');

        $response->assertOk();
        $response->assertSee('Tune Up');
        $response->assertDontSee('Ganti Oli');
    }

    public function test_index_does_not_500_when_q_is_submitted_as_an_array(): void
    {
        ServiceCatalog::create(['code' => 'GANTI-OLI', 'name' => 'Ganti Oli', 'default_price' => 75000]);
        $user = $this->userWithPermissions(['service.view']);

        $response = $this->actingAs($user)->get('/service-catalogs?q[]=GANTI-OLI');

        $response->assertOk();
        $response->assertSee('Ganti Oli');
    }

    public function test_index_shows_empty_state_when_no_service_catalogs_match(): void
    {
        $user = $this->userWithPermissions(['service.view']);

        $response = $this->actingAs($user)->get('/service-catalogs');

        $response->assertOk();
        $response->assertSee('Belum ada jasa service');
    }

    public function test_empty_state_cta_shown_with_create_permission(): void
    {
        $user = $this->userWithPermissions(['service.view', 'service.create']);

        $response = $this->actingAs($user)->get('/service-catalogs');

        $response->assertOk();
        $response->assertSee('Tambah Jasa Pertama');
    }

    public function test_empty_state_cta_hidden_without_create_permission(): void
    {
        $user = $this->userWithPermissions(['service.view']);

        $response = $this->actingAs($user)->get('/service-catalogs');

        $response->assertOk();
        $response->assertDontSee('Tambah Jasa Pertama');
    }

    public function test_index_renders_filter_bar(): void
    {
        $user = $this->userWithPermissions(['service.view']);

        $response = $this->actingAs($user)->get('/service-catalogs');

        $response->assertOk();
        $response->assertSee('Terapkan');
        $response->assertSee('Cari kode atau nama jasa...');
    }

    public function test_store_saves_service_category(): void
    {
        $category = Category::create(['type' => Category::TYPE_SERVICE, 'name' => 'PAKET RINGAN']);
        $user = $this->userWithPermissions(['service.create']);

        $this->actingAs($user)->post('/service-catalogs', [
            'code' => 'SV1', 'name' => 'Servis Ringan', 'default_price' => 50000, 'category_id' => $category->id,
        ])->assertRedirect('/service-catalogs');

        $this->assertDatabaseHas('service_catalogs', ['code' => 'SV1', 'category_id' => $category->id]);
    }

    public function test_store_saves_null_when_category_left_empty(): void
    {
        $user = $this->userWithPermissions(['service.create']);

        $this->actingAs($user)->post('/service-catalogs', [
            'code' => 'SV1', 'name' => 'Servis Ringan', 'default_price' => 50000, 'category_id' => '',
        ])->assertRedirect('/service-catalogs');

        $this->assertDatabaseHas('service_catalogs', ['code' => 'SV1', 'category_id' => null]);
    }

    public function test_store_rejects_sparepart_or_inactive_category(): void
    {
        $sparepartCategory = Category::create(['type' => Category::TYPE_SPAREPART, 'name' => 'OLI']);
        $inactive = Category::create(['type' => Category::TYPE_SERVICE, 'name' => 'LAMA', 'is_active' => false]);
        $user = $this->userWithPermissions(['service.create']);

        foreach ([$sparepartCategory, $inactive] as $category) {
            $this->actingAs($user)->post('/service-catalogs', [
                'code' => 'SV1', 'name' => 'Servis', 'default_price' => 50000, 'category_id' => $category->id,
            ])->assertSessionHasErrors(['category_id']);
        }

        $this->assertDatabaseCount('service_catalogs', 0);
    }

    public function test_update_keeps_category_that_was_deactivated(): void
    {
        $category = Category::create(['type' => Category::TYPE_SERVICE, 'name' => 'LAMA']);
        $service = ServiceCatalog::create(['code' => 'SV1', 'name' => 'Servis', 'default_price' => 50000, 'category_id' => $category->id]);
        $category->update(['is_active' => false]);
        $user = $this->userWithPermissions(['service.edit']);

        $this->actingAs($user)->get("/service-catalogs/{$service->id}/edit")->assertOk()->assertSee('LAMA');

        $this->actingAs($user)->put("/service-catalogs/{$service->id}", [
            'code' => 'SV1', 'name' => 'Servis Baru', 'default_price' => 60000, 'category_id' => $category->id, 'is_active' => '1',
        ])->assertRedirect('/service-catalogs');

        $this->assertDatabaseHas('service_catalogs', ['id' => $service->id, 'name' => 'Servis Baru', 'category_id' => $category->id]);
    }

    public function test_update_changes_category(): void
    {
        $old = Category::create(['type' => Category::TYPE_SERVICE, 'name' => 'PAKET RINGAN']);
        $new = Category::create(['type' => Category::TYPE_SERVICE, 'name' => 'PAKET LENGKAP']);
        $service = ServiceCatalog::create(['code' => 'SV1', 'name' => 'Servis', 'default_price' => 50000, 'category_id' => $old->id]);
        $user = $this->userWithPermissions(['service.edit']);

        $this->actingAs($user)->put("/service-catalogs/{$service->id}", [
            'code' => 'SV1', 'name' => 'Servis', 'default_price' => 50000, 'category_id' => $new->id, 'is_active' => '1',
        ])->assertRedirect('/service-catalogs');

        $this->assertSame($new->id, $service->fresh()->category_id);
    }

    public function test_create_form_lists_only_active_service_categories(): void
    {
        Category::create(['type' => Category::TYPE_SERVICE, 'name' => 'PAKET RINGAN']);
        Category::create(['type' => Category::TYPE_SERVICE, 'name' => 'PAKET USANG', 'is_active' => false]);
        Category::create(['type' => Category::TYPE_SPAREPART, 'name' => 'BUSI']);
        $user = $this->userWithPermissions(['service.create']);

        $response = $this->actingAs($user)->get('/service-catalogs/create');

        $response->assertOk();
        $response->assertSee('PAKET RINGAN');
        $response->assertDontSee('PAKET USANG');
        $response->assertDontSee('BUSI');
    }

    public function test_index_shows_category_and_filters_by_category(): void
    {
        $ringan = Category::create(['type' => Category::TYPE_SERVICE, 'name' => 'PAKET RINGAN']);
        $berat = Category::create(['type' => Category::TYPE_SERVICE, 'name' => 'HEAVY REPAIR']);
        ServiceCatalog::create(['code' => 'SV1', 'name' => 'Servis Ringan', 'default_price' => 50000, 'category_id' => $ringan->id]);
        ServiceCatalog::create(['code' => 'SV2', 'name' => 'Turun Mesin', 'default_price' => 900000, 'category_id' => $berat->id]);
        ServiceCatalog::create(['code' => 'SV3', 'name' => 'Cuci Mobil', 'default_price' => 30000]);
        $user = $this->userWithPermissions(['service.view']);

        $all = $this->actingAs($user)->get('/service-catalogs');
        $all->assertSee('Servis Ringan');
        $all->assertSee('Cuci Mobil');
        $all->assertSeeInOrder(['Turun Mesin', 'HEAVY REPAIR']);

        $filtered = $this->actingAs($user)->get("/service-catalogs?category_id={$ringan->id}");
        $filtered->assertSee('Servis Ringan');
        $filtered->assertDontSee('Turun Mesin');
        $filtered->assertDontSee('Cuci Mobil');
    }
}
