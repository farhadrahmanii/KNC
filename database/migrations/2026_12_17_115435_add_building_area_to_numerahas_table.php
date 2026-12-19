<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('numerahas', function (Blueprint $table) {
            if (! Schema::hasColumn('numerahas', 'building_area')) {
                $table->string('building_area')->nullable();
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('numerahas', function (Blueprint $table) {
            if (Schema::hasColumn('numerahas', 'building_area')) {
                $table->dropColumn('building_area');
            }
        });
    }
};
