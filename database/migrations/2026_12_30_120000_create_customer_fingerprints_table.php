<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Ten finger slots per customer. New table, no change to customers.
     */
    public function up(): void
    {
        if (Schema::hasTable('customer_fingerprints')) {
            return;
        }

        Schema::create('customer_fingerprints', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained('customers')->cascadeOnDelete();
            $table->unsignedTinyInteger('finger');
            $table->string('status');
            $table->string('missing_reason')->nullable();
            $table->longText('template')->nullable();
            $table->string('image_path')->nullable();
            $table->string('reader')->nullable();
            $table->foreignId('captured_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['customer_id', 'finger']);
            $table->index('updated_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_fingerprints');
    }
};
