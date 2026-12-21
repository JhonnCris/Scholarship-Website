<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
CREATE TABLE privacy_decisions (
 id bigserial PRIMARY KEY, user_id bigint NOT NULL REFERENCES users(id),
 decision text NOT NULL CHECK(decision IN ('adult_terms','study_granted','study_withdrawn')),
 version text NOT NULL CHECK(length(version) BETWEEN 1 AND 32),
 recorded_at timestamptz NOT NULL DEFAULT clock_timestamp()
);
CREATE INDEX privacy_decisions_latest ON privacy_decisions(user_id,id DESC);
CREATE TRIGGER preserve_privacy BEFORE UPDATE OR DELETE ON privacy_decisions FOR EACH ROW EXECUTE FUNCTION protect_operation_history();
SQL);
    }

    public function down(): void
    {
        DB::statement('LOCK TABLE privacy_decisions IN ACCESS EXCLUSIVE MODE');
        if (DB::table('privacy_decisions')->exists()) {
            throw new RuntimeException('Preserve decision history. Roll back application code only.');
        }
        DB::statement('DROP TABLE privacy_decisions');
    }
};
