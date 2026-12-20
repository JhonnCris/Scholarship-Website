<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('staff_factors', function (Blueprint $table) {
            $table->foreignId('user_id')->primary()->constrained()->restrictOnDelete();
            $table->text('encrypted_secret');
            $table->bigInteger('last_step')->nullable();
            $table->timestampTz('enrolled_at');
        });
        Schema::create('staff_recovery_codes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->index()->constrained('staff_factors', 'user_id')->restrictOnDelete();
            $table->string('digest');
            $table->timestampTz('used_at')->nullable();
        });
        Schema::create('staff_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('actor_id')->nullable()->index()->constrained('users')->restrictOnDelete();
            $table->foreignId('target_id')->nullable()->index()->constrained('users')->restrictOnDelete();
            $table->enum('event', ['provisioned', 'login', 'denied', 'recovery', 'suspended', 'restored', 'revoked', 'role_changed']);
            $table->timestampTz('occurred_at')->index();
        });
    }

    public function down(): void
    {
        Schema::drop('staff_events');
        Schema::drop('staff_recovery_codes');
        Schema::drop('staff_factors');
    }
};
