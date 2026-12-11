<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // In-app notifications (bell + Notifications screen). Texts are rendered in the reader's locale
        // from lang/{en,fr}/notifications.php, so only the type and its parameters are stored.
        Schema::create('user_notifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('type', 40);          // transfer_success, transfer_refunded, auto_deposit, savings_unlocked, new_login…
            $table->string('category', 20);      // operations | savings | security
            $table->json('data')->nullable();    // placeholders: amount, name, savings…
            $table->string('reference', 40)->nullable(); // operation reference, to open the receipt / detail
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'read_at']);
            $table->index(['user_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_notifications');
    }
};
