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
        if (!Schema::hasTable('stages')) {
            Schema::create('stages', function (Blueprint $table) {
                $table->id();
                $table->string('name')->unique(); // e.g. Stage 1, Stage 2...
                $table->foreignId('owner_id')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
            });
        }

        Schema::table('numerahas', function (Blueprint $table) {
            if (!Schema::hasColumn('numerahas', 'stage_id')) {
                $table->foreignId('stage_id')->nullable()->constrained('stages')->nullOnDelete();
            }
            if (!Schema::hasColumn('numerahas', 'plot_type')) {
                $table->string('plot_type')->nullable(); // HD, MD, LD, MUR, CC, Schools, Clinics, LC
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('numerahas', function (Blueprint $table) {
            if (Schema::hasColumn('numerahas', 'stage_id')) {
                $table->dropForeign(['stage_id']);
                $table->dropColumn('stage_id');
            }
            if (Schema::hasColumn('numerahas', 'plot_type')) {
                $table->dropColumn('plot_type');
            }
        });

        Schema::dropIfExists('stages');
    }
};
