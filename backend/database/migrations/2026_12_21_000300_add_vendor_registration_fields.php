<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up(): void {
  Schema::table('supply_vendors', function (Blueprint $table) {
   if (!Schema::hasColumn('supply_vendors','status')) $table->string('status')->default('approved');
   if (!Schema::hasColumn('supply_vendors','profile_image')) $table->string('profile_image')->nullable();
   if (!Schema::hasColumn('supply_vendors','pin_reset_requested_at')) $table->timestamp('pin_reset_requested_at')->nullable();
  });
 }
 public function down(): void {
  Schema::table('supply_vendors', function (Blueprint $table) {
   $table->dropColumn(['status','profile_image','pin_reset_requested_at']);
  });
 }
};
