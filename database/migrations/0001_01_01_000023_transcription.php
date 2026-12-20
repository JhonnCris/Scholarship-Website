<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement("ALTER TABLE source_requests DROP CONSTRAINT authorized_method, ADD CONSTRAINT authorized_method CHECK(method IN ('structured','html','rss','document','sitemap','transcription') AND (method <> 'transcription' OR (access_mode='replay' AND NOT automatic)))");
    }

    public function down(): void
    {
        DB::statement("ALTER TABLE source_requests DROP CONSTRAINT authorized_method, ADD CONSTRAINT authorized_method CHECK(method IN ('structured','html','rss','document','sitemap'))");
    }
};
