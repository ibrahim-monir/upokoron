<?php
declare(strict_types=1);
namespace Tests\Feature\Trade;

use App\Models\TradeApplication;
use App\Models\TradeInviteCode;
use App\Models\User;
use Database\Seeders\ShippingZoneSeeder;
use Database\Seeders\UnitSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Invitation-only reseller pilot: registration gate, invite codes, manual phone verification. */
class TradeInvitePilotTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(UnitSeeder::class);
        $this->seed(ShippingZoneSeeder::class);
        // Registration stays at its default: closed / invitation-only.
    }

    private function payload(array $overrides = []): array
    {
        return [
            'name' => 'Pilot Reseller', 'phone' => '01733333333',
            'email' => 'pilot@example.com', 'password' => 'secret123',
            'district' => 'Dhaka', 'address' => 'Road 1', 'terms' => true,
            ...$overrides,
        ];
    }

    public function test_registration_closed_blocks_public_apply_and_status_endpoint(): void
    {
        $this->getJson('/api/v1/shop/trade/reseller/registration-status')
            ->assertOk()
            ->assertJsonPath('data.reseller_registration_open', false)
            ->assertJsonPath('data.invitation_only', true);

        $this->postJson('/api/v1/shop/trade/reseller/apply', $this->payload())
            ->assertStatus(403)
            ->assertJsonPath('code', 'reseller_registration_invitation_only');

        // Wholesale registration is unaffected by the reseller gate.
        $this->postJson('/api/v1/shop/trade/wholesale/apply', $this->payload())->assertCreated();
    }

    public function test_invite_code_allows_once_then_reuse_revoked_and_expired_blocked(): void
    {
        $invite = TradeInviteCode::create(['code' => 'UPK-PILOT001', 'type' => 'reseller']);
        $this->postJson('/api/v1/shop/trade/reseller/apply', $this->payload(['invite_code' => 'UPK-PILOT001']))
            ->assertCreated();
        $this->assertNotNull($invite->fresh()->used_at);
        $this->assertNotNull($invite->fresh()->used_by);

        // Reuse blocked.
        $this->postJson('/api/v1/shop/trade/reseller/apply', $this->payload([
            'phone' => '01744444444', 'email' => 'two@example.com', 'invite_code' => 'UPK-PILOT001',
        ]))->assertStatus(403);

        // Revoked blocked.
        TradeInviteCode::create(['code' => 'UPK-REVOKED1', 'type' => 'reseller', 'revoked_at' => now()]);
        $this->postJson('/api/v1/shop/trade/reseller/apply', $this->payload([
            'phone' => '01755555555', 'email' => 'three@example.com', 'invite_code' => 'UPK-REVOKED1',
        ]))->assertStatus(403);

        // Expired blocked.
        TradeInviteCode::create(['code' => 'UPK-EXPIRED1', 'type' => 'reseller', 'expires_at' => now()->subDay()]);
        $this->postJson('/api/v1/shop/trade/reseller/apply', $this->payload([
            'phone' => '01766666666', 'email' => 'four@example.com', 'invite_code' => 'UPK-EXPIRED1',
        ]))->assertStatus(403);
    }

    public function test_admin_invite_code_management_and_phone_verified_toggle_permissions(): void
    {
        $invite = TradeInviteCode::create(['code' => 'UPK-PILOT002', 'type' => 'reseller']);
        $this->postJson('/api/v1/shop/trade/reseller/apply', $this->payload(['invite_code' => 'UPK-PILOT002']))
            ->assertCreated();
        $application = TradeApplication::where('type', 'reseller')->sole();

        // No trade.manage permission: cannot generate codes or verify phone.
        $this->actingAsRole('customer');
        $this->postJson('/api/v1/admin/trade/invite-codes', [])->assertForbidden();
        $this->putJson("/api/v1/admin/trade/applications/{$application->id}/phone-verified", ['verified' => true])
            ->assertForbidden();

        // Manager (trade.manage): generate, list, revoke, phone-verify.
        $manager = $this->actingAsRole('manager');
        $code = $this->postJson('/api/v1/admin/trade/invite-codes', ['count' => 2])
            ->assertCreated()->json('data.0.code');
        $this->assertNotEmpty($code);
        $this->getJson('/api/v1/admin/trade/invite-codes')->assertOk()
            ->assertJsonPath('data.0.status', 'active');
        $newId = TradeInviteCode::where('code', $code)->sole()->id;
        $this->postJson("/api/v1/admin/trade/invite-codes/{$newId}/revoke")
            ->assertOk()->assertJsonPath('data.status', 'revoked');

        $this->putJson("/api/v1/admin/trade/applications/{$application->id}/phone-verified", ['verified' => true])
            ->assertOk()
            ->assertJsonPath('data.phone_verified_by', $manager->id);
        $this->assertNotNull($application->fresh()->phone_verified_at);

        $this->putJson("/api/v1/admin/trade/applications/{$application->id}/phone-verified", ['verified' => false])
            ->assertOk()->assertJsonPath('data.phone_verified_at', null);
    }
}
