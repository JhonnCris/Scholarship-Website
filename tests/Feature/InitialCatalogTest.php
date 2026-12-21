<?php

namespace Tests\Feature;

use App\Catalog\Catalog;
use App\Discovery\InitialCatalog;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class InitialCatalogTest extends TestCase
{
    use DatabaseTransactions;

    public function test_supplement_is_pinned_checked_and_does_not_replace_existing_data(): void
    {
        config(['discovery.official' => true, 'discovery.directory_only' => false]);
        $this->travelTo(now('Asia/Manila')->setDate(2026, 12, 21)->setTime(18, 0)->utc());
        $service = app(InitialCatalog::class);
        $service->populate([]);
        $extra = InitialCatalog::supplement();
        self::assertSame(['R61', 'R66', 'R67', 'R68', 'R69'], array_keys($extra));
        $this->get('/search?q=NASCENT')->assertDontSee('Student-Athlete Scholarship');
        $checks = array_fill_keys([...array_column($extra, 'url'), $extra['R61']['date_evidence']], now('UTC')->toIso8601String());
        try {
            $service->populate(array_slice($checks, 0, 5), true);
            self::fail('Missing independent date evidence must block the import.');
        } catch (\DomainException $e) {
            self::assertStringContainsString('fresh source checks', $e->getMessage());
        }
        self::assertSame(['inserted' => 5, 'open' => 5], $service->populate($checks, true));
        self::assertSame(['inserted' => 0], $service->populate($checks, true));
        $this->get('/search')->assertSee('Search results (59)');
        $this->get('/search?status[]=open')->assertSee('Search results (6)')->assertSee('France Excellence')->assertSee('NASCENT SAS');
        $this->get('/search?status[]=closed')->assertSee('Search results (35)');
        $this->get('/search?status[]=upcoming')->assertSee('Search results (4)');
        $this->get('/scholarships/official-r67-20261221')->assertOk()->assertSee('20:00 PHT');
        config(['official_calls.egei-2027.url' => 'https://other.example.test']);
        self::assertSame([], InitialCatalog::supplement());
        $this->get('/search')->assertSee('Search results (54)');
    }

    public function test_owner_mandate_is_exact_idempotent_and_never_republishes_moderated_cycles(): void
    {
        config(['discovery.official' => true, 'discovery.directory_only' => false]);
        $this->travelTo(now('Asia/Manila')->setDate(2026, 12, 21)->setTime(16, 59)->utc());
        $initial = app(InitialCatalog::class);
        $catalog = app(Catalog::class);
        $data = config('initial_scholarships');
        $counts = $initial->populate(array_fill_keys(array_column($data, 'url'), now('UTC')->toIso8601String()));
        self::assertSame(count($data), $counts['inserted']);
        self::assertSame(2, $counts['open']);
        self::assertSame(4, $counts['upcoming']);
        self::assertSame(0, $initial->populate([])['inserted']);
        $this->get('/')->assertOk()->assertSee('JDS')->assertSee('Stipendium');
        $this->get('/search?status[]=closed')->assertOk()->assertSee('Closed')->assertDontSee('Stipendium');
        $this->get('/search?status[]=upcoming')->assertOk()->assertSee('SM College');
        $davao = DB::table('regions')->where('name', 'XI')->sole()->id;
        $this->get('/search?regions[]='.$davao.'&status[]=upcoming')->assertSee('SM College');
        $this->get('/search?q=Stipendium')->assertSee('Stipendium Hungaricum');
        $this->get('/search?q=Stipendium&status[]=closed')->assertSee('Remove keyword and keep filters');
        foreach (['ebsu', 'EBSU+scholarship', 'EBSU+Scholarships'] as $term) {
            $this->get('/search?q='.$term.'&status[]=closed')->assertOk()->assertSee('Search results (6)')->assertSee('STEP Financial Assistance')->assertDontSee('Next</a>', false);
        }
        $this->get('/search?q=EBSU+scholarship&status[]=open')->assertSee('Search results (0)');
        $this->get('/search')->assertOk()->assertSee('Page 1 of 6')->assertSee('5 pages left');
        $this->get('/search?status[]=closed&page=3')->assertOk()->assertSee('Page 3 of 4')->assertSee('1 page left')
            ->assertSee('status%5B0%5D=closed&amp;page=2', false)->assertSee('status%5B0%5D=closed&amp;page=4', false);
        $this->get('/search?status[]=closed&page=4')->assertOk()->assertSee('Last page')->assertDontSee('rel="next"', false);
        $this->get('/search?q=EBSU&page=4')->assertRedirect('/search?q=EBSU');
        $slug = 'official-r29-20261221';
        $item = $catalog->forSlug($slug)->sole();
        $this->get('/scholarships/'.$slug)->assertOk()->assertSee('View official source');
        $this->travel(2)->minutes();
        $this->get('/search?status[]=open')->assertDontSee('JDS');
        $this->get('/scholarships/'.$slug)->assertOk()->assertSee('Applications closed');
        $this->assertDatabaseMissing('scholarship_events', ['revision_id' => $item->revision_id]);
        $this->assertDatabaseHas('audit_logs', ['entity_id' => $item->revision_id, 'entity_type' => 'scholarship_revisions', 'action' => InitialCatalog::ACTION]);
        DB::table('publication_state')->where('scholarship_id', $item->id)->update(['status' => 'archived']);
        self::assertSame(0, $initial->populate([])['inserted']);
        $this->get('/scholarships/'.$slug)->assertNotFound();
        $this->travelTo(now('Asia/Manila')->setDate(2027, 1, 1)->startOfDay()->utc());
        $this->get('/search?status[]=open')->assertSee('SM College');
        config(['initial_scholarships.C3.url' => 'https://other.example.test/']);
        $this->get('/search?status[]=open')->assertDontSee('SM College');
    }
}
