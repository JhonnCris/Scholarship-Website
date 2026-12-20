<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('student_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('education_level_id')->nullable()->index()->constrained()->restrictOnDelete();
            $table->foreignId('region_id')->nullable()->index()->constrained()->restrictOnDelete();
            $table->string('academic_program', 150)->nullable();
            $table->enum('year_level', ['1', '2', '3', '4', '5', '6'])->nullable();
            $table->boolean('receiving_scholarship')->nullable();
            $table->timestampsTz();
        });

        Schema::create('notification_preferences', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->boolean('scholarship_updates_enabled')->default(true);
            $table->boolean('application_reminders_enabled')->default(true);
            $table->boolean('deadline_alerts_enabled')->default(true);
            $table->boolean('in_app_enabled')->default(true);
            $table->timestampsTz();
        });
    }

    public function down(): void
    {
        Schema::drop('notification_preferences');
        Schema::drop('student_profiles');
    }
};
