<?php

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Tests\CatalogFixture;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (! $app->environment('testing') || DB::selectOne('select current_database() as db')->db !== 'iskolink_test') {
    throw new RuntimeException('Wrong environment');
}
DB::transaction(function () {
    $key = 'browser-science';
    $known = DB::table('scholarships')->where('slug', $key)->first();
    if (! $known) {
        $fixture = CatalogFixture::create($key);
        DB::table('revision_requirements')->insert(['revision_id' => $fixture['revision'], 'requirement' => 'Proof of enrollment']);

        return;
    }
    $sample = DB::table('scholarship_revisions as r')->join('source_snapshots as e', 'e.id', '=', 'r.snapshot_id')
        ->join('scholarship_sources as src', 'src.id', '=', 'e.source_id')->join('scholarship_providers as p', 'p.id', '=', 'src.provider_id')
        ->where('r.scholarship_id', $known->id)->where('p.registry_key', $key)->where('e.content_hash', hash('sha256', $key))
        ->where('src.official_url', 'https://provider.example.test')->where('r.revision_number', 1)
        ->sole(['r.id', 'r.deadline_date', 'src.id as source', 'p.id as provider']);
    DB::table('revision_requirements')->insertOrIgnore(['revision_id' => $sample->id, 'requirement' => 'Proof of enrollment']);
    $valid = now()->addDays(14);
    DB::table('scholarship_sources')->where('id', $sample->source)->where('valid_until', '<', now()->addDay())->update(['valid_until' => $valid]);
    DB::table('scholarship_providers')->where('id', $sample->provider)->where('valid_until', '<', now()->addDay())->update(['valid_until' => $valid]);
    $latest = DB::table('scholarship_verification_records')->where('revision_id', $sample->id)->orderByDesc('checked_at')->orderByDesc('id')->first();
    if ($latest && $latest->status === 'verified' && now()->addHours(2)->gte($latest->expires_at)) {
        DB::table('scholarship_verification_records')->insert(['revision_id' => $sample->id, 'method' => 'automatic', 'status' => 'verified', 'checked_at' => now(), 'expires_at' => now()->addDay()]);
    }
    if ($sample->deadline_date <= now('Asia/Manila')->toDateString()) {
        DB::table('scholarship_revisions')->where('id', $sample->id)->update(['deadline_date' => now('Asia/Manila')->addDays(3)->toDateString()]);
    }
});
