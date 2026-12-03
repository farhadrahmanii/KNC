<?php

use App\Models\Customers;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Gives every customer a code like C-07-12345 (row id, last 5 tazkira digits).
     */
    public function up(): void
    {
        if (! Schema::hasColumn('customers', 'customer_code')) {
            Schema::table('customers', function (Blueprint $table) {
                $table->string('customer_code')->nullable()->after('id');
            });
        }

        DB::table('customers')->whereNull('customer_code')->orderBy('id')->chunkById(500, function ($customers): void {
            foreach ($customers as $customer) {
                DB::table('customers')->where('id', $customer->id)->update([
                    'customer_code' => Customers::codeFor($customer->id, $customer->tazkira),
                ]);
            }
        });

        Schema::table('customers', function (Blueprint $table) {
            $table->unique('customer_code');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->dropUnique(['customer_code']);
            $table->dropColumn('customer_code');
        });
    }
};
