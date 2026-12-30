<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 1 wholesale + reseller system on the main store.
 *
 * Extends the existing catalogue/orders rather than forking them: trade
 * prices live on the variation beside supply_price, trade orders are rows
 * in orders with an order_type, and stock stays shared through the same
 * reservation service retail uses. Guarded throughout so a re-run against
 * a partially migrated database is safe.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('product_variations', function (Blueprint $table): void {
            foreach (['wholesale_price', 'reseller_price', 'min_selling_price', 'max_selling_price'] as $column) {
                if (! Schema::hasColumn('product_variations', $column)) {
                    $table->decimal($column, 15, 2)->nullable();
                }
            }
            if (! Schema::hasColumn('product_variations', 'moq')) {
                $table->unsignedInteger('moq')->default(5);
            }
        });

        Schema::table('orders', function (Blueprint $table): void {
            if (! Schema::hasColumn('orders', 'order_type')) {
                $table->string('order_type', 30)->default('retail')->index();
            }
            if (! Schema::hasColumn('orders', 'reseller_id')) {
                $table->foreignId('reseller_id')->nullable()->constrained('users')->nullOnDelete();
            }
            if (! Schema::hasColumn('orders', 'payment_mode')) {
                $table->string('payment_mode', 20)->nullable();
            }
            if (! Schema::hasColumn('orders', 'delivery_charge_bearer')) {
                $table->string('delivery_charge_bearer', 20)->nullable();
            }
            if (! Schema::hasColumn('orders', 'idempotency_key')) {
                $table->string('idempotency_key', 80)->nullable()->unique();
            }
            if (! Schema::hasColumn('orders', 'payment_verified_at')) {
                $table->timestamp('payment_verified_at')->nullable();
            }
        });

        Schema::table('order_items', function (Blueprint $table): void {
            foreach (['reseller_base_price', 'customer_selling_price'] as $column) {
                if (! Schema::hasColumn('order_items', $column)) {
                    $table->decimal($column, 15, 2)->nullable();
                }
            }
        });

        if (! Schema::hasTable('product_price_tiers')) {
            Schema::create('product_price_tiers', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('product_variation_id')->constrained()->cascadeOnDelete();
                $table->string('customer_type', 20)->index(); // wholesale | reseller
                $table->unsignedInteger('min_qty');
                $table->unsignedInteger('max_qty')->nullable();
                $table->decimal('unit_price', 15, 2);
                $table->boolean('is_active')->default(true)->index();
                $table->timestamps();
                $table->index(['product_variation_id', 'customer_type', 'min_qty'], 'price_tiers_lookup_idx');
            });
        }

        if (! Schema::hasTable('trade_applications')) {
            Schema::create('trade_applications', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('user_id')->constrained()->cascadeOnDelete();
                $table->string('type', 20)->index(); // wholesale | reseller
                $table->string('status', 20)->default('pending')->index();
                $table->string('business_name')->nullable();
                $table->string('business_type')->nullable();
                $table->string('district');
                $table->string('thana')->nullable();
                $table->string('address');
                $table->string('payment_method')->nullable();
                $table->string('payment_account')->nullable();
                $table->string('trade_license')->nullable();
                $table->string('nid')->nullable();
                $table->string('facebook_url')->nullable();
                $table->string('rejection_reason')->nullable();
                $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('reviewed_at')->nullable();
                $table->timestamps();
                $table->unique(['user_id', 'type']);
            });
        }

        if (! Schema::hasTable('trade_application_history')) {
            Schema::create('trade_application_history', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('trade_application_id')->constrained()->cascadeOnDelete();
                $table->string('from_status', 20)->nullable();
                $table->string('to_status', 20);
                $table->string('reason')->nullable();
                $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('created_at')->nullable();
            });
        }

        if (! Schema::hasTable('reseller_earnings')) {
            Schema::create('reseller_earnings', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('reseller_id')->constrained('users')->cascadeOnDelete();
                $table->foreignId('order_id')->constrained()->cascadeOnDelete();
                $table->decimal('amount', 15, 2);
                // pending | available | reversed
                $table->string('status', 20)->default('pending')->index();
                $table->timestamp('eligible_at')->nullable();
                $table->timestamp('available_at')->nullable();
                $table->string('note')->nullable();
                $table->timestamps();
                $table->unique('order_id');
            });
        }

        if (! Schema::hasTable('wallet_transactions')) {
            Schema::create('wallet_transactions', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('user_id')->constrained()->cascadeOnDelete();
                // earning_available | earning_reversal | withdrawal_reserve |
                // withdrawal_refund | withdrawal_paid | adjustment
                $table->string('type', 40)->index();
                $table->decimal('amount', 15, 2); // signed
                $table->string('reference_type')->nullable();
                $table->unsignedBigInteger('reference_id')->nullable();
                $table->string('note')->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('created_at')->nullable();
                $table->index(['user_id', 'id']);
            });
        }

        if (! Schema::hasTable('withdrawal_requests')) {
            Schema::create('withdrawal_requests', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('user_id')->constrained()->cascadeOnDelete();
                $table->decimal('amount', 15, 2);
                $table->string('method', 20); // bkash | nagad | bank
                $table->string('account_number');
                $table->string('account_name')->nullable();
                $table->string('bank_name')->nullable();
                // pending | approved | rejected | paid
                $table->string('status', 20)->default('pending')->index();
                $table->string('rejection_reason')->nullable();
                $table->string('transaction_reference')->nullable();
                $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('reviewed_at')->nullable();
                $table->timestamp('paid_at')->nullable();
                $table->timestamps();
            });
        }

        // Roles exist even before RolePermissionSeeder next runs.
        foreach (['wholesale_customer', 'reseller'] as $role) {
            DB::table('roles')->insertOrIgnore([
                'name' => $role, 'guard_name' => 'web',
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('withdrawal_requests');
        Schema::dropIfExists('wallet_transactions');
        Schema::dropIfExists('reseller_earnings');
        Schema::dropIfExists('trade_application_history');
        Schema::dropIfExists('trade_applications');
        Schema::dropIfExists('product_price_tiers');
        Schema::table('order_items', function (Blueprint $table): void {
            $table->dropColumn(['reseller_base_price', 'customer_selling_price']);
        });
        Schema::table('orders', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('reseller_id');
            $table->dropColumn(['order_type', 'payment_mode', 'delivery_charge_bearer', 'idempotency_key', 'payment_verified_at']);
        });
        Schema::table('product_variations', function (Blueprint $table): void {
            $table->dropColumn(['wholesale_price', 'reseller_price', 'min_selling_price', 'max_selling_price', 'moq']);
        });
    }
};
