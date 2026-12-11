<?php

namespace Tests\Feature;

use App\Models\MoMoOperation;
use App\Models\SavingsAccount;
use App\Models\User;
use App\Services\MoMo\MoMoOperationService;
use App\Services\Notifier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class NotificationsTest extends TestCase
{
    use MoMoFake, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
    }

    private function settle(): void
    {
        for ($i = 0; $i < 10; $i++) {
            $pending = MoMoOperation::where('status', 'PENDING')->get();
            if ($pending->isEmpty()) {
                return;
            }
            foreach ($pending as $op) {
                app(MoMoOperationService::class)->refresh($op);
            }
        }
    }

    public function test_successful_transfer_notifies_sender_and_recipient(): void
    {
        $this->fakeMoMo('SUCCESSFUL', 'SUCCESSFUL');
        $alice = User::factory()->create(['first_name' => 'Alice', 'last_name' => 'A', 'locale' => 'fr']);
        $bob = User::factory()->create(['first_name' => 'Marie', 'last_name' => 'Ngono']);

        Sanctum::actingAs($alice, ['user']);
        $this->postJson('/api/v1/transfers', ['recipient_phone' => $bob->phone, 'amount' => 25000, 'pin' => '1234'])->assertStatus(202);
        $this->settle();

        $this->withHeader('X-Locale', 'fr')->getJson('/api/v1/notifications')
            ->assertOk()
            ->assertJsonPath('unread_count', 1)
            ->assertJsonPath('data.0.type', 'transfer_success')
            ->assertJsonPath('data.0.title', 'Transfert réussi')
            ->assertJsonPath('data.0.body', 'Marie Ngono a reçu 25 000 FCFA.')
            ->assertJsonPath('data.0.category', 'operations')
            ->assertJsonPath('data.0.read', false);

        Sanctum::actingAs($bob, ['user']);
        $this->withHeader('X-Locale', 'en')->getJson('/api/v1/notifications')->assertJsonPath('data.0.type', 'transfer_received')
            ->assertJsonPath('data.0.body', 'Alice A sent you 25,000 FCFA on your MoMo number.');
    }

    public function test_refund_after_three_failed_disbursements_is_notified(): void
    {
        $this->fakeMoMo('SUCCESSFUL', ['FAILED', 'FAILED', 'FAILED', 'SUCCESSFUL']);
        $alice = User::factory()->create();
        Sanctum::actingAs($alice, ['user']);
        $this->postJson('/api/v1/transfers', ['recipient_phone' => '237670009999', 'amount' => 5000, 'pin' => '1234'])->assertStatus(202);
        $this->settle();

        $this->assertDatabaseHas('user_notifications', ['user_id' => $alice->id, 'type' => 'transfer_refunded']);
    }

    public function test_auto_deposit_and_goal_milestone(): void
    {
        $this->fakeMoMo('SUCCESSFUL');
        $user = User::factory()->create();
        $account = SavingsAccount::create(['user_id' => $user->id, 'name' => 'Rentrée scolaire', 'type' => 'libre',
            'balance' => 0, 'currency' => 'XAF', 'goal_amount' => 10000, 'status' => 'active']);

        app(\App\Services\SavingsService::class)->deposit($user, $account, 6000, isAuto: true);
        $this->settle();

        $types = $user->appNotifications()->pluck('type')->all();
        $this->assertContains('auto_deposit', $types);
        $this->assertContains('goal_progress', $types);
    }

    public function test_filters_mark_read_and_read_all(): void
    {
        $user = User::factory()->create();
        $n = app(Notifier::class);
        $a = $n->send($user, 'transfer_success', ['amount' => 1000, 'name' => 'Paul']);
        $n->send($user, 'new_login', ['device' => 'Chrome']);
        $n->send($user, 'savings_unlock_soon', ['savings' => 'Loyer', 'date' => '2027-01-05']);
        Sanctum::actingAs($user, ['user']);

        $this->getJson('/api/v1/notifications?filter=security')->assertJsonCount(1, 'data')->assertJsonPath('data.0.type', 'new_login');
        $this->getJson('/api/v1/notifications/unread-count')->assertJsonPath('unread_count', 3);
        $this->postJson("/api/v1/notifications/{$a->id}/read")->assertOk()->assertJsonPath('data.read', true)->assertJsonPath('unread_count', 2);
        $this->getJson('/api/v1/notifications?filter=unread')->assertJsonCount(2, 'data');
        $this->postJson('/api/v1/notifications/read-all')->assertOk()->assertJsonPath('unread_count', 0);
        $this->getJson('/api/v1/home')->assertJsonPath('unread_notifications', 0);

        $other = User::factory()->create();
        Sanctum::actingAs($other, ['user']);
        $this->postJson("/api/v1/notifications/{$a->id}/read")->assertNotFound();
    }

    public function test_unlock_reminders_are_sent_once(): void
    {
        $user = User::factory()->create();
        SavingsAccount::create(['user_id' => $user->id, 'name' => 'Loyer', 'type' => 'bloquee', 'balance' => 1000,
            'currency' => 'XAF', 'unlock_date' => today()->addDays(3), 'status' => 'active']);
        $this->artisan('savings:unlock-reminders')->assertSuccessful();
        $this->artisan('savings:unlock-reminders')->assertSuccessful();

        $this->assertSame(1, $user->appNotifications()->where('type', 'savings_unlock_soon')->count());
    }

    public function test_login_from_new_device_creates_security_notification(): void
    {
        $user = User::factory()->create(['phone' => '237670000011']);
        $this->postJson('/api/v1/auth/login', ['phone' => '237670000011', 'pin' => '1234', 'device_name' => 'Tecno Camon 20'])->assertOk();
        $this->postJson('/api/v1/auth/login', ['phone' => '237670000011', 'pin' => '1234', 'device_name' => 'Tecno Camon 20'])->assertOk();
        $this->assertSame(0, $user->appNotifications()->count());

        $this->postJson('/api/v1/auth/login', ['phone' => '237670000011', 'pin' => '1234', 'device_name' => 'Chrome'])->assertOk();
        $this->assertDatabaseHas('user_notifications', ['user_id' => $user->id, 'type' => 'new_login']);
    }
}
