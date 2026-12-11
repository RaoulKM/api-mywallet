<?php

namespace Tests\Feature;

use App\Support\Phone;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MtnOnlyTest extends TestCase
{
    use RefreshDatabase;

    public function test_mtn_prefixes(): void
    {
        foreach (['237670000001', '237650123456', '237654123456', '237680123456', '237683123456'] as $n) {
            $this->assertTrue(Phone::isMtn($n), $n);
        }
        foreach (['237690123456', '237655123456', '237659123456', '237660123456', '237620123456', '46733123450'] as $n) {
            $this->assertFalse(Phone::isMtn($n), $n);
        }
    }

    public function test_signup_with_orange_number_is_refused_in_both_languages(): void
    {
        $this->postJson('/api/v1/auth/otp/request?lang=fr', ['phone' => '699123456', 'purpose' => 'signup'])
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'OPERATOR_NOT_SUPPORTED')
            ->assertJsonPath('error.message', "Opérateur non pris en charge pour l'instant. MyWallet fonctionne uniquement avec les numéros MTN Mobile Money.");

        $this->postJson('/api/v1/auth/otp/request', ['phone' => '655123456', 'purpose' => 'signup'])
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'OPERATOR_NOT_SUPPORTED');
    }

    public function test_check_can_be_disabled(): void
    {
        config(['mywallet.phone.mtn_only' => false]);
        $this->assertTrue(Phone::isMtn('237699123456'));
    }
}
