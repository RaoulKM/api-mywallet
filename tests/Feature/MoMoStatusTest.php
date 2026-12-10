<?php

namespace Tests\Feature;

use App\Models\MoMoOperation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Pending handling: refresh on read, approval timeout, unknown reference, rejected request. */
class MoMoStatusTest extends TestCase
{
    use MoMoFake, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake(); // no worker running, like the stuck case
    }

    private function deposit(): array
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user, ['user']);
        $id = $this->postJson('/api/v1/savings', ['name' => 'P', 'type' => 'libre'])->json('savings.id');
        $ref = $this->postJson("/api/v1/savings/$id/deposits", ['amount' => 500])->assertStatus(202)->json('data.reference');

        return [$id, $ref];
    }

    public function test_reading_a_pending_deposit_asks_momo_without_worker(): void
    {
        $this->fakeMoMo('SUCCESSFUL');
        [$id, $ref] = $this->deposit();

        $this->getJson("/api/v1/savings-transactions/$ref")->assertJsonPath('data.status', 'successful');
        $this->getJson("/api/v1/savings/$id")->assertJsonPath('data.balance', 500);
    }

    public function test_unapproved_collection_times_out_after_configured_minutes(): void
    {
        $this->fakeMoMo('PENDING');
        [, $ref] = $this->deposit();
        $this->getJson("/api/v1/savings-transactions/$ref")->assertJsonPath('data.status', 'pending');

        $this->travel(6)->minutes();
        $this->getJson("/api/v1/savings-transactions/$ref", ['X-Locale' => 'fr'])
            ->assertJsonPath('data.status', 'expired')
            ->assertJsonPath('data.failure_reason', 'APPROVAL_TIMEOUT')
            ->assertJsonPath('data.failure_message', "Le paiement n'a pas été confirmé sur le téléphone à temps. Aucun montant n'a été prélevé.");
    }

    public function test_reference_unknown_at_momo_fails_after_three_checks(): void
    {
        Http::fake([
            '*/collection/token/' => Http::response(['access_token' => 'tok']),
            '*/collection/v1_0/requesttopay' => Http::response(null, 202),
            '*/collection/v1_0/requesttopay/*' => Http::response(['code' => 'RESOURCE_NOT_FOUND'], 404),
        ]);
        [, $ref] = $this->deposit();
        foreach ([1, 2, 3] as $i) {
            $this->travel(5)->seconds();
            $r = $this->getJson("/api/v1/savings-transactions/$ref");
        }
        $r->assertJsonPath('data.status', 'failed')->assertJsonPath('data.failure_reason', 'NOT_FOUND_AT_MOMO');
    }

    public function test_rejected_request_fails_immediately_with_momo_code(): void
    {
        Http::fake([
            '*/collection/token/' => Http::response(['access_token' => 'tok']),
            '*/collection/v1_0/requesttopay' => Http::response(['code' => 'INVALID_CURRENCY', 'message' => 'Currency not supported.'], 500),
        ]);
        [, $ref] = $this->deposit();
        $this->getJson("/api/v1/savings-transactions/$ref")
            ->assertJsonPath('data.status', 'failed')->assertJsonPath('data.failure_reason', 'INVALID_CURRENCY');
    }

    public function test_bad_credentials_do_not_leave_operation_pending(): void
    {
        Http::fake(['*/collection/token/' => Http::response(['error' => 'login_failed'], 401)]);
        [, $ref] = $this->deposit();
        $this->getJson("/api/v1/savings-transactions/$ref")->assertJsonPath('data.status', 'failed')
            ->assertJsonPath('data.failure_reason', 'MOMO_AUTH_ERROR');
        $this->assertSame(0, MoMoOperation::where('status', 'PENDING')->count());
    }
}
