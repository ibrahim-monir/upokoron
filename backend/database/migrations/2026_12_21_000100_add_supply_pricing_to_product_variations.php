<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up(): void {
  Schema::table('product_variations', function (Blueprint $table) {
   if (!Schema::hasColumn('product_variations','cost_price')) $table->decimal('cost_price',15,2)->nullable();
   if (!Schema::hasColumn('product_variations','supply_price')) $table->decimal('supply_price',15,2)->nullable();
   if (!Schema::hasColumn('product_variations','supply_visible')) $table->boolean('supply_visible')->default(true);
  });
  // Single source for vendor price: carry any bulk price already set in
  // Supply admin into the variation so sync never overwrites it.
  if (Schema::hasTable('supply_products')) {
   DB::statement('UPDATE product_variations v JOIN supply_products sp ON sp.product_variation_id=v.id SET v.supply_price=sp.bulk_price WHERE sp.bulk_price>0 AND v.supply_price IS NULL');
  }
 }
 public function down(): void {
  Schema::table('product_variations', function (Blueprint $table) {
   $table->dropColumn(['cost_price','supply_price','supply_visible']);
  });
 }
};
