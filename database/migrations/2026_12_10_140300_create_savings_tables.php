<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('savings_accounts', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name', 80);
            $table->string('type', 10);                       // libre | bloquee
            $table->decimal('balance', 15, 2)->default(0);
            $table->string('currency', 3);
            $table->decimal('goal_amount', 15, 2)->nullable(); // objectif optionnel
            $table->date('unlock_date')->nullable();           // obligatoire si bloquee
            $table->boolean('auto_deposit_enabled')->default(false);
            $table->decimal('auto_deposit_amount', 15, 2)->nullable();
            $table->unsignedTinyInteger('auto_deposit_day')->nullable(); // 1-28
            $table->date('next_auto_deposit_on')->nullable();
            $table->string('status', 10)->default('active');  // active | closed
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'status']);
            $table->index(['auto_deposit_enabled', 'next_auto_deposit_on']);
        });

        // Dépôts (Collection) et retraits (Disbursement) d'une épargne.
        Schema::create('savings_transactions', function (Blueprint $table) {
            $table->id();
            $table->string('reference', 24)->unique();       // MW-DEP-… / MW-WDR-…
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('savings_account_id')->constrained()->cascadeOnDelete();
            $table->string('type', 12);                       // deposit | withdrawal
            $table->decimal('amount', 15, 2);
            $table->decimal('fee', 15, 2)->default(0);
            $table->string('currency', 3);
            $table->string('msisdn', 20);
            $table->string('status', 12)->default('pending'); // pending | successful | failed | expired
            $table->boolean('is_auto')->default(false);       // dépôt automatique mensuel
            $table->decimal('balance_after', 15, 2)->nullable();
            $table->string('failure_reason')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'created_at']);
            $table->index(['type', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('savings_transactions');
        Schema::dropIfExists('savings_accounts');
    }
};
