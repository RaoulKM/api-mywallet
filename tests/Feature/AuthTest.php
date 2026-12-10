<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_signup_with_otp_then_login(): void
    {
        $r = $this->postJson('/api/v1/auth/otp/request', ['phone' => '670 11 22 33', 'purpose' => 'signup'])->assertOk();
        $code = $r->json('dev_code');

        $token = $this->postJson('/api/v1/auth/otp/verify', ['phone' => '237670112233', 'purpose' => 'signup', 'code' => $code])
            ->assertOk()->json('verification_token');

        $this->postJson('/api/v1/auth/register', [
            'verification_token' => $token, 'first_name' => 'Raoul', 'last_name' => 'K',
            'birth_date' => '1990-01-01', 'pin' => '2580', 'pin_confirmation' => '2580',
        ])->assertCreated()->assertJsonPath('user.phone', '237670112233');

        $this->postJson('/api/v1/auth/login', ['phone' => '+237 670112233', 'pin' => '2580'])->assertOk()->assertJsonStructure(['token']);
        $this->postJson('/api/v1/auth/login', ['phone' => '237670112233', 'pin' => '0000'])->assertStatus(401);
    }

    public function test_wrong_otp_is_rejected(): void
    {
        $this->postJson('/api/v1/auth/otp/request', ['phone' => '237670112233', 'purpose' => 'signup'])->assertOk();
        $this->postJson('/api/v1/auth/otp/verify', ['phone' => '237670112233', 'purpose' => 'signup', 'code' => '000000'])
            ->assertStatus(422)->assertJsonPath('error.code', 'OTP_INVALID');
    }

    public function test_pin_reset_checks_identity_and_locks_sensitive_ops_24h(): void
    {
        $user = User::factory()->create(['phone' => '237670000009', 'birth_date' => '1990-05-05']);
        $code = $this->postJson('/api/v1/auth/otp/request', ['phone' => '237670000009', 'purpose' => 'pin_reset'])->json('dev_code');
        $token = $this->postJson('/api/v1/auth/otp/verify', ['phone' => '237670000009', 'purpose' => 'pin_reset', 'code' => $code])->json('verification_token');

        $this->postJson('/api/v1/auth/pin/reset', ['verification_token' => $token, 'birth_date' => '1991-01-01', 'pin' => '9999', 'pin_confirmation' => '9999'])
            ->assertJsonPath('error.code', 'IDENTITY_MISMATCH');
        $this->postJson('/api/v1/auth/pin/reset', ['verification_token' => $token, 'birth_date' => '1990-05-05', 'pin' => '9999', 'pin_confirmation' => '9999'])
            ->assertOk();

        $this->assertTrue($user->fresh()->sensitiveOpsLocked());
        $this->assertTrue($user->fresh()->checkPin('9999'));
    }

    public function test_pin_locks_after_five_failures(): void
    {
        User::factory()->create(['phone' => '237670000010']);
        foreach (range(1, 5) as $i) {
            $this->postJson('/api/v1/auth/login', ['phone' => '237670000010', 'pin' => '0000']);
        }
        $this->postJson('/api/v1/auth/login', ['phone' => '237670000010', 'pin' => '1234'])->assertStatus(423);
    }

    public function test_pin_reveals_balance_and_locks_after_failures(): void
    {
        $user = \App\Models\User::factory()->create(['pin' => '2580']);
        \Laravel\Sanctum\Sanctum::actingAs($user, ['user']);

        $this->postJson('/api/v1/me/pin/verify', ['pin' => '2580'])->assertOk()->assertJsonPath('verified', true);
        $this->postJson('/api/v1/me/pin/verify', ['pin' => '1111'])->assertStatus(422)->assertJsonPath('error.details.attempts_left', 4);
        foreach (range(1, 4) as $i) {
            $this->postJson('/api/v1/me/pin/verify', ['pin' => '1111']);
        }
        $this->postJson('/api/v1/me/pin/verify', ['pin' => '2580'])->assertStatus(423)->assertJsonPath('error.code', 'PIN_LOCKED');
    }
}
