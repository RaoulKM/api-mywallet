<?php

namespace Tests\Feature;

use App\Models\MoMoOperation;
use App\Models\Transfer;
use App\Models\User;
use App\Services\MoMo\MoMoOperationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class TransferTest extends TestCase
{
    use MoMoFake, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
    }

    /** Simule plusieurs passages du polling. */
    private function pollUntilSettled(int $rounds = 10): void
    {
        for ($i = 0; $i < $rounds; $i++) {
            $pending = MoMoOperation::where('status', 'PENDING')->get();
            if ($pending->isEmpty()) {
                return;
            }
            foreach ($pending as $op) {
                app(MoMoOperationService::class)->refresh($op);
            }
        }
    }

    private function send(User $sender, string $to, float $amount = 1000): string
    {
        Sanctum::actingAs($sender, ['user']);

        return $this->postJson('/api/v1/transfers', ['recipient_phone' => $to, 'amount' => $amount, 'pin' => '1234'])
            ->assertStatus(202)->json('data.reference');
    }

    public function test_successful_transfer_collects_then_disburses_automatically(): void
    {
        $this->fakeMoMo('SUCCESSFUL', 'SUCCESSFUL');
        $alice = User::factory()->create();
        $bob = User::factory()->create();

        $ref = $this->send($alice, $bob->phone);
        $this->pollUntilSettled();

        $t = Transfer::where('reference', $ref)->first();
        $this->assertEquals(Transfer::SUCCESSFUL, $t->status);
        $this->assertEquals($bob->id, $t->recipient_id);
        $this->assertEquals(1, $t->disbursement_attempts);
        $this->assertEquals(2, $t->momoOperations()->count());

        Sanctum::actingAs($bob, ['user']);
        $this->getJson('/api/v1/history?type=transfer_in')->assertJsonPath('meta.total', 1);
    }

    public function test_payer_refusal_marks_transfer_failed_without_disbursement(): void
    {
        $this->fakeMoMo('FAILED');
        $ref = $this->send(User::factory()->create(), '237670009999');
        $this->pollUntilSettled();

        $t = Transfer::where('reference', $ref)->first();
        $this->assertEquals(Transfer::FAILED, $t->status);
        $this->assertEquals(0, $t->momoOperations()->where('product', 'disbursement')->count());
    }

    public function test_disbursement_retried_three_times_then_sender_refunded(): void
    {
        // 3 versements échouent, le 4e appel disbursement (remboursement) réussit
        $this->fakeMoMo('SUCCESSFUL', ['FAILED', 'FAILED', 'FAILED', 'SUCCESSFUL']);
        $ref = $this->send(User::factory()->create(), '237670009999', 2000);
        $this->pollUntilSettled();

        $t = Transfer::where('reference', $ref)->first();
        $this->assertEquals(3, $t->disbursement_attempts);
        $this->assertEquals(Transfer::REFUNDED, $t->status);
        $this->assertDatabaseHas('refunds', ['transfer_id' => $t->id, 'status' => 'successful', 'amount' => 2000]);
    }

    public function test_limits_and_self_transfer_are_enforced(): void
    {
        $this->fakeMoMo();
        $alice = User::factory()->create();
        Sanctum::actingAs($alice, ['user']);
        $this->postJson('/api/v1/transfers', ['recipient_phone' => $alice->phone, 'amount' => 1000, 'pin' => '1234'])->assertJsonPath('error.code', 'SELF_TRANSFER');
        $this->postJson('/api/v1/transfers', ['recipient_phone' => '237670009999', 'amount' => 99999999, 'pin' => '1234'])->assertJsonPath('error.code', 'AMOUNT_OUT_OF_LIMITS');
        $this->postJson('/api/v1/transfers', ['recipient_phone' => '237670009999', 'amount' => 1000, 'pin' => '0000'])->assertJsonPath('error.code', 'INVALID_PIN');
    }

    public function test_callback_triggers_status_check(): void
    {
        $this->fakeMoMo('SUCCESSFUL', 'SUCCESSFUL');
        $ref = $this->send(User::factory()->create(), '237670009999');
        $op = MoMoOperation::where('external_id', $ref)->first();

        $this->putJson("/api/v1/momo/callback/{$op->reference_id}", ['status' => 'SUCCESSFUL'])->assertOk();

        $this->assertEquals('SUCCESSFUL', $op->fresh()->status);
        $this->assertEquals(Transfer::DISBURSING, Transfer::where('reference', $ref)->value('status'));
    }

    public function test_receipt_and_statement_downloads(): void
    {
        $this->fakeMoMo();
        $alice = User::factory()->create();
        $ref = $this->send($alice, '237670009999');
        $this->pollUntilSettled();

        $this->get("/api/v1/receipts/$ref")->assertOk()->assertHeader('content-type', 'application/pdf');
        $csv = $this->get('/api/v1/statements?from='.today()->toDateString().'&to='.today()->toDateString().'&format=csv')->assertOk();
        $this->assertStringContainsString($ref, $csv->streamedContent());
        $this->get('/api/v1/statements?from='.today()->toDateString().'&to='.today()->toDateString())->assertOk()->assertHeader('content-type', 'application/pdf');
    }
}
