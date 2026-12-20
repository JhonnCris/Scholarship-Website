<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
ALTER TABLE source_requests DROP CONSTRAINT IF EXISTS source_requests_method_check,
 ADD COLUMN access_mode text NOT NULL DEFAULT 'replay' CHECK(access_mode IN ('replay','fetch','upload'));
ALTER TABLE source_requests ADD CONSTRAINT authorized_method CHECK(method IN ('structured','html','rss','document'));
CREATE TABLE document_extractions(snapshot_id bigint PRIMARY KEY REFERENCES source_snapshots,
 path text UNIQUE NOT NULL, digest char(64) NOT NULL,format text NOT NULL CHECK(format IN ('application/pdf','image/jpeg','image/png')),
 processor text NOT NULL,confidence real CHECK(confidence BETWEEN 0 AND 100),processed_at timestamptz NOT NULL DEFAULT clock_timestamp());
CREATE TABLE document_codes(snapshot_id bigint REFERENCES document_extractions,page_number int CHECK(page_number BETWEEN 1 AND 8),
 destination varchar(1500) NOT NULL,PRIMARY KEY(snapshot_id,page_number));
CREATE TABLE candidate_fingerprints(revision_id bigint PRIMARY KEY REFERENCES scholarship_revisions,digest char(64) NOT NULL);
SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
DROP TABLE candidate_fingerprints,document_codes,document_extractions;
ALTER TABLE source_requests DROP COLUMN access_mode,DROP CONSTRAINT authorized_method;
ALTER TABLE source_requests ADD CONSTRAINT source_requests_method_check CHECK(method IN ('structured','html'));
SQL);
    }
};
