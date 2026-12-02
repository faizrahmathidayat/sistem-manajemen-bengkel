<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Permission;
use App\Models\User;
use App\Models\UserPermission;
use Database\Seeders\MenuPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CategoryManagementTest extends TestCase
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

    public function test_menu_permission_seeder_registers_category_menu(): void
    {
        $this->seed(MenuPermissionSeeder::class);

        $this->assertDatabaseHas('menus', ['code' => 'master.category', 'is_branch_scoped' => false]);
        foreach (['category.view', 'category.create', 'category.edit'] as $code) {
            $this->assertDatabaseHas('permissions', ['code' => $code]);
        }
    }

    public function test_index_lists_categories_for_authorized_user(): void
    {
        Category::create(['type' => Category::TYPE_SPAREPART, 'name' => 'AKI']);
        Category::create(['type' => Category::TYPE_SERVICE, 'name' => 'PAKET RINGAN']);
        $user = $this->userWithPermissions(['category.view']);

        $response = $this->actingAs($user)->get('/categories');

        $response->assertOk();
        $response->assertSee('AKI');
        $response->assertSee('PAKET RINGAN');
    }

    public function test_index_filters_by_type_and_search(): void
    {
        Category::create(['type' => Category::TYPE_SPAREPART, 'name' => 'AKI']);
        Category::create(['type' => Category::TYPE_SERVICE, 'name' => 'PAKET RINGAN']);
        Category::create(['type' => Category::TYPE_SERVICE, 'name' => 'HEAVY REPAIR']);
        $user = $this->userWithPermissions(['category.view']);

        $response = $this->actingAs($user)->get('/categories?type=service&q=paket');

        $response->assertOk();
        $response->assertSee('PAKET RINGAN');
        $response->assertDontSee('HEAVY REPAIR');
        $response->assertDontSee('>AKI<', false);
    }

    public function test_index_is_forbidden_without_permission(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get('/categories')->assertForbidden();
    }

    public function test_store_creates_category_with_uppercased_name(): void
    {
        $user = $this->userWithPermissions(['category.create']);

        $response = $this->actingAs($user)->post('/categories', [
            'type' => 'sparepart',
            'name' => '  filter udara ',
            'is_active' => '1',
        ]);

        $response->assertRedirect('/categories');
        $this->assertDatabaseHas('categories', ['type' => 'sparepart', 'name' => 'FILTER UDARA', 'is_active' => true]);
    }

    public function test_store_is_forbidden_without_permission(): void
    {
        $user = $this->userWithPermissions(['category.view']);

        $this->actingAs($user)->post('/categories', ['type' => 'sparepart', 'name' => 'AKI'])->assertForbidden();
        $this->assertDatabaseCount('categories', 0);
    }

    public function test_store_validates_type_and_name(): void
    {
        $user = $this->userWithPermissions(['category.create']);

        $this->actingAs($user)->post('/categories', ['type' => 'lainnya', 'name' => ''])
            ->assertSessionHasErrors(['type', 'name']);
    }

    public function test_store_rejects_duplicate_name_within_type_but_allows_other_type(): void
    {
        Category::create(['type' => Category::TYPE_SPAREPART, 'name' => 'OLI']);
        $user = $this->userWithPermissions(['category.create']);

        $this->actingAs($user)->post('/categories', ['type' => 'sparepart', 'name' => 'oli'])
            ->assertSessionHasErrors(['name']);

        $this->actingAs($user)->post('/categories', ['type' => 'service', 'name' => 'OLI'])
            ->assertRedirect('/categories');
        $this->assertDatabaseHas('categories', ['type' => 'service', 'name' => 'OLI']);
    }

    public function test_update_changes_name_and_deactivates_but_keeps_type(): void
    {
        $category = Category::create(['type' => Category::TYPE_SPAREPART, 'name' => 'AKI']);
        $user = $this->userWithPermissions(['category.edit']);

        $response = $this->actingAs($user)->put("/categories/{$category->id}", [
            'type' => 'service',
            'name' => 'aki kering',
        ]);

        $response->assertRedirect('/categories');
        $category->refresh();
        $this->assertSame('AKI KERING', $category->name);
        $this->assertSame('sparepart', $category->type);
        $this->assertFalse($category->is_active);
    }

    public function test_update_rejects_duplicate_name_within_same_type(): void
    {
        Category::create(['type' => Category::TYPE_SPAREPART, 'name' => 'BAN']);
        $category = Category::create(['type' => Category::TYPE_SPAREPART, 'name' => 'AKI']);
        $user = $this->userWithPermissions(['category.edit']);

        $this->actingAs($user)->put("/categories/{$category->id}", ['name' => 'BAN', 'is_active' => '1'])
            ->assertSessionHasErrors(['name']);

        $this->actingAs($user)->put("/categories/{$category->id}", ['name' => 'aki', 'is_active' => '1'])
            ->assertRedirect('/categories');
    }

    public function test_edit_page_is_forbidden_without_permission(): void
    {
        $category = Category::create(['type' => Category::TYPE_SPAREPART, 'name' => 'AKI']);
        $user = $this->userWithPermissions(['category.view']);

        $this->actingAs($user)->get("/categories/{$category->id}/edit")->assertForbidden();
    }
}
