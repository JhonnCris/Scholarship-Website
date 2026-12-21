<?php

namespace Tests\Feature;

use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class LibraryMigrationTest extends TestCase
{
    use DatabaseTransactions;

    public function test_checklist_conflict_and_skip_locked_on_two_connections(): void
    {
        $tracker = DB::table('tracked_applications as a')->join('scholarships as s', 's.id', '=', 'a.scholarship_id')->where('s.slug', 'browser-science')->first(['a.user_id', 'a.scholarship_id']);
        if (! $tracker) {
            $this->markTestSkipped('Requires committed synthetic browser tracker.');
        }
        $key = (array) $tracker;
        config(['database.connections.second' => config('database.connections.'.config('database.default'))]);
        $worker = DB::connection('second');
        self::assertSame('iskolink_test', $worker->selectOne('select current_database() as db')->db);
        $worker->beginTransaction();
        try {
            DB::table('tracked_applications')->where($key)->lockForUpdate()->first();
            self::assertNull($worker->table('tracked_applications')->where($key)->lock('FOR UPDATE SKIP LOCKED')->first());
            $row = $key + ['label' => 'Concurrent '.bin2hex(random_bytes(8))];
            DB::table('personal_items')->insert($row);
            $worker->statement("SET LOCAL lock_timeout='300ms'");
            try {
                $worker->table('personal_items')->insertOrIgnore($row);
                self::fail('Expected a competing insert to wait for the original transaction');
            } catch (QueryException $ex) {
                self::assertSame('55P03', $ex->getCode());
            }
        } finally {
            $worker->rollBack();
            DB::purge('second');
        }
    }

    public function test_library_schema_round_trip_in_disposable_namespace(): void
    {
        self::assertSame('iskolink_test', DB::selectOne('select current_database() as db')->db);
        DB::statement('CREATE SCHEMA library_roundtrip');
        DB::statement('SET LOCAL search_path TO library_roundtrip');
        self::assertSame('library_roundtrip', DB::selectOne('select current_schema() as name')->name);
        DB::statement('CREATE TABLE users (id bigint PRIMARY KEY)');
        DB::statement('CREATE TABLE scholarships (id bigint PRIMARY KEY)');
        DB::table('users')->insert(['id' => 1]);
        $migration = require database_path('migrations/0001_01_01_000010_student_library.php');
        $migration->up();
        $migration->down();
        self::assertSame(2, DB::table('information_schema.tables')->where('table_schema', 'library_roundtrip')->count());
        $migration->up();
        self::assertSame(5, DB::table('information_schema.tables')->where('table_schema', 'library_roundtrip')->count());
        foreach (['education_levels', 'regions', 'provider_types', 'coverage_types', 'scholarship_categories', 'scholarship_revisions'] as $name) {
            DB::statement("CREATE TABLE $name (id bigint PRIMARY KEY)");
        }
        DB::statement('CREATE TABLE notifications(id uuid PRIMARY KEY,user_id bigint,created_at timestamptz)');
        DB::statement('CREATE TABLE revision_requirements(revision_id bigint, requirement text, PRIMARY KEY(revision_id,requirement))');
        $tools = require database_path('migrations/0001_01_01_000011_student_tools.php');
        $tools->up();
        $tools->down();
        self::assertSame(13, DB::table('information_schema.tables')->where('table_schema', 'library_roundtrip')->count());
        $tools->up();
        self::assertSame(24, DB::table('information_schema.tables')->where('table_schema', 'library_roundtrip')->count());
        DB::statement('CREATE TABLE notification_preferences(user_id bigint PRIMARY KEY)');
        DB::statement('CREATE TABLE scholarship_providers(id bigint PRIMARY KEY)');
        $events = require database_path('migrations/0001_01_01_000012_event_delivery.php');
        $events->up();
        $events->down();
        $events->up();
        self::assertSame(30, DB::table('information_schema.tables')->where('table_schema', 'library_roundtrip')->count());
        $reviews = require database_path('migrations/0001_01_01_000013_review_actions.php');
        $reviews->up();
        $reviews->down();
        $reviews->up();
        self::assertSame(33, DB::table('information_schema.tables')->where('table_schema', 'library_roundtrip')->count());
        $changes = require database_path('migrations/0001_01_01_000014_review_evidence.php');
        $changes->up();
        $changes->down();
        $changes->up();
        self::assertSame(35, DB::table('information_schema.tables')->where('table_schema', 'library_roundtrip')->count());
        DB::statement('CREATE TABLE scholarship_sources(id bigint PRIMARY KEY)');
        $sources = require database_path('migrations/0001_01_01_000015_source_permissions.php');
        $sources->up();
        $sources->down();
        $sources->up();
        self::assertSame(39, DB::table('information_schema.tables')->where('table_schema', 'library_roundtrip')->count());
        DB::statement('CREATE TABLE source_snapshots(id bigint PRIMARY KEY)');
        $runs = require database_path('migrations/0001_01_01_000016_collection_runs.php');
        $runs->up();
        $runs->down();
        $runs->up();
        self::assertSame(44, DB::table('information_schema.tables')->where('table_schema', 'library_roundtrip')->count());
        DB::statement('CREATE TABLE scholarship_links(id bigint PRIMARY KEY)');
        $observations = require database_path('migrations/0001_01_01_000017_link_observations.php');
        $observations->up();
        $observations->down();
        $observations->up();
        self::assertSame(47, DB::table('information_schema.tables')->where('table_schema', 'library_roundtrip')->count());
        $ops = require database_path('migrations/0001_01_01_000018_operations.php');
        $ops->up();
        $ops->down();
        $ops->up();
        self::assertSame(55, DB::table('information_schema.tables')->where('table_schema', 'library_roundtrip')->count());

        $ingestion = require database_path('migrations/0001_01_01_000019_authorized_ingestion.php');
        $ingestion->up();
        $ingestion->down();
        $ingestion->up();
        DB::statement('CREATE TABLE staff_events(id bigint PRIMARY KEY)');
        $mail = require database_path('migrations/0001_01_01_000020_mail_deliveries.php');
        $mail->up();
        $map = require database_path('migrations/0001_01_01_000021_sitemap_permission.php');
        $map->up();
        $map->down();
        $map->up();
        $mail->down();
        $mail->up();
        $digest = require database_path('migrations/0001_01_01_000022_digest_entries.php');
        $digest->up();
        $digest->down();
        $digest->up();
        $manual = require database_path('migrations/0001_01_01_000023_transcription.php');
        $manual->up();
        $manual->down();
        $manual->up();
        self::assertSame(61, DB::table('information_schema.tables')->where('table_schema', 'library_roundtrip')->count());
        self::assertSame(1, DB::table('users')->count());
    }
}
