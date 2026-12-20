<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
ALTER TABLE notification_preferences ADD COLUMN matches_only boolean NOT NULL DEFAULT false,
 ADD COLUMN provider_alerts boolean NOT NULL DEFAULT true, ADD COLUMN changes_enabled boolean NOT NULL DEFAULT true,
 ADD COLUMN email_opt_in boolean NOT NULL DEFAULT false, ADD COLUMN push_opt_in boolean NOT NULL DEFAULT false;
CREATE TABLE provider_follows(user_id bigint REFERENCES users,provider_id bigint REFERENCES scholarship_providers,PRIMARY KEY(user_id,provider_id));
CREATE TABLE scholarship_events(
 id bigserial PRIMARY KEY, revision_id bigint NOT NULL REFERENCES scholarship_revisions,
 kind text NOT NULL CHECK(kind IN ('publication','opened','extension','eligibility','requirements','benefits','closure','withdrawal','unsafe','removal','update')),
 occurrence bigint NOT NULL DEFAULT 1 CHECK(occurrence>0), recorded_at timestamptz NOT NULL DEFAULT CURRENT_TIMESTAMP,
 UNIQUE(revision_id,kind,occurrence)
);
CREATE TABLE event_dispatch(
 event_id bigint PRIMARY KEY REFERENCES scholarship_events, last_user_id bigint NOT NULL DEFAULT 0 CHECK(last_user_id>=0),
 completed_at timestamptz
);
CREATE INDEX event_backlog ON event_dispatch(event_id) WHERE completed_at IS NULL;
CREATE TABLE daily_deliveries(event_id bigint REFERENCES scholarship_events,user_id bigint REFERENCES users,
 due_at timestamptz NOT NULL,PRIMARY KEY(event_id,user_id));
CREATE INDEX daily_due ON daily_deliveries(due_at);
SQL);
    }

    public function down(): void
    {
        DB::unprepared('DROP TABLE daily_deliveries,event_dispatch,scholarship_events,provider_follows;
        ALTER TABLE notification_preferences DROP COLUMN matches_only,DROP COLUMN provider_alerts,DROP COLUMN changes_enabled,DROP COLUMN email_opt_in,DROP COLUMN push_opt_in;');
    }
};
