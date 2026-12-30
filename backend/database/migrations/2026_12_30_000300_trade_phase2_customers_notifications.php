<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 2 wholesale/reseller backend: reseller customer book, in-app trade
 * notifications, courier tracking on orders, per-variation reseller
 * availability and internal application notes. Additive only; retail flows
 * are untouched (every new column is nullable or defaults to today's
 * behaviour).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('reseller_customers')) {
            Schema::create('reseller_customers', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('reseller_id')->constrained('users')->cascadeOnDelete();
                $table->string('name', 120);
                $table->string('phone', 20);
                $table->string('district', 120)->nullable();
                $table->string('thana', 120)->nullable(); // thana / upazila
                $table->string('address', 500)->nullable();
                $table->text('notes')->nullable();
                $table->timestamps();
                $table->index(['reseller_id', 'phone']);
            });
        }

        if (! Schema::hasTable('trade_notifications')) {
            Schema::create('trade_notifications', function (Blueprint $table): void {
                $table->id();
                $table->string('recipient_type', 20)->index(); // user | admin
                $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete();
                $table->string('type', 60)->index();
                $table->string('title');
                $table->text('body')->nullable();
                $table->json('data')->nullable();
                $table->timestamp('read_at')->nullable();
                $table->timestamps();
                $table->index(['recipient_type', 'user_id', 'read_at'], 'trade_notifications_inbox_idx');
            });
        }

        Schema::table('orders', function (Blueprint $table): void {
            if (! Schema::hasColumn('orders', 'reseller_customer_id')) {
                $table->foreignId('reseller_customer_id')->nullable()
                    ->constrained('reseller_customers')->nullOnDelete();
            }
            if (! Schema::hasColumn('orders', 'courier_name')) {
                $table->string('courier_name', 120)->nullable();
            }
            if (! Schema::hasColumn('orders', 'tracking_id')) {
                $table->string('tracking_id', 120)->nullable();
            }
        });

        Schema::table('product_variations', function (Blueprint $table): void {
            if (! Schema::hasColumn('product_variations', 'reseller_available')) {
                $table->boolean('reseller_available')->default(true);
            }
        });

        Schema::table('trade_applications', function (Blueprint $table): void {
            if (! Schema::hasColumn('trade_applications', 'internal_notes')) {
                $table->text('internal_notes')->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('trade_applications', function (Blueprint $table): void {
            if (Schema::hasColumn('trade_applications', 'internal_notes')) {
                $table->dropColumn('internal_notes');
            }
        });
        Schema::table('product_variations', function (Blueprint $table): void {
            if (Schema::hasColumn('product_variations', 'reseller_available')) {
                $table->dropColumn('reseller_available');
            }
        });
        Schema::table('orders', function (Blueprint $table): void {
            if (Schema::hasColumn('orders', 'reseller_customer_id')) {
                $table->dropConstrainedForeignId('reseller_customer_id');
            }
            foreach (['courier_name', 'tracking_id'] as $column) {
                if (Schema::hasColumn('orders', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
        Schema::dropIfExists('trade_notifications');
        Schema::dropIfExists('reseller_customers');
    }
};
