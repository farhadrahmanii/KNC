<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Bank slips are optional. A sale without one must still save.
     */
    public function up(): void
    {
        if (! Schema::hasColumn('customer_numerahas', 'bank_receipts')) {
            Schema::table('customer_numerahas', function (Blueprint $table) {
                $table->json('bank_receipts')->nullable()->after('multipleDocs');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasColumn('customer_numerahas', 'bank_receipts')) {
            Schema::table('customer_numerahas', function (Blueprint $table) {
                $table->dropColumn('bank_receipts');
            });
        }
    }
};
