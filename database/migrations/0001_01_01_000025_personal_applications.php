<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
SET LOCAL lock_timeout = '3s';
ALTER TABLE tracked_applications
 ADD COLUMN applied_on date, ADD COLUMN notes varchar(2000),
 ADD COLUMN reminder_days smallint CHECK(reminder_days IN (0,1,3,7)),
 ADD COLUMN updated_at timestamptz, ADD COLUMN removed_at timestamptz;
-- Replace just the domain check in this transaction. All former values remain valid.
ALTER TABLE application_status_history
 ADD CONSTRAINT history_status_allowed CHECK(status IN ('interested','preparing','submitted','awaiting','accepted','not_selected','withdrawn')) NOT VALID;
ALTER TABLE application_status_history VALIDATE CONSTRAINT history_status_allowed;
ALTER TABLE application_status_history DROP CONSTRAINT application_status_history_status_check;
CREATE TABLE private_applications (
 user_id bigint REFERENCES users ON DELETE CASCADE, token uuid,
 title varchar(180) NOT NULL CHECK(trim(title)<>''), provider varchar(150) NOT NULL CHECK(trim(provider)<>''),
 source_url varchar(1000) CHECK(source_url LIKE 'https://%'), deadline date, applied_on date, notes varchar(2000),
 status text NOT NULL CHECK(status IN ('interested','preparing','submitted','awaiting','accepted','not_selected','withdrawn')),
 reminder_days smallint CHECK(reminder_days IN (0,1,3,7)), updated_at timestamptz NOT NULL DEFAULT clock_timestamp(),
 PRIMARY KEY(user_id,token)
);
CREATE TABLE private_requirements (
 user_id bigint, token uuid, label varchar(120) CHECK(trim(label)<>''), completed_at timestamptz,
 PRIMARY KEY(user_id,token,label), FOREIGN KEY(user_id,token) REFERENCES private_applications ON DELETE CASCADE
);
CREATE TABLE provider_page_follows (
 user_id bigint REFERENCES users ON DELETE CASCADE,
 page_key varchar(64) CHECK(page_key ~ '^[a-z0-9]+(-[a-z0-9]+)*$'), PRIMARY KEY(user_id,page_key)
);
SQL);
    }

    public function down(): void
    {
        throw new RuntimeException('Forward-only migration. Preserve private student records and status history.');
    }
};
