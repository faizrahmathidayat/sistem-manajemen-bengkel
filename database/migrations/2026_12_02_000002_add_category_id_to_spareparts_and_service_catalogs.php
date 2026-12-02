<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddCategoryIdToSparepartsAndServiceCatalogs extends Migration
{
    public function up()
    {
        Schema::table('spareparts', function (Blueprint $table) {
            $table->foreignId('category_id')->nullable()->after('name')->constrained('categories');
        });

        Schema::table('service_catalogs', function (Blueprint $table) {
            $table->foreignId('category_id')->nullable()->after('name')->constrained('categories');
        });
    }

    public function down()
    {
        Schema::table('service_catalogs', function (Blueprint $table) {
            $table->dropConstrainedForeignId('category_id');
        });

        Schema::table('spareparts', function (Blueprint $table) {
            $table->dropConstrainedForeignId('category_id');
        });
    }
}
