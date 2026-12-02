<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Category;
use App\Models\Permission;
use App\Models\Sparepart;
use App\Models\SparepartBranch;
use App\Models\User;
use App\Models\UserBranchPermission;
use App\Services\UserBranchService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SparepartCategoryTest extends TestCase
{
    use RefreshDatabase;

    protected Branch $branch;

    protected function setUp(): void
    {
        parent::setUp();

        $this->branch = Branch::create(['code' => 'JKT', 'name' => 'Cabang Jakarta']);
    }

    protected function userWithBranchPermissions(array $codes): User
    {
        $user = User::factory()->create();
        (new UserBranchService())->assign($user, $this->branch);

        foreach ($codes as $code) {
            [$resource, $action] = explode('.', $code, 2);
            $permission = Permission::firstOrCreate(
                ['code' => $code],
                ['resource' => $resource, 'action' => $action, 'description' => $code]
            );
            UserBranchPermission::create(['user_id' => $user->id, 'branch_id' => $this->branch->id, 'permission_id' => $permission->id]);
        }

        return User::find($user->id);
    }

    protected function makeSparepartBranch(string $code, string $name, ?Category $category = null): SparepartBranch
    {
        $sparepart = Sparepart::create(['code' => $code, 'name' => $name, 'category_id' => optional($category)->id]);

        return SparepartBranch::create(['sparepart_id' => $sparepart->id, 'branch_id' => $this->branch->id, 'selling_price' => 100000]);
    }

    protected function storePayload(array $overrides = []): array
    {
        return array_merge([
            'branch_id' => $this->branch->id,
            'code' => 'OLI-01',
            'name' => 'Oli Mesin',
            'selling_price' => 90000,
        ], $overrides);
    }

    public function test_store_saves_category_on_master_sparepart(): void
    {
        $oli = Category::create(['type' => Category::TYPE_SPAREPART, 'name' => 'OLI']);
        $user = $this->userWithBranchPermissions(['sparepart.create']);

        $this->actingAs($user)->post('/sparepart-branches', $this->storePayload(['category_id' => $oli->id]))
            ->assertRedirect('/sparepart-branches');

        $this->assertDatabaseHas('spareparts', ['code' => 'OLI-01', 'category_id' => $oli->id]);
    }

    public function test_store_without_category_saves_null(): void
    {
        $user = $this->userWithBranchPermissions(['sparepart.create']);

        $this->actingAs($user)->post('/sparepart-branches', $this->storePayload(['category_id' => '']))
            ->assertRedirect('/sparepart-branches');

        $this->assertDatabaseHas('spareparts', ['code' => 'OLI-01', 'category_id' => null]);
    }

    public function test_store_rejects_service_or_inactive_category(): void
    {
        $service = Category::create(['type' => Category::TYPE_SERVICE, 'name' => 'GANTI OLI PLUS']);
        $inactive = Category::create(['type' => Category::TYPE_SPAREPART, 'name' => 'LAMA', 'is_active' => false]);
        $user = $this->userWithBranchPermissions(['sparepart.create']);

        foreach ([$service, $inactive] as $category) {
            $this->actingAs($user)->post('/sparepart-branches', $this->storePayload(['category_id' => $category->id]))
                ->assertSessionHasErrors(['category_id']);
        }

        $this->assertDatabaseCount('spareparts', 0);
    }

    public function test_create_form_lists_only_active_sparepart_categories(): void
    {
        Category::create(['type' => Category::TYPE_SPAREPART, 'name' => 'BUSI']);
        Category::create(['type' => Category::TYPE_SPAREPART, 'name' => 'KARBURATOR', 'is_active' => false]);
        Category::create(['type' => Category::TYPE_SERVICE, 'name' => 'LIGHT REPAIR']);
        $user = $this->userWithBranchPermissions(['sparepart.create']);

        $response = $this->actingAs($user)->get('/sparepart-branches/create');

        $response->assertOk();
        $response->assertSee('BUSI');
        $response->assertDontSee('KARBURATOR');
        $response->assertDontSee('LIGHT REPAIR');
    }

    public function test_update_changes_category_on_master_sparepart(): void
    {
        $aki = Category::create(['type' => Category::TYPE_SPAREPART, 'name' => 'AKI']);
        $ban = Category::create(['type' => Category::TYPE_SPAREPART, 'name' => 'BAN']);
        $sparepartBranch = $this->makeSparepartBranch('BAN-01', 'Ban Depan', $aki);
        $user = $this->userWithBranchPermissions(['sparepart.edit']);

        $this->actingAs($user)->put("/sparepart-branches/{$sparepartBranch->id}", [
            'name' => 'Ban Depan', 'category_id' => $ban->id, 'selling_price' => 120000,
        ])->assertRedirect('/sparepart-branches');

        $this->assertSame($ban->id, $sparepartBranch->sparepart->fresh()->category_id);
        $this->assertSame(120000, (int) $sparepartBranch->fresh()->selling_price);
    }

    public function test_update_keeps_category_that_was_deactivated(): void
    {
        $old = Category::create(['type' => Category::TYPE_SPAREPART, 'name' => 'LAMA']);
        $sparepartBranch = $this->makeSparepartBranch('BAN-01', 'Ban Depan', $old);
        $old->update(['is_active' => false]);
        $user = $this->userWithBranchPermissions(['sparepart.edit']);

        $this->actingAs($user)->get("/sparepart-branches/{$sparepartBranch->id}/edit")->assertOk()->assertSee('LAMA');

        $this->actingAs($user)->put("/sparepart-branches/{$sparepartBranch->id}", [
            'name' => 'Ban Depan Baru', 'category_id' => $old->id, 'selling_price' => 100000,
        ])->assertRedirect('/sparepart-branches');

        $sparepart = $sparepartBranch->sparepart->fresh();
        $this->assertSame('Ban Depan Baru', $sparepart->name);
        $this->assertSame($old->id, $sparepart->category_id);
    }

    public function test_update_can_clear_category(): void
    {
        $aki = Category::create(['type' => Category::TYPE_SPAREPART, 'name' => 'AKI']);
        $sparepartBranch = $this->makeSparepartBranch('AKI-01', 'Aki Kering', $aki);
        $user = $this->userWithBranchPermissions(['sparepart.edit']);

        $this->actingAs($user)->put("/sparepart-branches/{$sparepartBranch->id}", [
            'name' => 'Aki Kering', 'category_id' => '', 'selling_price' => 100000,
        ])->assertRedirect('/sparepart-branches');

        $this->assertNull($sparepartBranch->sparepart->fresh()->category_id);
    }

    public function test_update_without_category_field_keeps_category(): void
    {
        $aki = Category::create(['type' => Category::TYPE_SPAREPART, 'name' => 'AKI']);
        $sparepartBranch = $this->makeSparepartBranch('AKI-01', 'Aki Kering', $aki);
        $user = $this->userWithBranchPermissions(['sparepart.edit']);

        $this->actingAs($user)->put("/sparepart-branches/{$sparepartBranch->id}", [
            'name' => 'Aki Kering', 'selling_price' => 100000,
        ])->assertRedirect('/sparepart-branches');

        $this->assertSame($aki->id, $sparepartBranch->sparepart->fresh()->category_id);
    }

    public function test_index_shows_category_and_filters_by_category(): void
    {
        $aki = Category::create(['type' => Category::TYPE_SPAREPART, 'name' => 'AKI']);
        $ban = Category::create(['type' => Category::TYPE_SPAREPART, 'name' => 'BAN']);
        $this->makeSparepartBranch('AKI-01', 'Aki Kering', $aki);
        $this->makeSparepartBranch('BAN-01', 'Ban Depan', $ban);
        $this->makeSparepartBranch('BAUT-01', 'Baut Roda');
        $user = $this->userWithBranchPermissions(['sparepart.view']);

        $all = $this->actingAs($user)->get('/sparepart-branches');
        $all->assertOk();
        $all->assertSeeInOrder(['Aki Kering', 'AKI']);
        $all->assertSee('Baut Roda');

        $filtered = $this->actingAs($user)->get("/sparepart-branches?category_id={$ban->id}");
        $filtered->assertSee('Ban Depan');
        $filtered->assertDontSee('Aki Kering');
        $filtered->assertDontSee('Baut Roda');
    }
}
