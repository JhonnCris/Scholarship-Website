<?php

namespace Tests\Feature;

use App\Catalog\Catalog;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\CatalogFixture;
use Tests\TestCase;

final class CatalogPerformanceTest extends TestCase
{
    use DatabaseTransactions;

    public function test_rendered_search_and_details_with_three_thousand_cycles(): void
    {
        $fixture = CatalogFixture::create('benchmark-run');
        DB::statement("insert into scholarships(program_id,cycle,slug) select ?, 'cycle-'||n, 'pgbench-'||n from generate_series(1,3000) n", [$fixture['program']]);
        DB::statement("insert into scholarship_revisions(scholarship_id,revision_number,snapshot_id,title,summary,description,reason,created_at,confirmed_open,deadline_date)
        select id,1,?,'Performance fixture '||cycle,'Synthetic STEM sample','Test only','Test',now(),true,current_date+14 from scholarships where program_id=? and slug like 'pgbench-%'", [$fixture['snap'], $fixture['program']]);
        DB::statement("insert into publication_state select id,1,'published',now()-interval '1 minute' from scholarships where program_id=? and slug like 'pgbench-%'", [$fixture['program']]);
        DB::statement("insert into scholarship_verification_records(revision_id,method,status,checked_at,expires_at)
        select id,'automatic','verified',now()-interval '1 hour',now()+interval '1 day' from scholarship_revisions where snapshot_id=? and title like 'Performance fixture%'", [$fixture['snap']]);
        self::assertSame(3001, DB::table('scholarships')->where('program_id', $fixture['program'])->count());
        $query = app(Catalog::class)->search(['q' => 'STEM', 'status' => ['open']], true)->limit(11);
        if (getenv('PROFILE_SEARCH')) {
            foreach ([app(Catalog::class)->visible()->where('slug', 'pgbench-50'), app(Catalog::class)->forSlug('pgbench-50')] as $index => $detail) {
                $detail->limit(1);
                $analysis = DB::select('EXPLAIN (ANALYZE,BUFFERS) '.$detail->toSql(), $detail->getBindings());
                file_put_contents(storage_path('logs/qa-detail-'.$index.'.txt'), implode("\n", array_column($analysis, 'QUERY PLAN')));
            }
            $plan = DB::select('EXPLAIN (ANALYZE,BUFFERS) '.$query->toSql(), $query->getBindings());
            file_put_contents(storage_path('logs/search-plan.txt'), implode("\n", array_column($plan, 'QUERY PLAN')));
        }
        $sqlMs = 0;
        $queries = 0;
        DB::listen(function ($event) use (&$sqlMs, &$queries) {
            $queries++;
            $sqlMs += $event->time;
        });
        foreach (['/search?q=STEM&status[]=open', '/scholarships/pgbench-50'] as $url) {
            $samples = [];
            $sql = [];
            for ($i = 0; $i <= 20; $i++) {
                $sqlMs = 0;
                $queries = 0;
                $start = hrtime(true);
                $this->get($url)->assertOk()->assertSee('Performance fixture');
                $sql[] = $sqlMs;
                $samples[] = round((hrtime(true) - $start) / 1e6, 2);
            }
            $first = array_shift($samples);
            sort($samples);
            array_shift($sql);
            sort($sql);
            fwrite(STDERR, "queries $queries peak ".memory_get_peak_usage(true)." SQL p95 {$sql[18]} ms ");
            fwrite(STDERR, "$url first {$first} ms median ".(($samples[9] + $samples[10]) / 2)." warm p95 {$samples[18]} ms max {$samples[19]} ms\n");
            if (str_starts_with($url, '/search')) {
                self::assertLessThanOrEqual(1000, $samples[18]);
            }
        }
        foreach (['deadline', 'newest', 'updated', 'relevance'] as $order) {
            $start = hrtime(true);
            $page = fn ($number) => app(Catalog::class)->search(['q' => 'Performance fixture', 'sort' => $order])->forPage($number, 10)->get()->pluck('slug')->all();
            $first = $page(1);
            self::assertCount(10, $first);
            self::assertSame($first, $page(1));
            $second = $page(2);
            self::assertCount(10, $second);
            self::assertSame([], array_intersect($first, $second));
            fwrite(STDERR, "$order three full queries ".round((hrtime(true) - $start) / 1e6, 2)." ms\n");
        }
        $this->get('/search?cycle=cycle-1000')->assertOk()->assertSee('/scholarships/pgbench-1000', false);
        $this->get('/search?q=STEM&page=2')->assertOk()->assertSee('Performance fixture');
    }
}
