<?php

namespace Tests;

use App\Catalog\Catalog;
use App\Discovery\Collection;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

// Explicit opt-in only. Committed fixtures are needed for concurrent HTTP
// requests. Never run this against a development or shared test database.
final class ReviewRaceTest extends TestCase
{
    private function staff(): User
    {
        $user = User::factory()->create();
        DB::table('role_user')->insert(['user_id' => $user->id, 'role_id' => DB::table('roles')->where('name', 'administrator')->value('id')]);

        return $user;
    }

    private function signIn(User $user): void
    {
        $this->actingAs($user)->withSession(['staff_id' => $user->id, 'staff_verified_at' => time()]);
    }

    public function test_review_race(): void
    {
        $db = DB::selectOne('select current_database() as db,inet_server_port() as port,host(inet_server_addr()) as host,current_user as role');
        $local = $db->host === '127.0.0.1' && in_array($db->port, [55469, 55472], true) && $db->role === 'drill';
        $ci = getenv('GITHUB_ACTIONS') === 'true' && getenv('ISKO_ISOLATED_RACE') === '1'
            && config('database.connections.pgsql.host') === '127.0.0.1' && ! config('database.connections.pgsql.url')
            && $db->role === 'iskolink_test' && $db->port === 5432 && ! config('database.monster_staging');
        self::assertTrue(app()->environment('testing') && $db->db === 'iskolink_test' && ($local || $ci));
        config(['discovery.collection_enabled' => false, 'mail.default' => 'array']);
        if ($scan = getenv('ISKOLINK_COMPETING_SCAN')) {
            [$actor, $id, $citation] = json_decode($scan, true, flags: JSON_THROW_ON_ERROR);
            $this->signIn(User::findOrFail($actor));
            self::assertSame('busy', app(Collection::class)->replay($id, 'manual', $citation));

            return;
        }
        if ($task = getenv('ISKOLINK_COMPETING_REVIEW')) {
            [$actor,$path,$payload] = json_decode($task, true, flags: JSON_THROW_ON_ERROR);
            $this->signIn(User::findOrFail($actor));
            DB::statement("SET lock_timeout = '25s'");
            $this->post($path, $payload)->assertStatus(409);

            return;
        }

        $transcriber = $this->staff();
        $reviewer = $this->staff();
        $contender = $this->staff();
        foreach (['publish', 'reject', 'suspend', 'quarantine'] as $action) {
            $fixture = CatalogFixture::create('race-'.Str::uuid());
            $source = $fixture['source'];
            $url = 'https://provider.example.test';
            $request = DB::table('source_requests')->insertGetId(['source_id' => $source, 'requested_by' => $transcriber->id,
                'reviewed_url' => $url, 'permission_evidence' => 'Authorized synthetic citation', 'method' => 'transcription',
                'interval_minutes' => 60, 'adapter_version' => 'transcription-v1', 'policy_version' => 'registry-v1', 'expires_at' => now()->addDay()]);
            DB::table('source_approvals')->insert(['request_id' => $request, 'approved_by' => $reviewer->id]);
            $this->signIn($transcriber);
            $title = 'Race '.Str::uuid();
            $citation = ['proposal' => $request, 'page' => 'page one', 'evidence' => 'Synthetic award for students',
                'transcription' => "Title: $title\nProgram ID: award\nCycle: 2030\nDescription: Lab test only\nOpen: yes\nDeadline: 2030-09-01\nBenefits: Tuition\nEligibility: Students"];
            DB::transaction(function () use ($source, $citation, $transcriber, $action) {
                self::assertSame('review', app(Collection::class)->replay($source, 'manual', $citation));
                if ($action !== 'publish') {
                    return;
                }
                putenv('ISKOLINK_COMPETING_SCAN='.json_encode([$transcriber->id, $source, $citation], JSON_THROW_ON_ERROR));
                try {
                    $proc = proc_open([PHP_BINARY, '-d', 'extension=pdo_pgsql', 'vendor/bin/phpunit', '--no-configuration', '--bootstrap', 'vendor/autoload.php', __FILE__],
                        [1 => ['pipe', 'w'], 2 => ['redirect', 1]], $pipes);
                    $output = stream_get_contents($pipes[1]);
                    fclose($pipes[1]);
                    self::assertSame(0, proc_close($proc), $output);
                } finally {
                    putenv('ISKOLINK_COMPETING_SCAN');
                }
            });
            if ($action === 'publish') {
                for ($copy = 0; $copy < 100; $copy++) {
                    self::assertSame('duplicate', app(Collection::class)->replay($source, 'manual', $citation));
                }
            }
            $rev = DB::table('scholarship_revisions')->where('title', $title)->sole();
            $link = DB::table('scholarship_links')->where('revision_id', $rev->id)->sole();
            DB::table('approved_application_destinations')->insert(['link_id' => $link->id, 'exact_url' => $url, 'approved_by' => $reviewer->id, 'approved_at' => now()->subMinute(), 'expires_at' => now()->addDay()]);
            DB::table('scholarship_links')->where('id', $link->id)->update(['health' => 'operational', 'final_url' => $url, 'checked_at' => now(), 'valid_until' => now()->addDay()]);
            $this->signIn($reviewer);
            $path = '/admin/reviews/'.$rev->id;
            $view = $this->get($path)->assertOk();
            $payload = ['action' => 'publish', 'reason' => 'unsafe', 'notes' => 'Synthetic race only', 'stamp' => $view->viewData('stamp'), 'previous' => 0, 'confirm' => 1, 'checks' => array_fill_keys($view->viewData('checks'), 1)];
            if ($action === 'quarantine') {
                $this->post($path, $payload)->assertRedirect();
                $view = $this->get($path)->assertOk();
                $payload['stamp'] = $view->viewData('stamp');
                $payload['previous'] = $view->viewData('last')->id;
            }
            $proc = null;
            $pipes = [];
            try {
                DB::transaction(function () use ($action, $contender, $source, $path, $payload, &$proc, &$pipes) {
                    // Hold the winning decision open until PostgreSQL confirms that the
                    // second HTTP request is actually waiting on this transaction.
                    if ($action === 'suspend') {
                        $this->post('/admin/sources', ['action' => 'suspend', 'id' => $source, 'evidence' => 'Synthetic race only', 'confirm' => 1])->assertRedirect();
                    } else {
                        $this->post($path, ['action' => $action] + $payload)->assertRedirect();
                    }
                    putenv('ISKOLINK_COMPETING_REVIEW='.json_encode([$contender->id, $path, $payload], JSON_THROW_ON_ERROR));
                    $proc = proc_open([PHP_BINARY, '-d', 'extension=pdo_pgsql', 'vendor/bin/phpunit', '--no-configuration', '--bootstrap', 'vendor/autoload.php', __FILE__],
                        [1 => ['pipe', 'w'], 2 => ['redirect', 1]], $pipes, base_path());
                    putenv('ISKOLINK_COMPETING_REVIEW');
                    self::assertIsResource($proc);
                    $limit = microtime(true) + 18;
                    do {
                        if (DB::selectOne('select exists(select from pg_locks where NOT granted AND pg_backend_pid()=any(pg_blocking_pids(pid))) as waiting')->waiting) {
                            return;
                        }
                        usleep(50000);
                    } while (microtime(true) < $limit && proc_get_status($proc)['running']);
                    self::fail('No competing request observed for '.$action);
                });
            } finally {
                if (is_resource($proc)) {
                    $output = stream_get_contents($pipes[1]);
                    fclose($pipes[1]);
                    self::assertSame(0, proc_close($proc), $output);
                }
            }
            $count = in_array($action, ['publish', 'quarantine'], true) ? 1 : 0;
            self::assertSame($count, DB::table('review_actions')->where(['revision_id' => $rev->id, 'action' => 'publish'])->count());
            self::assertSame($count, DB::table('scholarship_events')->where(['revision_id' => $rev->id, 'kind' => 'publication'])->count());
            self::assertSame($action === 'publish', app(Catalog::class)->visible()->where('revision_id', $rev->id)->exists());
            if ($action === 'quarantine') {
                $this->signIn($transcriber);
                $citation['transcription'] .= "\nRequirement: Evidence";
                self::assertSame('blocked', app(Collection::class)->replay($source, 'manual', $citation));
            }
            fwrite(STDERR, "Concurrent $action decision verified\n");
        }
    }
}
