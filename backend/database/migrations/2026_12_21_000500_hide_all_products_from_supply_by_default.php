<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up(): void {
  // Monir 21 Dec 2026: by default every product stays hidden from vendors.
  // He manually enables each product (Show in Supply toggle / quick-edit /
  // bulk enable) and sets its vendor price before vendors can see or order it.
  if (Schema::hasColumn('product_variations','supply_visible')) {
   Schema::table('product_variations', function (Blueprint $table) {
    $table->boolean('supply_visible')->default(false)->change();
   });
   DB::table('product_variations')->update(['supply_visible'=>false]);
  }
  // Deactivate the synced supply catalogue rows too, so guest/vendor/API
  // show nothing immediately, without waiting for the next catalogue sync.
  if (Schema::hasTable('supply_products')) {
   DB::table('supply_products')->update(['is_active'=>false]);
  }
 }
 public function down(): void {
  // Restore the old column default only; do not silently re-show products
  // Monir chose to keep hidden.
  if (Schema::hasColumn('product_variations','supply_visible')) {
   Schema::table('product_variations', function (Blueprint $table) {
    $table->boolean('supply_visible')->default(true)->change();
   });
  }
 }
};
