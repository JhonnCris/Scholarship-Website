<?php

namespace App\Discovery;

use App\Trust\ExactDestination;
use Illuminate\Support\Facades\DB;

final class OfficialCalls
{
    public static function eligible(): array
    {
        return array_filter(config('official_calls'), fn ($call) => isset($call['deadline'], $call['benefits'], $call['level'], $call['type'])
            && app(ExactDestination::class)->permits($call['url'], (string) parse_url($call['url'], PHP_URL_HOST), $call['url']));
    }

    public static function version(array $call): string
    {
        return hash('sha256', json_encode($call, JSON_THROW_ON_ERROR));
    }

    public static function propose(string $key, array $call, int $actor, string $evidence, string $expires): void
    {
        DB::transaction(function () use ($key, $call, $actor, $evidence, $expires) {
            $identity = ['registry_key' => 'official-'.$key];
            DB::table('scholarship_providers')->insertOrIgnore($identity + ['name' => $call['provider'],
                'provider_type_id' => DB::table('provider_types')->where('name', $call['type'])->sole()->id]);
            $provider = DB::table('scholarship_providers')->where($identity)->lockForUpdate()->sole();
            abort_unless($provider->name === $call['provider'] && in_array($provider->approval, ['pending', 'approved'], true), 409);
            $target = ['provider_id' => $provider->id, 'official_url' => $call['url']];
            DB::table('scholarship_sources')->insertOrIgnore($target);
            $source = DB::table('scholarship_sources')->where($target)->lockForUpdate()->sole();
            abort_unless(in_array($source->approval, ['pending', 'approved'], true), 409);
            $latest = DB::table('source_requests')->where('source_id', $source->id)->orderByDesc('id')->first();
            abort_if($latest && now()->lt($latest->expires_at), 409, 'An active proposal already exists.');
            DB::table('source_requests')->insert(['source_id' => $source->id, 'requested_by' => $actor, 'reviewed_url' => $call['url'],
                'access_mode' => 'replay', 'permission_evidence' => self::version($call)."\n".$evidence,
                'method' => 'transcription', 'adapter_version' => 'transcription-v1', 'interval_minutes' => 1440,
                'policy_version' => 'registry-v1', 'automatic' => false, 'expires_at' => $expires]);
        }, 3);
    }

    public static function citation(string $key, array $call, int $proposal, string $evidence): array
    {
        $fields = ['Program ID' => $key, 'Title' => $call['title'], 'Cycle' => $call['cycle'],
            'Description' => $call['area'].'. '.$call['eligibility'], 'Eligibility' => $call['eligibility'],
            'Benefits' => $call['benefits'], 'Deadline' => $call['deadline']];
        if (isset($call['instructions'])) {
            $fields['Instructions'] = $call['instructions'];
        }
        if (isset($call['opens']) || ($call['confirmed_open'] ?? false)) {
            $fields['Open'] = 'yes';
        }
        $lines = [];
        foreach ($fields as $label => $value) {
            $lines[] = $label.': '.$value;
        }

        return ['proposal' => $proposal, 'page' => $call['cycle'], 'evidence' => $evidence, 'transcription' => implode("\n", $lines)];
    }

    public static function classify(int $id, array $call): void
    {
        $level = DB::table('education_levels')->where('name', $call['level'])->sole()->id;
        DB::table('revision_levels')->insert(['revision_id' => $id, 'value_id' => $level]);
        // Only infer categories that follow directly from the reviewed provider type.
        $category = match ($call['type']) {
            'Government agency' => 'Government',
            'Foundation' => 'Private foundations',
            'Local government' => 'Local government',
            default => null,
        };
        if ($category !== null) {
            $categoryId = DB::table('scholarship_categories')->where('name', $category)->sole()->id;
            DB::table('revision_categories')->insert(['revision_id' => $id, 'value_id' => $categoryId]);
        }
        $regions = DB::table('regions');
        if ($call['area'] === 'Nationwide' || isset($call['regions'])) {
            if (isset($call['regions'])) {
                $regions->whereIn('name', $call['regions']);
            }
            foreach ($regions->pluck('id') as $region) {
                DB::table('revision_regions')->insert(['revision_id' => $id, 'value_id' => $region]);
            }
        }
        $rules = [['and', null, null, 'Published criteria'], ['eq', 'education_level_id', (string) $level, 'Applicant level: '.$call['level']]];
        if ($call['entry'] ?? false) {
            $rules[] = ['clarify', null, null, 'Confirm first-entry status, grades and other requirements with the provider'];
        }
        foreach ($call['conditions'] ?? [] as $condition) {
            $rules[] = $condition;
        }
        foreach ($rules as $index => [$operation, $field, $operand, $original]) {
            DB::table('eligibility_rules')->insert(compact('operation', 'field', 'operand', 'original') +
                ['revision_id' => $id, 'node' => $index + 1, 'parent' => $index ? 1 : null]);
        }
    }
}
