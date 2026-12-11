<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SmsCodeTest extends TestCase
{
    use RefreshDatabase;

    public function test_sms_off_uses_the_default_code_and_sends_nothing(): void
    {
        config(['mywallet.sms.enabled' => false, 'mywallet.sms.default_code' => '123456']);
        Http::fake();

        $this->postJson('/api/v1/auth/otp/request', ['phone' => '237670000021', 'purpose' => 'signup'])->assertOk();
        Http::assertNothingSent();

        $this->postJson('/api/v1/auth/otp/verify', ['phone' => '237670000021', 'purpose' => 'signup', 'code' => '123456'])
            ->assertOk()->assertJsonStructure(['verification_token']);
    }

    public function test_sms_on_sends_a_random_code_through_the_gateway(): void
    {
        config([
            'mywallet.sms.enabled' => true,
            'mywallet.sms.http.url' => 'https://sms.example.test/send',
            'mywallet.sms.http.token' => 'test-token',
        ]);
        Http::fake(['sms.example.test/*' => Http::response(['ok' => true])]);

        $code = $this->postJson('/api/v1/auth/otp/request', ['phone' => '237670000022', 'purpose' => 'signup'])
            ->assertOk()->json('dev_code');

        Http::assertSent(fn ($req) => $req->url() === 'https://sms.example.test/send'
            && $req['to'] === '+237670000022'
            && str_contains($req['message'], $code)
            && $req->hasHeader('Authorization', 'Bearer test-token'));

        $this->postJson('/api/v1/auth/otp/verify', ['phone' => '237670000022', 'purpose' => 'signup', 'code' => $code])->assertOk();
    }

    public function test_gateway_failure_returns_a_clear_error(): void
    {
        config([
            'mywallet.sms.enabled' => true,
            'mywallet.sms.http.url' => 'https://sms.example.test/send',
            'mywallet.sms.http.token' => 'test-token',
        ]);
        Http::fake(['sms.example.test/*' => Http::response(['error' => 'down'], 500)]);

        $this->postJson('/api/v1/auth/otp/request', ['phone' => '237670000023', 'purpose' => 'signup'])
            ->assertStatus(503)->assertJsonPath('error.code', 'SMS_SEND_FAILED');
    }
}
