<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Transfer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

class AdminTest extends TestCase
{
    use MoMoFake, RefreshDatabase;

    public function test_admin_login_requires_2fa_enrolment(): void
    {
        Admin::create(['name' => 'Boss', 'email' => 'boss@mywallet.test', 'password' => 'motdepasse-solide', 'role' => 'super_admin', 'status' => 'active']);

        $r = $this->postJson('/api/v1/admin/auth/login', ['email' => 'boss@mywallet.test', 'password' => 'motdepasse-solide'])
            ->assertOk()->assertJsonPath('two_factor_setup_required', true);

        $this->postJson('/api/v1/admin/auth/two-factor', ['challenge' => $r->json('challenge'), 'code' => '000000'])->assertStatus(401);

        $code = (new Google2FA)->getCurrentOtp($r->json('secret'));
        $token = $this->postJson('/api/v1/admin/auth/two-factor', ['challenge' => $r->json('challenge'), 'code' => $code])
            ->assertOk()->json('token');

        $this->withToken($token)->getJson('/api/v1/admin/overview')->assertOk()->assertJsonStructure(['users', 'savings', 'transfers', 'alerts']);
    }

    public function test_user_token_cannot_reach_admin_api(): void
    {
        Sanctum::actingAs(User::factory()->create(), ['user']);
        $this->getJson('/api/v1/admin/overview')->assertForbidden();
    }

    public function test_admin_can_suspend_user_refund_transfer_and_update_settings(): void
    {
        Queue::fake();
        $this->fakeMoMo(disbursement: 'SUCCESSFUL');
        $admin = Admin::create(['name' => 'A', 'email' => 'a@mywallet.test', 'password' => 'xxxxxxxxxx', 'role' => 'super_admin', 'status' => 'active']);
        Sanctum::actingAs($admin, ['admin']);

        $user = User::factory()->create();
        $this->postJson("/api/v1/admin/users/{$user->id}/suspend", ['reason' => 'Fraude suspectée'])->assertOk();
        $this->assertEquals('suspended', $user->fresh()->status);

        $t = Transfer::create(['reference' => 'MW-TRF-TEST-1', 'sender_id' => $user->id, 'sender_msisdn' => $user->phone,
            'recipient_msisdn' => '237670009999', 'amount' => 1000, 'fee' => 0, 'currency' => 'EUR', 'status' => Transfer::COLLECTED]);
        $this->postJson("/api/v1/admin/transfers/{$t->reference}/refund", ['reason' => 'Demande client'])->assertOk();
        $this->assertEquals(Transfer::REFUND_PENDING, $t->fresh()->status);

        $settings = $this->putJson('/api/v1/admin/settings', ['limits' => ['transfer_max' => 250000]])->assertOk()->json('settings');
        $this->assertEquals(250000, $settings['limits.transfer_max']);

        $this->getJson('/api/v1/admin/reports/monthly?month='.now()->format('Y-m'))->assertOk()->assertJsonStructure(['transfers', 'savings', 'refunds']);
        $this->get('/api/v1/admin/reports/monthly?month='.now()->format('Y-m').'&format=pdf')->assertOk();
        $this->getJson('/api/v1/admin/momo/logs')->assertOk();
        $this->assertDatabaseHas('admin_audit_logs', ['action' => 'user.suspend']);
    }
}
