<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('transfers', function (Blueprint $table) {
            $table->id();
            $table->string('reference', 24)->unique();       // MW-TRF-…
            $table->foreignId('sender_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('recipient_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('sender_msisdn', 20);
            $table->string('recipient_msisdn', 20);
            $table->string('recipient_name')->nullable();
            $table->decimal('amount', 15, 2);
            $table->decimal('fee', 15, 2)->default(0);
            $table->string('currency', 3);
            $table->string('note')->nullable();
            // pending (collecte en attente) → collected → disbursing (transfert en cours) → successful
            // échecs : failed (collecte refusée) | expired | refund_pending → refunded | refund_failed
            $table->string('status', 16)->default('pending');
            $table->unsignedTinyInteger('disbursement_attempts')->default(0);
            $table->string('failure_reason')->nullable();
            $table->timestamp('collected_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
            $table->index(['sender_id', 'created_at']);
            $table->index(['recipient_id', 'created_at']);
            $table->index('status');
        });

        Schema::create('refunds', function (Blueprint $table) {
            $table->id();
            $table->string('reference', 24)->unique();       // MW-RFD-…
            $table->foreignId('transfer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete(); // l'expéditeur remboursé
            $table->string('msisdn', 20);
            $table->decimal('amount', 15, 2);
            $table->string('currency', 3);
            $table->string('status', 12)->default('pending'); // pending | processing | successful | failed
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->string('reason')->nullable();
            $table->foreignId('initiated_by_admin_id')->nullable()->constrained('admins')->nullOnDelete();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('refunds');
        Schema::dropIfExists('transfers');
    }
};
