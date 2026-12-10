<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class LocalizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_errors_are_in_english_by_default(): void
    {
        $this->postJson('/api/v1/auth/login', ['phone' => '237670000000', 'pin' => '1234'])
            ->assertStatus(401)
            ->assertHeader('Content-Language', 'en')
            ->assertExactJson(['success' => false, 'error' => [
                'code' => 'INVALID_CREDENTIALS', 'message' => 'Incorrect phone number or PIN.', 'status' => 401,
            ]]);
    }

    public function test_errors_follow_accept_language_and_x_locale(): void
    {
        $this->postJson('/api/v1/auth/login', ['phone' => '237670000000', 'pin' => '1234'], ['Accept-Language' => 'fr-FR,fr;q=0.9'])
            ->assertJsonPath('error.message', 'Numéro ou PIN incorrect.')->assertHeader('Content-Language', 'fr');

        $this->postJson('/api/v1/auth/login', ['phone' => '237670000000', 'pin' => '1234'], ['X-Locale' => 'fr'])
            ->assertJsonPath('error.message', 'Numéro ou PIN incorrect.');
    }

    public function test_validation_errors_are_translated_with_field_details(): void
    {
        $this->postJson('/api/v1/auth/login', [], ['X-Locale' => 'fr'])
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'VALIDATION_ERROR')
            ->assertJsonPath('error.message', 'Certains champs sont invalides.')
            ->assertJsonPath('error.details.fields.phone.0', 'Le champ téléphone est obligatoire.');

        $this->postJson('/api/v1/auth/login', [])
            ->assertJsonPath('error.details.fields.phone.0', 'The phone field is required.');
    }

    public function test_generic_errors_use_the_catalogue(): void
    {
        $this->getJson('/api/v1/me')->assertStatus(401)->assertJsonPath('error.code', 'UNAUTHENTICATED');
        $this->getJson('/api/v1/nope', ['X-Locale' => 'fr'])->assertStatus(404)
            ->assertJsonPath('error.message', 'La ressource demandée est introuvable.');
    }

    public function test_user_saved_language_is_used(): void
    {
        $user = User::factory()->create(['locale' => 'fr']);
        Sanctum::actingAs($user, ['user']);
        $acc = $user->savingsAccounts()->create(['name' => 'B', 'type' => 'bloquee', 'currency' => 'EUR', 'balance' => 10, 'unlock_date' => '2030-01-01']);

        $this->postJson("/api/v1/savings/{$acc->uuid}/withdrawals", ['amount' => 5, 'pin' => '1234'])
            ->assertJsonPath('error.message', 'Épargne bloquée jusqu\'au 2030-01-01.');
        $this->getJson('/api/v1/savings')->assertJsonPath('data.0.type_label', 'Bloquée');
    }

    public function test_every_error_has_status_and_both_languages(): void
    {
        foreach (config('errors') as $code => $e) {
            $this->assertIsInt($e['status'], $code);
            $this->assertNotEmpty($e['en'], $code);
            $this->assertNotEmpty($e['fr'], $code);
        }
    }
}
