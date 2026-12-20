<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
CREATE TABLE saved_scholarships (
 user_id bigint REFERENCES users, scholarship_id bigint REFERENCES scholarships,
 saved_at timestamptz NOT NULL DEFAULT CURRENT_TIMESTAMP, PRIMARY KEY(user_id, scholarship_id)
);
CREATE TABLE tracked_applications (
 user_id bigint REFERENCES users, scholarship_id bigint REFERENCES scholarships,
 started_at timestamptz NOT NULL DEFAULT CURRENT_TIMESTAMP, PRIMARY KEY(user_id, scholarship_id)
);
CREATE TABLE application_status_history (
 id bigserial PRIMARY KEY, user_id bigint NOT NULL, scholarship_id bigint NOT NULL,
 status text NOT NULL CHECK(status IN ('preparing','submitted','awaiting','accepted','not_selected','withdrawn')),
 changed_at timestamptz NOT NULL DEFAULT CURRENT_TIMESTAMP,
 FOREIGN KEY(user_id,scholarship_id) REFERENCES tracked_applications
);
CREATE INDEX tracker_timeline ON application_status_history(user_id,scholarship_id,id DESC);
SQL);
    }

    public function down(): void
    {
        DB::statement('DROP TABLE application_status_history, tracked_applications, saved_scholarships');
    }
};
