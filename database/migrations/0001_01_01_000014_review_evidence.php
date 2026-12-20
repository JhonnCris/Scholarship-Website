<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
CREATE TABLE duplicate_decisions(
 action_id bigint REFERENCES review_actions, compared_revision_id bigint REFERENCES scholarship_revisions,
 disposition text NOT NULL CHECK(disposition IN ('distinct','merged')),PRIMARY KEY(action_id,compared_revision_id));
CREATE INDEX compared_revision ON duplicate_decisions(compared_revision_id);
CREATE TABLE extraction_corrections(
 revision_id bigint PRIMARY KEY REFERENCES scholarship_revisions, action_id bigint NOT NULL REFERENCES review_actions);
SQL);
    }

    public function down(): void
    {
        DB::statement('DROP TABLE duplicate_decisions,extraction_corrections');
    }
};
