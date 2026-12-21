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
