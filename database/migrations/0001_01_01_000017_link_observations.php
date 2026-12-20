<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
CREATE TABLE link_health_checks(
 id bigserial PRIMARY KEY,link_id bigint NOT NULL REFERENCES scholarship_links,
 checked_at timestamptz NOT NULL,response_code int CHECK(response_code BETWEEN 100 AND 599),
 final_url text,duration_ms int NOT NULL CHECK(duration_ms>=0),fingerprint text,
 result text NOT NULL CHECK(result IN ('operational','suspicious','unavailable','broken','blocked')),retry_at timestamptz CHECK(retry_at>checked_at)
);
CREATE INDEX health_history ON link_health_checks(link_id,id DESC);
CREATE TABLE link_redirects(check_id bigint REFERENCES link_health_checks, position int CHECK(position BETWEEN 1 AND 5),destination text NOT NULL,PRIMARY KEY(check_id,position));
SQL);
    }

    public function down(): void
    {
        DB::statement('DROP TABLE link_redirects,link_health_checks');
    }
};
