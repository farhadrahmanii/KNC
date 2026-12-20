<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Extra districts and villages staff add from settings. Empty table, no change to customers.
     */
    public function up(): void
    {
        if (Schema::hasTable('extra_places')) {
            return;
        }

        Schema::create('extra_places', function (Blueprint $table) {
            $table->id();
            $table->string('kind');
            $table->string('province');
            $table->string('district')->default('');
            $table->string('name');
            $table->timestamps();
            $table->unique(['kind', 'province', 'district', 'name']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('extra_places');
    }
};
