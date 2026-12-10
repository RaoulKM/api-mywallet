<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class RecipientLookupTest extends TestCase
{
    use RefreshDatabase;

    public function test_momo_account_holder_name_is_returned_for_confirmation(): void
    {
        Http::fake([
            '*/disbursement/token/' => Http::response(['access_token' => 'tok', 'expires_in' => 3600]),
            '*/disbursement/v1_0/accountholder/msisdn/237670000099/basicuserinfo' => Http::response(['given_name' => 'AWA', 'family_name' => 'NGONO', 'birthdate' => '1990-01-01']),
            '*/disbursement/v1_0/accountholder/msisdn/*' => Http::response(['code' => 'RESOURCE_NOT_FOUND'], 404),
        ]);
        $me = User::factory()->create(['phone' => '237670000001']);
        Sanctum::actingAs($me, ['user']);

        $this->getJson('/api/v1/transfers/recipient?phone=670000099')
            ->assertOk()
            ->assertJsonPath('phone', '237670000099')
            ->assertJsonPath('momo_status', 'found')
            ->assertJsonPath('name', 'Awa Ngono')
            ->assertJsonMissingPath('birthdate');

        $this->getJson('/api/v1/transfers/recipient?phone=670000098')->assertOk()->assertJsonPath('momo_status', 'not_found')->assertJsonPath('name', null);
        $this->getJson('/api/v1/transfers/recipient?phone=670000001')->assertStatus(422)->assertJsonPath('error.code', 'SELF_TRANSFER');
        $this->getJson('/api/v1/transfers/recipients/recent')->assertOk()->assertJsonPath('data', []);
    }
}
