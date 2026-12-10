<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('admins', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('password')->nullable();          // null tant que l'invitation n'est pas acceptée
            $table->string('role', 20)->default('support');  // super_admin | admin | support
            $table->text('two_factor_secret')->nullable();   // chiffré (cast encrypted)
            $table->timestamp('two_factor_confirmed_at')->nullable();
            $table->string('status', 20)->default('invited'); // invited | active | disabled
            $table->string('invitation_token', 64)->nullable()->unique();
            $table->foreignId('invited_by')->nullable()->constrained('admins')->nullOnDelete();
            $table->timestamp('last_login_at')->nullable();
            $table->timestamps();
        });

        Schema::create('admin_audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('admin_id')->nullable()->constrained()->nullOnDelete();
            $table->string('action', 60);                    // user.suspend, transfer.retry, refund.create, settings.update…
            $table->nullableMorphs('target');
            $table->json('data')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('admin_audit_logs');
        Schema::dropIfExists('admins');
    }
};
