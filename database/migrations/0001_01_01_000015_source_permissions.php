<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
CREATE TABLE source_requests(
 id bigserial PRIMARY KEY,source_id bigint NOT NULL REFERENCES scholarship_sources,requested_by bigint NOT NULL REFERENCES users,
 reviewed_url text NOT NULL,permission_evidence text NOT NULL CHECK(length(trim(permission_evidence)) BETWEEN 12 AND 3000),
 method text NOT NULL CHECK(method IN ('structured','html')),interval_minutes integer NOT NULL CHECK(interval_minutes BETWEEN 60 AND 43200),
 adapter_version text NOT NULL,policy_version text NOT NULL,automatic boolean NOT NULL DEFAULT false,
 requested_at timestamptz NOT NULL DEFAULT clock_timestamp(),expires_at timestamptz NOT NULL CHECK(expires_at>requested_at)
);
CREATE INDEX source_request_order ON source_requests(source_id,id DESC);
CREATE TABLE source_approvals(request_id bigint PRIMARY KEY REFERENCES source_requests,approved_by bigint NOT NULL REFERENCES users,approved_at timestamptz NOT NULL DEFAULT clock_timestamp());
CREATE FUNCTION require_independent_source_approval() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
 IF NOT EXISTS(SELECT FROM source_requests WHERE id=NEW.request_id AND requested_by<>NEW.approved_by AND expires_at>NEW.approved_at) THEN RAISE EXCEPTION 'Independent approval required'; END IF;
 RETURN NEW;
END $$;
CREATE TRIGGER independent_source BEFORE INSERT OR UPDATE ON source_approvals FOR EACH ROW EXECUTE FUNCTION require_independent_source_approval();
CREATE TABLE trust_restrictions(
 id bigserial PRIMARY KEY,source_id bigint REFERENCES scholarship_sources,provider_id bigint REFERENCES scholarship_providers,
 actor_id bigint NOT NULL REFERENCES users,reason text NOT NULL CHECK(trim(reason)<>''),occurred_at timestamptz NOT NULL DEFAULT clock_timestamp(),
 CHECK(num_nonnulls(source_id,provider_id)=1)
);
SQL);
    }

    public function down(): void
    {
        DB::unprepared('DROP TABLE trust_restrictions,source_approvals,source_requests; DROP FUNCTION require_independent_source_approval();');
    }
};
