<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
return new class extends Migration {
 public function up(): void {
  if (Schema::hasTable('supply_vendors') && !Schema::hasColumn('supply_vendors','user_id')) {
   Schema::table('supply_vendors', function (Blueprint $table) {
    $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
   });
  }
  // Vendor role: no permissions, no admin access.
  if (Schema::hasTable('roles')) {
   DB::table('roles')->updateOrInsert(
    ['name' => 'vendor', 'guard_name' => 'web'],
    ['updated_at' => now(), 'created_at' => now()]
   );
  }
  // Backfill: link each supply vendor to a main user with vendor role.
  if (Schema::hasTable('supply_vendors') && Schema::hasTable('users')) {
   $roleId = Schema::hasTable('roles') ? DB::table('roles')->where('name','vendor')->where('guard_name','web')->value('id') : null;
   foreach (DB::table('supply_vendors')->get() as $v) {
    $userId = $v->user_id ?? null;
    if (!$userId) {
     $userId = DB::table('users')->where('phone', $v->mobile)->value('id');
    }
    if (!$userId) {
     $userId = DB::table('users')->insertGetId([
      'name' => $v->owner_name ?: $v->shop_name,
      'phone' => $v->mobile,
      'password' => Hash::make(Str::random(40)),
      'is_active' => (bool) $v->is_active,
      'created_at' => now(), 'updated_at' => now(),
     ]);
    }
    DB::table('supply_vendors')->where('id', $v->id)->update(['user_id' => $userId]);
    if ($roleId && Schema::hasTable('model_has_roles')) {
     DB::table('model_has_roles')->updateOrInsert(
      ['role_id' => $roleId, 'model_type' => 'App\\Models\\User', 'model_id' => $userId], []
     );
    }
   }
  }
 }
 public function down(): void {
  if (Schema::hasColumn('supply_vendors','user_id')) {
   Schema::table('supply_vendors', function (Blueprint $table) {
    $table->dropConstrainedForeignId('user_id');
   });
  }
 }
};
