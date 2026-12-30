<?php
declare(strict_types=1);
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Invitation-only reseller pilot: invite codes + manual phone verification. */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('trade_invite_codes')) {
            Schema::create('trade_invite_codes', function (Blueprint $table): void {
                $table->id();
                $table->string('code', 32)->unique();
                $table->string('type', 20)->default('reseller')->index();
                $table->foreignId('used_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('used_at')->nullable();
                $table->timestamp('expires_at')->nullable();
                $table->timestamp('revoked_at')->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
            });
        }
        Schema::table('trade_applications', function (Blueprint $table): void {
            if (! Schema::hasColumn('trade_applications', 'phone_verified_at')) {
                $table->timestamp('phone_verified_at')->nullable();
            }
            if (! Schema::hasColumn('trade_applications', 'phone_verified_by')) {
                $table->foreignId('phone_verified_by')->nullable()->constrained('users')->nullOnDelete();
            }
        });
    }
    public function down(): void
    {
        Schema::table('trade_applications', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('phone_verified_by');
            $table->dropColumn('phone_verified_at');
        });
        Schema::dropIfExists('trade_invite_codes');
    }
};
