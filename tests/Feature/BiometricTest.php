<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class BiometricTest extends TestCase
{
    use MoMoFake, RefreshDatabase;

    private function enroll(User $user): string
    {
        Sanctum::actingAs($user, ['user']);

        return $this->postJson('/api/v1/me/biometric', ['pin' => '1234', 'device_id' => 'dev-1', 'device_name' => 'Tecno'])
            ->assertCreated()->json('secret');
    }

    public function test_enable_requires_the_pin(): void
    {
        Sanctum::actingAs(User::factory()->create(), ['user']);
        $this->postJson('/api/v1/me/biometric', ['pin' => '0000', 'device_id' => 'dev-1'])->assertJsonPath('error.code', 'INVALID_PIN');
    }

    public function test_login_with_fingerprint_rotates_the_secret(): void
    {
        $user = User::factory()->create(['phone' => '237670000020']);
        $secret = $this->enroll($user);
        $this->assertSame(64, strlen($secret));

        $r = $this->postJson('/api/v1/auth/biometric/login', ['phone' => '670000020', 'device_id' => 'dev-1', 'secret' => $secret])
            ->assertOk()->assertJsonStructure(['token', 'user', 'secret']);
        $next = $r->json('secret');
        $this->assertNotSame($secret, $next);

        // the old secret no longer works
        $this->postJson('/api/v1/auth/biometric/login', ['phone' => '670000020', 'device_id' => 'dev-1', 'secret' => $secret])
            ->assertStatus(401)->assertJsonPath('error.code', 'BIOMETRIC_INVALID');
        $this->postJson('/api/v1/auth/biometric/login', ['phone' => '670000020', 'device_id' => 'dev-1', 'secret' => $next])->assertOk();
    }

    public function test_disable_and_list(): void
    {
        $user = User::factory()->create();
        $secret = $this->enroll($user);
        $this->getJson('/api/v1/me/biometric')->assertJsonCount(1, 'data')->assertJsonPath('data.0.device_id', 'dev-1');
        $this->deleteJson('/api/v1/me/biometric/dev-1')->assertOk();
        $this->postJson('/api/v1/auth/biometric/login', ['phone' => $user->phone, 'device_id' => 'dev-1', 'secret' => $secret])->assertStatus(401);
    }

    public function test_transfer_can_be_confirmed_with_fingerprint(): void
    {
        Queue::fake();
        $this->fakeMoMo();
        $user = User::factory()->create();
        $secret = $this->enroll($user);

        $this->postJson('/api/v1/transfers', ['recipient_phone' => '237670009999', 'amount' => 1000, 'device_id' => 'dev-1', 'biometric_secret' => str_repeat('a', 64)])
            ->assertJsonPath('error.code', 'BIOMETRIC_INVALID');
        $this->postJson('/api/v1/transfers', ['recipient_phone' => '237670009999', 'amount' => 1000, 'device_id' => 'dev-1', 'biometric_secret' => $secret])
            ->assertStatus(202);
        $this->postJson('/api/v1/transfers', ['recipient_phone' => '237670009999', 'amount' => 1000])->assertStatus(422);
    }

    public function test_pin_reset_removes_fingerprint_devices(): void
    {
        $user = User::factory()->create(['phone' => '237670000021', 'birth_date' => '1990-05-05']);
        $this->enroll($user);
        $code = $this->postJson('/api/v1/auth/otp/request', ['phone' => '237670000021', 'purpose' => 'pin_reset'])->json('dev_code');
        $token = $this->postJson('/api/v1/auth/otp/verify', ['phone' => '237670000021', 'purpose' => 'pin_reset', 'code' => $code])->json('verification_token');
        $this->postJson('/api/v1/auth/pin/reset', ['verification_token' => $token, 'birth_date' => '1990-05-05', 'pin' => '9999', 'pin_confirmation' => '9999'])->assertOk();

        $this->assertSame(0, $user->biometricDevices()->count());
    }
}
