<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
CREATE TABLE source_collection_runs(
 id bigserial PRIMARY KEY,request_id bigint NOT NULL REFERENCES source_approvals,
 trigger_type text NOT NULL CHECK(trigger_type IN ('scheduled','manual','fixture')),
 started_at timestamptz NOT NULL DEFAULT clock_timestamp(),completed_at timestamptz,
 outcome text CHECK(outcome IN ('duplicate','review','failed','blocked')),diagnostic text,
 CHECK((completed_at IS NULL)=(outcome IS NULL))
);
CREATE INDEX recent_scans ON source_collection_runs(request_id,id DESC);
CREATE TABLE snapshot_receipts(run_id bigint PRIMARY KEY REFERENCES source_collection_runs,snapshot_id bigint NOT NULL REFERENCES source_snapshots);
CREATE INDEX received_snapshots ON snapshot_receipts(snapshot_id);
CREATE TABLE extracted_candidates(revision_id bigint PRIMARY KEY REFERENCES scholarship_revisions,adapter_version text NOT NULL,decision text NOT NULL);
CREATE TABLE scan_schedule(source_id bigint PRIMARY KEY REFERENCES scholarship_sources,next_scan timestamptz NOT NULL,failures integer NOT NULL DEFAULT 0 CHECK(failures>=0));
CREATE INDEX next_scan ON scan_schedule(next_scan);
SQL);
    }

    public function down(): void
    {
        DB::statement('DROP TABLE scan_schedule,extracted_candidates,snapshot_receipts,source_collection_runs');
    }
};
