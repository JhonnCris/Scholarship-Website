<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
CREATE TABLE personal_items(
 user_id bigint, scholarship_id bigint, label varchar(120) CHECK(trim(label)<>''), completed_at timestamptz,
 PRIMARY KEY(user_id,scholarship_id,label), FOREIGN KEY(user_id,scholarship_id) REFERENCES tracked_applications
);
CREATE TABLE requirement_checks(
 user_id bigint REFERENCES users, revision_id bigint, requirement text, completed_at timestamptz NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY(user_id,revision_id,requirement), FOREIGN KEY(revision_id,requirement) REFERENCES revision_requirements
);
CREATE FUNCTION enforce_tracker_check() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
 IF NOT EXISTS (SELECT FROM tracked_applications a JOIN scholarship_revisions r ON r.scholarship_id=a.scholarship_id
 WHERE a.user_id=NEW.user_id AND r.id=NEW.revision_id) THEN RAISE EXCEPTION 'Missing tracker'; END IF;
 RETURN NEW;
END $$;
CREATE TRIGGER check_tracker BEFORE INSERT OR UPDATE ON requirement_checks FOR EACH ROW EXECUTE FUNCTION enforce_tracker_check();
CREATE TABLE application_reminders(
 id bigserial PRIMARY KEY,user_id bigint NOT NULL,scholarship_id bigint NOT NULL,
 reminder_type text NOT NULL CHECK(reminder_type IN ('deadline','activity')), scheduled_at timestamptz NOT NULL,
 created_at timestamptz NOT NULL DEFAULT CURRENT_TIMESTAMP,sent_at timestamptz,cancelled_at timestamptz,reason text,
 FOREIGN KEY(user_id,scholarship_id) REFERENCES tracked_applications,
 UNIQUE(user_id,scholarship_id,reminder_type,scheduled_at),
 CHECK(sent_at IS NULL OR cancelled_at IS NULL), CHECK((cancelled_at IS NULL)=(reason IS NULL))
);
CREATE UNIQUE INDEX pending_reminder ON application_reminders(user_id,scholarship_id,reminder_type) WHERE sent_at IS NULL AND cancelled_at IS NULL;
CREATE INDEX due_reminder ON application_reminders(scheduled_at,id) WHERE sent_at IS NULL AND cancelled_at IS NULL;
CREATE TABLE notification_targets(notification_id uuid PRIMARY KEY REFERENCES notifications ON DELETE CASCADE,scholarship_id bigint NOT NULL REFERENCES scholarships);
CREATE INDEX inbox_recent ON notifications(user_id,created_at DESC,id DESC);
CREATE TABLE saved_searches(
 id bigserial PRIMARY KEY,user_id bigint NOT NULL REFERENCES users,name varchar(80) NOT NULL CHECK(trim(name)<>''), UNIQUE(user_id,name),
 q varchar(150),program varchar(150),provider varchar(150),cycle varchar(80),"by" date,
 sort text NOT NULL CHECK(sort IN ('newest','deadline','updated','relevance')),
 frequency text NOT NULL CHECK(frequency IN ('off','immediate','daily'))
);
CREATE TABLE saved_filter_levels(search_id bigint REFERENCES saved_searches ON DELETE CASCADE,value bigint REFERENCES education_levels,PRIMARY KEY(search_id,value));
CREATE TABLE saved_filter_categories(search_id bigint REFERENCES saved_searches ON DELETE CASCADE,value bigint REFERENCES scholarship_categories,PRIMARY KEY(search_id,value));
CREATE TABLE saved_filter_regions(search_id bigint REFERENCES saved_searches ON DELETE CASCADE,value bigint REFERENCES regions,PRIMARY KEY(search_id,value));
CREATE TABLE saved_filter_coverage(search_id bigint REFERENCES saved_searches ON DELETE CASCADE,value bigint REFERENCES coverage_types,PRIMARY KEY(search_id,value));
CREATE TABLE saved_filter_type(search_id bigint REFERENCES saved_searches ON DELETE CASCADE,value bigint REFERENCES provider_types,PRIMARY KEY(search_id,value));
CREATE TABLE saved_filter_status(search_id bigint REFERENCES saved_searches ON DELETE CASCADE,value text CHECK(value IN ('open','upcoming','closed','unknown')),PRIMARY KEY(search_id,value));
SQL);
    }

    public function down(): void
    {
        DB::unprepared('DROP TABLE saved_filter_levels,saved_filter_categories,saved_filter_regions,saved_filter_coverage,saved_filter_type,saved_filter_status,saved_searches,notification_targets,application_reminders,requirement_checks,personal_items;
        DROP FUNCTION enforce_tracker_check();
        DROP INDEX inbox_recent;');
    }
};
