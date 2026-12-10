<?php

namespace Tests\Feature;

use App\Models\MoMoOperation;
use App\Models\SavingsAccount;
use App\Models\User;
use App\Services\MoMo\MoMoOperationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class SavingsTest extends TestCase
{
    use MoMoFake, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
    }

    private function pollAll(): void
    {
        foreach (MoMoOperation::where('status', 'PENDING')->get() as $op) {
            app(MoMoOperationService::class)->refresh($op);
        }
    }

    public function test_deposit_credits_balance_when_momo_successful(): void
    {
        $this->fakeMoMo('SUCCESSFUL');
        $user = User::factory()->create();
        Sanctum::actingAs($user, ['user']);

        $id = $this->postJson('/api/v1/savings', ['name' => 'Projet', 'type' => 'libre', 'goal_amount' => 1000])->assertCreated()->json('savings.id');
        $this->postJson("/api/v1/savings/$id/deposits", ['amount' => 500])->assertStatus(202)->assertJsonPath('data.status', 'pending');

        $this->pollAll();

        $this->getJson("/api/v1/savings/$id")->assertJsonPath('data.balance', 500)->assertJsonPath('data.progress_percent', 50);
        $this->assertDatabaseHas('momo_api_logs', ['endpoint' => '/collection/v1_0/requesttopay']);
    }

    public function test_failed_deposit_does_not_credit(): void
    {
        $this->fakeMoMo('FAILED');
        $user = User::factory()->create();
        Sanctum::actingAs($user, ['user']);
        $id = $this->postJson('/api/v1/savings', ['name' => 'X', 'type' => 'libre'])->json('savings.id');
        $this->postJson("/api/v1/savings/$id/deposits", ['amount' => 500]);
        $this->pollAll();
        $this->getJson("/api/v1/savings/$id")->assertJsonPath('data.balance', 0);
    }

    public function test_locked_savings_cannot_be_withdrawn_before_date(): void
    {
        $this->fakeMoMo();
        $user = User::factory()->create();
        Sanctum::actingAs($user, ['user']);
        $acc = $user->savingsAccounts()->create(['name' => 'Bloquée', 'type' => 'bloquee', 'currency' => 'EUR', 'balance' => 1000, 'unlock_date' => now()->addMonth()]);

        $this->postJson("/api/v1/savings/{$acc->uuid}/withdrawals", ['amount' => 100, 'pin' => '1234'])
            ->assertStatus(423)->assertJsonPath('error.code', 'SAVINGS_LOCKED');
    }

    public function test_withdrawal_is_refunded_to_savings_if_disbursement_fails(): void
    {
        $this->fakeMoMo(disbursement: 'FAILED');
        $user = User::factory()->create();
        Sanctum::actingAs($user, ['user']);
        $acc = $user->savingsAccounts()->create(['name' => 'Libre', 'type' => 'libre', 'currency' => 'EUR', 'balance' => 1000]);

        $this->postJson("/api/v1/savings/{$acc->uuid}/withdrawals", ['amount' => 300, 'pin' => '1234'])->assertStatus(202);
        $this->assertEquals(700, (float) $acc->fresh()->balance); // réservé
        $this->pollAll();
        $this->assertEquals(1000, (float) $acc->fresh()->balance); // recrédité
    }

    public function test_withdrawal_blocked_24h_after_pin_reset(): void
    {
        $this->fakeMoMo();
        $user = User::factory()->create();
        $user->forceFill(['sensitive_ops_locked_until' => now()->addHours(20)])->save();
        Sanctum::actingAs($user, ['user']);
        $acc = $user->savingsAccounts()->create(['name' => 'Libre', 'type' => 'libre', 'currency' => 'EUR', 'balance' => 1000]);

        $this->postJson("/api/v1/savings/{$acc->uuid}/withdrawals", ['amount' => 100, 'pin' => '1234'])
            ->assertJsonPath('error.code', 'ACCOUNT_SECURITY_LOCK');
    }

    public function test_auto_deposit_command_launches_due_deposits(): void
    {
        $this->fakeMoMo();
        $user = User::factory()->create();
        $acc = $user->savingsAccounts()->create(['name' => 'Auto', 'type' => 'libre', 'currency' => 'EUR',
            'auto_deposit_enabled' => true, 'auto_deposit_amount' => 200, 'auto_deposit_day' => 5, 'next_auto_deposit_on' => today()]);

        $this->artisan('savings:auto-deposits')->assertSuccessful();

        $this->assertDatabaseHas('savings_transactions', ['savings_account_id' => $acc->id, 'is_auto' => true, 'amount' => 200]);
        $this->assertTrue($acc->fresh()->next_auto_deposit_on->isFuture());
    }
}
