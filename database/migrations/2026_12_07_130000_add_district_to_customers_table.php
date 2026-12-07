<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * District sits between province and village. Nullable so existing customers stay valid.
     */
    public function up(): void
    {
        if (! Schema::hasColumn('customers', 'district')) {
            Schema::table('customers', function (Blueprint $table) {
                $table->string('district')->nullable()->after('province');
            });
        }

        if (! Schema::hasColumn('customers', 'responsable_district')) {
            Schema::table('customers', function (Blueprint $table) {
                $table->string('responsable_district')->nullable()->after('responsable_province');
            });
        }
    }

    public function down(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            if (Schema::hasColumn('customers', 'district')) {
                $table->dropColumn('district');
            }
            if (Schema::hasColumn('customers', 'responsable_district')) {
                $table->dropColumn('responsable_district');
            }
        });
    }
};
