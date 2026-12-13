<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Additive and nullable: older plots keep working without a stage or type.
     */
    public function up(): void
    {
        if (! Schema::hasTable('stages')) {
            Schema::create('stages', function (Blueprint $table) {
                $table->id();
                $table->unsignedSmallInteger('number')->unique();
                $table->timestamps();
            });
        }

        Schema::table('numerahas', function (Blueprint $table) {
            if (! Schema::hasColumn('numerahas', 'stage_id')) {
                $table->foreignId('stage_id')->nullable()->constrained('stages')->restrictOnDelete();
            }
            if (! Schema::hasColumn('numerahas', 'plot_type')) {
                $table->string('plot_type')->nullable()->index();
            }
        });
    }

    public function down(): void
    {
        Schema::table('numerahas', function (Blueprint $table) {
            if (Schema::hasColumn('numerahas', 'stage_id')) {
                $table->dropConstrainedForeignId('stage_id');
            }
            if (Schema::hasColumn('numerahas', 'plot_type')) {
                $table->dropIndex(['plot_type']);
                $table->dropColumn('plot_type');
            }
        });

        Schema::dropIfExists('stages');
    }
};
