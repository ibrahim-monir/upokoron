<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Shared stock sync with the Upokoron Supply System (wholesale).
 *
 * Additive only: a new idempotency/audit table, plus an external reference
 * on stock_reservations so a wholesale hold can be found again by the supply
 * order that placed it. Existing retail reservations keep both columns null
 * and behave exactly as before.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('supply_sync_operations', function (Blueprint $table) {
            $table->id();
            $table->string('idempotency_key', 128)->unique();
            $table->string('request_hash', 64);
            $table->string('operation', 32)->index();
            // The Supply System's own order/document id, e.g. "UP-1017".
            $table->string('reference', 128)->index();
            $table->foreignId('product_variation_id')->nullable()
                ->constrained('product_variations')->nullOnDelete();
            $table->decimal('quantity', 15, 3)->nullable();
            $table->string('reason')->nullable();
            $table->json('response')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->timestamps();
        });

        Schema::table('stock_reservations', function (Blueprint $table) {
            $table->string('external_source', 32)->nullable()->after('cart_token');
            $table->string('external_reference', 128)->nullable()->after('external_source');
            $table->index(['external_source', 'external_reference'], 'stock_reservations_external_index');
        });
    }

    public function down(): void
    {
        Schema::table('stock_reservations', function (Blueprint $table) {
            $table->dropIndex('stock_reservations_external_index');
            $table->dropColumn(['external_source', 'external_reference']);
        });

        Schema::dropIfExists('supply_sync_operations');
    }
};
