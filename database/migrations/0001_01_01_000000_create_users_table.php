<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('first_name', 80);
            $table->string('last_name', 80);
            $table->string('phone', 20)->unique();            // E.164 sans '+', ex. 2376XXXXXXXX
            $table->string('email')->nullable()->unique();
            $table->date('birth_date')->nullable();
            $table->string('id_document_type', 20)->nullable(); // cni, passeport, …
            $table->string('id_document_number', 40)->nullable();
            $table->string('avatar_path')->nullable();
            $table->string('pin');                              // hash bcrypt/argon du PIN à 4-6 chiffres
            $table->string('status', 20)->default('active');    // active | suspended | closed
            $table->string('suspension_reason')->nullable();
            $table->unsignedTinyInteger('pin_failed_attempts')->default(0);
            $table->timestamp('pin_locked_until')->nullable();
            $table->timestamp('sensitive_ops_locked_until')->nullable(); // verrou 24 h après PIN oublié
            $table->timestamp('phone_verified_at')->nullable();
            $table->timestamp('last_login_at')->nullable();
            $table->string('locale', 5)->default('en');      // en | fr
            $table->timestamps();
            $table->softDeletes();
            $table->index('status');
        });

        Schema::create('password_reset_tokens', function (Blueprint $table) {
            $table->string('email')->primary(); // utilisé par les admins
            $table->string('token');
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('sessions', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->foreignId('user_id')->nullable()->index();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->integer('last_activity')->index();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('users');
        Schema::dropIfExists('password_reset_tokens');
        Schema::dropIfExists('sessions');
    }
};
