<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
CREATE TABLE scholarship_reports(
 id bigserial PRIMARY KEY,revision_id bigint NOT NULL REFERENCES scholarship_revisions,reported_by bigint NOT NULL REFERENCES users,
 reason text NOT NULL CHECK(reason IN ('deadline','eligibility','source','other')),details varchar(1500),reported_at timestamptz NOT NULL DEFAULT clock_timestamp(),
 UNIQUE(revision_id,reported_by,reason),CHECK(reason<>'other' OR length(trim(coalesce(details,'')))>=10));
CREATE TABLE report_actions(id bigserial PRIMARY KEY,report_id bigint NOT NULL REFERENCES scholarship_reports,
 actor_id bigint NOT NULL REFERENCES users,decision text NOT NULL CHECK(decision IN ('investigate','recheck','resolve')),
 notes varchar(1500) NOT NULL CHECK(trim(notes)<>''),occurred_at timestamptz NOT NULL DEFAULT clock_timestamp());
CREATE INDEX report_history ON report_actions(report_id,id DESC);
CREATE TABLE account_deletion_requests(id bigserial PRIMARY KEY,user_id bigint NOT NULL REFERENCES users,requested_at timestamptz NOT NULL DEFAULT clock_timestamp());
CREATE INDEX privacy_owner ON account_deletion_requests(user_id,id DESC);
CREATE TABLE deletion_outcomes(request_id bigint PRIMARY KEY REFERENCES account_deletion_requests,actor_id bigint NOT NULL REFERENCES users,
 outcome text NOT NULL CHECK(outcome IN ('cancelled','declined','anonymized')),processed_at timestamptz NOT NULL DEFAULT clock_timestamp());
CREATE TABLE incidents(id bigserial PRIMARY KEY,opened_by bigint NOT NULL REFERENCES users,category varchar(80) NOT NULL,
 severity text NOT NULL CHECK(severity IN ('low','medium','high','critical')),description varchar(1500) NOT NULL,opened_at timestamptz NOT NULL DEFAULT clock_timestamp());
CREATE TABLE incident_actions(id bigserial PRIMARY KEY,incident_id bigint NOT NULL REFERENCES incidents,actor_id bigint NOT NULL REFERENCES users,
 action text NOT NULL CHECK(action IN ('contain','recover','close')),notes varchar(1500) NOT NULL,occurred_at timestamptz NOT NULL DEFAULT clock_timestamp());
CREATE INDEX incident_history ON incident_actions(incident_id,id DESC);
CREATE TABLE operational_controls(id bigserial PRIMARY KEY,actor_id bigint NOT NULL REFERENCES users,
 scope text NOT NULL CHECK(scope IN ('collection','publication','outbound')),paused boolean NOT NULL,reason varchar(1500) NOT NULL,occurred_at timestamptz NOT NULL DEFAULT clock_timestamp());
CREATE INDEX latest_control ON operational_controls(scope,id DESC);
CREATE TABLE audit_logs(id bigserial PRIMARY KEY,actor_id bigint REFERENCES users,action text NOT NULL,entity_type text NOT NULL,
 entity_id bigint NOT NULL,correlation uuid NOT NULL,occurred_at timestamptz NOT NULL DEFAULT clock_timestamp());
CREATE FUNCTION protect_operation_history() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN RAISE EXCEPTION 'Operation history is append-only'; END $$;
CREATE TRIGGER preserve_audit BEFORE DELETE OR UPDATE ON audit_logs FOR EACH ROW EXECUTE FUNCTION protect_operation_history();
CREATE TRIGGER preserve_controls BEFORE DELETE OR UPDATE ON operational_controls FOR EACH ROW EXECUTE FUNCTION protect_operation_history();
SQL);
    }

    public function down(): void
    {
        DB::unprepared('DROP TABLE audit_logs,operational_controls,incident_actions,incidents,deletion_outcomes,account_deletion_requests,report_actions,scholarship_reports; DROP FUNCTION protect_operation_history();');
    }
};
