<?php

namespace Tests\Feature;

use App\Discovery\Collection;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\CatalogFixture;
use Tests\TestCase;

final class ContentionTest extends TestCase
{
    use DatabaseTransactions;

    public function test_competing_writes_wait_for_unique_owner_and_replay_safely(): void
    {
        self::assertSame('iskolink_test', DB::connection()->getDatabaseName());
        config(['database.connections.contender' => config('database.connections.pgsql')]);
        $other = DB::connection('contender');
        self::assertNotSame(DB::selectOne('select pg_backend_pid() as pid')->pid, $other->selectOne('select pg_backend_pid() as pid')->pid);
        $fixture = CatalogFixture::create('contention');
        $user = User::factory()->create();
        $key = ['user_id' => $user->id, 'scholarship_id' => $fixture['id']];
        $notification = (string) Str::uuid();
        $cases = [
            'deletion_outcomes' => ['request_id' => DB::table('account_deletion_requests')->insertGetId(['user_id' => $user->id]), 'actor_id' => $user->id, 'outcome' => 'cancelled'],
            'saved_scholarships' => $key,
            'tracked_applications' => $key,
            'scholarship_reports' => ['revision_id' => $fixture['revision'], 'reported_by' => $user->id, 'reason' => 'deadline'],
            'notifications' => ['id' => $notification, 'user_id' => $user->id, 'type' => 'match', 'data' => '{}', 'deduplication_key' => $notification],
            'mail_deliveries' => ['notification_id' => $notification],
            'candidate_fingerprints' => ['revision_id' => $fixture['revision'], 'digest' => hash('sha256', 'candidate')],
            'scan_schedule' => ['source_id' => $fixture['source'], 'next_scan' => now()],
            'scholarship_events' => ['revision_id' => $fixture['revision'], 'kind' => 'publication', 'occurrence' => 3],
        ];
        try {
            foreach ($cases as $table => $values) {
                DB::table($table)->insert($values);
                $other->beginTransaction();
                try {
                    $other->statement("SET LOCAL lock_timeout = '200ms'");
                    if ($table === 'notifications') {
                        $values['id'] = (string) Str::uuid();
                    }
                    $other->table($table)->insertOrIgnore($values);
                    self::fail("Second writer did not wait on $table");
                } catch (QueryException $error) {
                    self::assertSame('55P03', $error->getCode(), $table);
                } finally {
                    $other->rollBack();
                }
                self::assertSame(0, DB::table($table)->insertOrIgnore($values), $table);
            }
        } finally {
            DB::purge('contender');
        }
    }

    public function test_locked_source_skips_parallel_discovery_and_serializes_review(): void
    {
        self::assertSame('iskolink_test', DB::connection()->getDatabaseName());
        $fixture = DB::table('scholarships as s')->join('scholarship_revisions as r', 'r.scholarship_id', '=', 's.id')
            ->join('source_snapshots as e', 'e.id', '=', 'r.snapshot_id')->where('s.slug', 'browser-science')
            ->where('e.content_hash', hash('sha256', 'browser-science'))->first(['s.id', 'e.source_id', 'r.id as revision']);
        if (! $fixture) {
            $this->markTestSkipped('Requires committed synthetic browser fixture.');
        }
        config(['database.connections.competitor' => config('database.connections.pgsql')]);
        $other = DB::connection('competitor');
        $other->beginTransaction();
        try {
            $other->table('scholarship_sources')->where('id', $fixture->source_id)->lockForUpdate()->sole();
            $other->table('scholarships')->where('id', $fixture->id)->lockForUpdate()->sole();
            self::assertSame('busy', app(Collection::class)->replay($fixture->source_id, 'scheduled', null, true));
            foreach (['scholarships' => $fixture->id, 'scholarship_sources' => $fixture->source_id] as $table => $id) {
                try {
                    DB::transaction(function () use ($table, $id) {
                        DB::statement("SET LOCAL lock_timeout='200ms'");
                        DB::table($table)->where('id', $id)->lockForUpdate()->sole();
                    });
                    self::fail('Competing decision must wait');
                } catch (QueryException $e) {
                    self::assertSame('55P03', $e->getCode());
                }
            }
        } finally {
            $other->rollBack();
            DB::purge('competitor');
        }
    }
}
