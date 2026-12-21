<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // The existing human <=> reviewer_id check stays in force. Owner mandates
        // are attributed to their dated evidence, never to a synthetic account.
        DB::statement("ALTER TABLE scholarship_verification_records DROP CONSTRAINT scholarship_verification_records_method_check, ADD CONSTRAINT scholarship_verification_records_method_check CHECK (method IN ('automatic','human','owner'))");
        $this->sourceGuard(false);
    }

    public function down(): void
    {
        // PostgreSQL refuses rollback if it would invalidate existing evidence.
        DB::statement("ALTER TABLE scholarship_verification_records DROP CONSTRAINT scholarship_verification_records_method_check, ADD CONSTRAINT scholarship_verification_records_method_check CHECK (method IN ('automatic','human'))");
        $this->sourceGuard(true);
    }

    private function sourceGuard(bool $legacy): void
    {
        $different = $legacy ? 'AND requested_by <> NEW.approved_by' : '';
        DB::unprepared(<<<SQL
CREATE OR REPLACE FUNCTION require_independent_source_approval() RETURNS trigger LANGUAGE plpgsql AS \$\$
BEGIN
 IF NOT EXISTS(SELECT FROM source_requests WHERE id=NEW.request_id $different AND expires_at>NEW.approved_at)
 THEN RAISE EXCEPTION 'Current source request required'; END IF;
 RETURN NEW;
END \$\$;
SQL);
    }
};
