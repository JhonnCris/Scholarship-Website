<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    // Candidate key (user_id, page_key) determines saved_at. No provider facts are duplicated.
    public function up(): void
    {
        DB::statement(<<<'SQL'
CREATE TABLE saved_provider_pages (
    user_id bigint NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    page_key varchar(64) NOT NULL CHECK (page_key ~ '^[a-z0-9]+(-[a-z0-9]+)*$'),
    saved_at timestamptz NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (user_id, page_key)
)
SQL);
    }

    public function down(): void
    {
        // Refuse a rollback that would discard student bookmarks.
        DB::statement('LOCK TABLE saved_provider_pages IN ACCESS EXCLUSIVE MODE');
        if (DB::table('saved_provider_pages')->exists()) {
            throw new RuntimeException('Preserve bookmarks before rolling back.');
        }
        DB::statement('DROP TABLE saved_provider_pages');
    }
};
