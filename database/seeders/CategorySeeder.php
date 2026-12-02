<?php

namespace Database\Seeders;

use App\Models\Category;
use Illuminate\Database\Seeder;

class CategorySeeder extends Seeder
{
    public function run()
    {
        $definitions = [
            Category::TYPE_SERVICE => ['PAKET LENGKAP', 'PAKET RINGAN', 'LIGHT REPAIR', 'HEAVY REPAIR', 'GANTI OLI PLUS'],
            Category::TYPE_SPAREPART => ['AKI', 'BAN', 'BUSI', 'OLI', 'PART'],
        ];

        foreach ($definitions as $type => $names) {
            foreach ($names as $name) {
                Category::firstOrCreate(['type' => $type, 'name' => $name]);
            }
        }
    }
}
