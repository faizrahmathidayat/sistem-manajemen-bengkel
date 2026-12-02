<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\ServiceCatalog;
use App\Models\Sparepart;
use Database\Seeders\CategorySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CategoryModelAndSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeder_creates_ten_categories_and_is_idempotent(): void
    {
        $this->seed(CategorySeeder::class);
        $this->seed(CategorySeeder::class);

        $this->assertSame(10, Category::count());
        $this->assertEqualsCanonicalizing(
            ['PAKET LENGKAP', 'PAKET RINGAN', 'LIGHT REPAIR', 'HEAVY REPAIR', 'GANTI OLI PLUS'],
            Category::ofType(Category::TYPE_SERVICE)->pluck('name')->all()
        );
        $this->assertEqualsCanonicalizing(
            ['AKI', 'BAN', 'BUSI', 'OLI', 'PART'],
            Category::ofType(Category::TYPE_SPAREPART)->pluck('name')->all()
        );
    }

    public function test_sparepart_and_service_belong_to_category(): void
    {
        $oli = Category::create(['type' => Category::TYPE_SPAREPART, 'name' => 'OLI']);
        $paket = Category::create(['type' => Category::TYPE_SERVICE, 'name' => 'PAKET RINGAN']);

        $sparepart = Sparepart::create(['code' => 'SP1', 'name' => 'Oli Mesin', 'category_id' => $oli->id]);
        $service = ServiceCatalog::create(['code' => 'SV1', 'name' => 'Servis Ringan', 'default_price' => 50000, 'category_id' => $paket->id]);
        $withoutCategory = Sparepart::create(['code' => 'SP2', 'name' => 'Baut']);

        $this->assertTrue($sparepart->category->is($oli));
        $this->assertTrue($service->category->is($paket));
        $this->assertNull($withoutCategory->category);
        $this->assertTrue($oli->spareparts->first()->is($sparepart));
        $this->assertTrue($paket->serviceCatalogs->first()->is($service));
    }

    public function test_options_for_includes_inactive_current_category(): void
    {
        $active = Category::create(['type' => Category::TYPE_SPAREPART, 'name' => 'AKI']);
        $inactive = Category::create(['type' => Category::TYPE_SPAREPART, 'name' => 'BAN', 'is_active' => false]);
        Category::create(['type' => Category::TYPE_SERVICE, 'name' => 'PAKET LENGKAP']);

        $this->assertSame([$active->id], Category::optionsFor(Category::TYPE_SPAREPART)->pluck('id')->all());
        $this->assertSame(
            [$active->id, $inactive->id],
            Category::optionsFor(Category::TYPE_SPAREPART, $inactive->id)->pluck('id')->all()
        );
    }
}
