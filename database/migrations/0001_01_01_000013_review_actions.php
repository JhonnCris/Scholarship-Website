<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
CREATE TABLE scholarship_removal_reasons(code text PRIMARY KEY,name text NOT NULL);
INSERT INTO scholarship_removal_reasons VALUES ('unsafe','Security concerns'),('incorrect','Incorrect information'),('withdrawn','Provider withdrawal'),('duplicate','Duplicate announcement'),('other','Other documented reason');
CREATE TABLE review_actions(
 id bigserial PRIMARY KEY, revision_id bigint NOT NULL REFERENCES scholarship_revisions,
 actor_id bigint NOT NULL REFERENCES users, action text NOT NULL CHECK(action IN ('suspend','quarantine','unpublish','remove','request','restore','publish','reject','recheck','review','merge')),
 reason text REFERENCES scholarship_removal_reasons,notes text NOT NULL CHECK(length(trim(notes)) BETWEEN 1 AND 3000),
 evidence_stamp text NOT NULL, policy_version text NOT NULL,request_id bigint REFERENCES review_actions,
 occurred_at timestamptz NOT NULL DEFAULT clock_timestamp(),
 CHECK(action NOT IN ('remove','suspend','quarantine','unpublish') OR reason IS NOT NULL),
 CHECK((action='restore')=(request_id IS NOT NULL))
);
CREATE INDEX review_timeline ON review_actions(revision_id,id DESC);
CREATE UNIQUE INDEX reviewed_once ON review_actions(request_id) WHERE request_id IS NOT NULL;
CREATE TABLE scholarship_suppressions(action_id bigint PRIMARY KEY REFERENCES review_actions,
 clearance_id bigint REFERENCES review_actions,CHECK(action_id<>clearance_id));
CREATE INDEX live_suppressions ON scholarship_suppressions(action_id) WHERE clearance_id IS NULL;
SQL);
    }

    public function down(): void
    {
        DB::statement('DROP TABLE scholarship_suppressions,review_actions,scholarship_removal_reasons');
    }
};
