<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const LOOKUPS = ['roles', 'education_levels', 'scholarship_categories', 'regions', 'coverage_types', 'provider_types'];

    public function up(): void
    {
        DB::statement('CREATE UNIQUE INDEX users_normalized_email ON users (lower(btrim(email)))');
        foreach (self::LOOKUPS as $name) {
            Schema::create($name, function (Blueprint $table) {
                $table->id();
                $table->string('name')->unique();
                $table->text('description')->nullable();
            });
        }
        Schema::create('role_user', function (Blueprint $table) {
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('role_id')->index()->constrained()->restrictOnDelete();
            $table->primary(['user_id', 'role_id']);
            $table->timestampsTz();
        });
        Schema::create('notifications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('type');
            $table->morphs('notifiable');
            $table->jsonb('data');
            $table->string('deduplication_key')->nullable();
            $table->unique(['notifiable_type', 'notifiable_id', 'deduplication_key'], 'recipient_event_unique');
            $table->timestampTz('read_at')->nullable();
            $table->timestampsTz();
        });
    }

    public function down(): void
    {
        Schema::drop('notifications');
        Schema::drop('role_user');
        foreach (self::LOOKUPS as $name) {
            Schema::drop($name);
        }
        DB::statement('DROP INDEX users_normalized_email');
    }
};
