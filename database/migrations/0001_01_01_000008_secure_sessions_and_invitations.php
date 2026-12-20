<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE users ADD COLUMN session_version bigint NOT NULL DEFAULT 0 CHECK (session_version >= 0)');
        Schema::create('staff_invitations', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('email')->index();
            $table->foreignId('role_id')->index()->constrained()->restrictOnDelete();
            $table->foreignId('invited_by')->index()->constrained('users')->restrictOnDelete();
            $table->timestampTz('created_at');
            $table->timestampTz('expires_at')->index();
            $table->timestampTz('accepted_at')->nullable();
        });
        DB::statement('ALTER TABLE staff_invitations ADD CHECK (created_at < expires_at AND (accepted_at IS NULL OR (accepted_at >= created_at AND accepted_at < expires_at)))');
    }

    public function down(): void
    {
        Schema::drop('staff_invitations');
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('session_version'));
    }
};
