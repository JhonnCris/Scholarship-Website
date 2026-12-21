<?php

namespace Tests;

use Illuminate\Support\Facades\DB;

final class CatalogFixture
{
    public static function create(string $key): array
    {
        if (! app()->environment('testing') || DB::selectOne('select current_database() as db')->db !== 'iskolink_test') {
            throw new \RuntimeException('Test database required.');
        }
        $valid = ['valid_until' => now()->addDays(14), 'approval' => 'approved'];
        $provider = DB::table('scholarship_providers')->insertGetId($valid + ['registry_key' => $key, 'name' => 'Sample Science Council', 'provider_type_id' => DB::table('provider_types')->min('id')]);
        $source = DB::table('scholarship_sources')->insertGetId($valid + ['provider_id' => $provider, 'official_url' => 'https://provider.example.test']);
        $snap = DB::table('source_snapshots')->insertGetId(['source_id' => $source, 'original_url' => 'https://provider.example.test/grants', 'passage' => 'Synthetic test evidence', 'content_hash' => hash('sha256', $key), 'observed_at' => now()]);
        $program = DB::table('scholarship_programs')->insertGetId(['provider_id' => $provider, 'program_key' => 'science']);
        $id = DB::table('scholarships')->insertGetId(['program_id' => $program, 'slug' => $key, 'cycle' => '2026-2027']);
        $revision = DB::table('scholarship_revisions')->insertGetId(['scholarship_id' => $id, 'revision_number' => 1, 'snapshot_id' => $snap, 'title' => 'Science and technology grant · SAMPLE', 'summary' => 'Financial assistance for students pursuing eligible STEM degree programs.', 'description' => 'Synthetic scholarship for isolated testing.', 'reason' => 'Initial test publication', 'created_at' => now(), 'confirmed_open' => true, 'deadline_date' => now('Asia/Manila')->addDays(3)->toDateString()]);
        DB::table('publication_state')->insert(['scholarship_id' => $id, 'revision_number' => 1, 'status' => 'published', 'published_at' => now()->subSecond()]);
        DB::table('scholarship_verification_records')->insert(['revision_id' => $revision, 'method' => 'automatic', 'status' => 'verified', 'checked_at' => now()->subHour(), 'expires_at' => now()->addDay()]);
        DB::table('revision_levels')->insert(['revision_id' => $revision, 'value_id' => DB::table('education_levels')->where('name', 'Undergraduate')->value('id')]);
        DB::table('revision_regions')->insert(['revision_id' => $revision, 'value_id' => DB::table('regions')->where('name', 'XI')->value('id')]);
        DB::table('revision_programs')->insert(['revision_id' => $revision, 'program' => 'Physics']);

        return compact('id', 'source', 'provider', 'revision', 'program', 'snap');
    }
}
