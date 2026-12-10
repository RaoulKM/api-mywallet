<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Transfer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class AdminTest extends TestCase
{
    use MoMoFake, RefreshDatabase;

    public function test_admin_login_sends_email_code_then_trusts_device(): void
    {
        Mail::fake();
        Admin::create(['name' => 'Boss', 'email' => 'boss@mywallet.test', 'password' => 'motdepasse-solide', 'role' => 'super_admin', 'status' => 'active']);
        $creds = ['email' => 'boss@mywallet.test', 'password' => 'motdepasse-solide'];

        $r = $this->postJson('/api/v1/admin/auth/login', $creds)
            ->assertOk()->assertJsonPath('verification_required', true)->assertJsonPath('email_hint', 'bo••@mywallet.test');

        $this->postJson('/api/v1/admin/auth/verify', ['challenge' => $r->json('challenge'), 'code' => '000000'])->assertStatus(401);

        $ok = $this->postJson('/api/v1/admin/auth/verify', ['challenge' => $r->json('challenge'), 'code' => $r->json('dev_code'), 'trust_device' => true])
            ->assertOk()->assertJsonStructure(['token', 'admin', 'device_token']);
        $this->withToken($ok->json('token'))->getJson('/api/v1/admin/overview')->assertOk()->assertJsonStructure(['users', 'savings', 'transfers', 'alerts']);

        // trusted device: no code next time
        $this->app['auth']->forgetGuards();
        $this->postJson('/api/v1/admin/auth/login', $creds, ['X-Admin-Device' => $ok->json('device_token')])
            ->assertOk()->assertJsonStructure(['token'])->assertJsonMissingPath('challenge');
    }

    public function test_admin_password_reset_by_email_link(): void
    {
        Mail::fake();
        Admin::create(['name' => 'Boss', 'email' => 'boss@mywallet.test', 'password' => 'ancien-mot-de-passe', 'role' => 'admin', 'status' => 'active']);

        $this->postJson('/api/v1/admin/auth/password/forgot', ['email' => 'nobody@mywallet.test'])->assertOk()->assertJsonMissingPath('dev_token');
        $token = $this->postJson('/api/v1/admin/auth/password/forgot', ['email' => 'boss@mywallet.test'])->assertOk()->json('dev_token');

        $this->postJson('/api/v1/admin/auth/password/reset', ['email' => 'boss@mywallet.test', 'token' => 'wrong', 'password' => 'nouveau-mot-de-passe', 'password_confirmation' => 'nouveau-mot-de-passe'])
            ->assertStatus(422)->assertJsonPath('error.code', 'RESET_TOKEN_INVALID');
        $this->postJson('/api/v1/admin/auth/password/reset', ['email' => 'boss@mywallet.test', 'token' => $token, 'password' => 'nouveau-mot-de-passe', 'password_confirmation' => 'nouveau-mot-de-passe'])
            ->assertOk();

        $this->postJson('/api/v1/admin/auth/login', ['email' => 'boss@mywallet.test', 'password' => 'ancien-mot-de-passe'])->assertStatus(401);
        $this->postJson('/api/v1/admin/auth/login', ['email' => 'boss@mywallet.test', 'password' => 'nouveau-mot-de-passe'])->assertOk()->assertJsonPath('verification_required', true);
        // single use
        $this->postJson('/api/v1/admin/auth/password/reset', ['email' => 'boss@mywallet.test', 'token' => $token, 'password' => 'encore-un-autre', 'password_confirmation' => 'encore-un-autre'])->assertStatus(422);
    }

    public function test_support_role_is_read_only_and_audit_can_be_filtered(): void
    {
        $support = Admin::create(['name' => 'S', 'email' => 's@mywallet.test', 'password' => 'xxxxxxxxxx', 'role' => 'support', 'status' => 'active']);
        Sanctum::actingAs($support, ['admin']);
        $user = User::factory()->create();

        $this->getJson("/api/v1/admin/users/{$user->id}")->assertOk();
        $this->postJson("/api/v1/admin/users/{$user->id}/suspend", ['reason' => 'test'])
            ->assertStatus(403)->assertJsonPath('error.code', 'FORBIDDEN');
        $this->assertSame('active', $user->fresh()->status);

        $this->getJson('/api/v1/admin/audit?action=settings.update&per_page=5')->assertOk()->assertJsonPath('per_page', 5);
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
