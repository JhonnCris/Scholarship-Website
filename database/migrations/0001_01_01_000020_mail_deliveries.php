<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
ALTER TABLE notification_preferences ADD COLUMN cadence text NOT NULL DEFAULT 'immediate' CHECK(cadence IN ('immediate','daily','weekly','important'));
CREATE TABLE mail_deliveries(
 id bigserial PRIMARY KEY,staff_event_id bigint UNIQUE REFERENCES staff_events, notification_id uuid UNIQUE REFERENCES notifications,
 attempts smallint NOT NULL DEFAULT 0 CHECK(attempts BETWEEN 0 AND 4),
 next_attempt timestamptz NOT NULL DEFAULT CURRENT_TIMESTAMP,finished_at timestamptz,outcome text CHECK(outcome IN ('accepted','skipped','failed')),
 CHECK(num_nonnulls(staff_event_id,notification_id)=1), CHECK((finished_at IS NULL)=(outcome IS NULL)));
CREATE INDEX mail_due ON mail_deliveries(next_attempt,id) WHERE finished_at IS NULL;
SQL);
    }

    public function down(): void
    {
        DB::unprepared('DROP TABLE mail_deliveries; ALTER TABLE notification_preferences DROP COLUMN cadence;');
    }
};
