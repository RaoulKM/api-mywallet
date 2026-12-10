<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Une ligne = un appel métier MoMo (requesttopay ou transfer), identifié par son X-Reference-Id.
        Schema::create('momo_operations', function (Blueprint $table) {
            $table->id();
            $table->uuid('reference_id')->unique();          // X-Reference-Id (idempotence)
            $table->string('product', 20);                   // collection | disbursement
            $table->string('kind', 20);                      // requesttopay | transfer
            $table->morphs('operable');                      // savings_transactions | transfers | refunds
            $table->string('msisdn', 20);
            $table->decimal('amount', 15, 2);
            $table->string('currency', 3);
            $table->string('external_id', 64);               // notre référence (MW-…)
            $table->string('payer_message')->nullable();
            $table->string('payee_note')->nullable();
            $table->string('status', 20)->default('CREATED'); // CREATED | PENDING | SUCCESSFUL | FAILED | EXPIRED | TIMEOUT
            $table->string('financial_transaction_id', 64)->nullable();
            $table->string('reason')->nullable();             // raison d'échec renvoyée par MoMo
            $table->unsignedTinyInteger('attempt')->default(1);
            $table->unsignedSmallInteger('poll_count')->default(0);
            $table->timestamp('last_polled_at')->nullable();
            $table->timestamp('callback_received_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'product']);
        });

        // Journal brut de chaque requête HTTP vers l'API MoMo (page « Journal MoMo »).
        Schema::create('momo_api_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('momo_operation_id')->nullable()->constrained()->nullOnDelete();
            $table->string('product', 20);
            $table->string('method', 8);
            $table->string('endpoint');
            $table->json('request_body')->nullable();       // sans clés ni jetons
            $table->unsignedSmallInteger('response_status')->nullable();
            $table->json('response_body')->nullable();
            $table->unsignedInteger('duration_ms')->nullable();
            $table->string('direction', 10)->default('outbound'); // outbound | callback
            $table->timestamp('created_at')->useCurrent();
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('momo_api_logs');
        Schema::dropIfExists('momo_operations');
    }
};
