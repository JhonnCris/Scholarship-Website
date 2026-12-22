<?php

namespace App\Http\Controllers;

use App\Http\Middleware\UsageMeter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

final class UsageController extends Controller
{
    public const LIMITS = [
        'hours' => ['Render', 'Instance hours', 750, 'h'],
        'bandwidth' => ['Render', 'Outbound bandwidth', 5, 'GB'],
        'build' => ['Render', 'Build minutes', 500, 'min'],
        'operations' => ['Prisma', 'Database operations', 200000, ''],
        'storage' => ['Prisma', 'Database size', 2, 'GiB'],
        'daily' => ['Mailjet', 'Emails today', 200, ''],
        'monthly' => ['Mailjet', 'Emails this month', 6000, ''],
    ];

    private function key(): string
    {
        return 'usage:confirmed:'.now('UTC')->format('Y-m');
    }

    public function save(Request $request)
    {
        abort_unless($request->user()->hasPermission('view-health') && $request->user()->hasRole('super_administrator'), 403);
        $rules = [];
        foreach (['hours', 'bandwidth', 'build', 'operations'] as $field) {
            $rules[$field] = ['nullable', $field === 'operations' ? 'integer' : 'numeric', 'min:0', 'max:1000000000'];
        }
        $values = $request->validate($rules);
        $sample = UsageMeter::sample();
        $saved = Cache::get($this->key(), []);
        foreach ($values as $field => $amount) {
            if ($amount !== null) {
                $saved[$field] = ['value' => (float) $amount, 'at' => time(), 'start' => $sample['start'] ?? null, 'offset' => $sample[$field] ?? 0];
            }
        }
        Cache::put($this->key(), $saved, now('UTC')->addMonthNoOverflow()->startOfMonth());

        return redirect()->route('usage')->with('status', 'Usage readings saved.');
    }

    private function mail(): ?array
    {
        $key = config('mail.mailers.mailjet.key');
        $secret = config('mail.mailers.mailjet.secret');
        if (! $key || ! $secret) {
            return null;
        }
        $now = now('UTC');
        try {
            return Cache::store('file')->remember('usage-mail-'.hash('sha256', $key.$now->toDateString()), 600, function () use ($key, $secret, $now) {
                $response = Http::withBasicAuth($key, $secret)->withoutRedirecting()->connectTimeout(2)->timeout(4)
                    ->get('https://api.mailjet.com/v3/REST/statcounters', [
                        'CounterSource' => 'APIKey', 'CounterTiming' => 'Message', 'CounterResolution' => 'Day',
                        'FromTS' => $now->copy()->startOfMonth()->timestamp, 'ToTS' => $now->timestamp, 'Limit' => 100,
                    ]);
                $rows = $response->json('Data');
                if (! $response->ok() || ! is_array($rows) || count($rows) !== $response->json('Count')) {
                    return null;
                }
                $counts = ['daily' => 0, 'monthly' => 0, 'at' => $now->timestamp];
                foreach ($rows as $row) {
                    if (! isset($row['Timeslice']) || ! is_numeric($row['MessageSentCount'] ?? null)) {
                        return null;
                    }
                    $date = substr($row['Timeslice'], 0, 10);
                    if (str_starts_with($date, $now->format('Y-m'))) {
                        $counts['monthly'] += $row['MessageSentCount'];
                        if ($date === $now->toDateString()) {
                            $counts['daily'] += $row['MessageSentCount'];
                        }
                    }
                }

                return $counts;
            });
        } catch (\Throwable) {
            return null;
        }
    }

    public function show(Request $request)
    {
        abort_unless($request->user()->hasPermission('view-health'), 403);
        $saved = Cache::get($this->key(), []);
        $sample = UsageMeter::sample();
        $mail = $this->mail();
        $synced = Cache::store('database')->get('usage:providers:'.now('UTC')->format('Y-m'), []);
        $groups = [];
        foreach (self::LIMITS as $id => [$provider,$label,$limit,$unit]) {
            $reading = $saved[$id] ?? null;
            $value = $reading['value'] ?? null;
            $at = $reading['at'] ?? null;
            $source = $reading ? 'Manual' : 'No reading';
            if (isset($synced[$id])) {
                $value = $synced[$id]['value'];
                $at = $synced[$id]['at'];
                $source = in_array($id, ['hours', 'build'], true) ? 'Render estimate' : $provider.' API';
                if (now()->timestamp - $at > 3900) {
                    $source .= ' · Stale';
                }
            } elseif (isset($sample[$id])) {
                $same = $reading && $reading['start'] === $sample['start'];
                $value = ($value ?? 0) + $sample[$id] - ($same ? $reading['offset'] : 0);
                $source = $same ? 'Estimate from reading' : 'Partial estimate';
                $at ??= $sample['start'];
            } elseif ($id === 'storage') {
                $value = DB::selectOne('select pg_database_size(current_database()) as bytes')->bytes / 1073741824;
                $source = 'PostgreSQL';
                $at = time();
            } elseif (in_array($id, ['daily', 'monthly'], true)) {
                $value = $mail[$id] ?? null;
                $source = $mail ? 'Mailjet API' : 'Unavailable';
                $at = $mail['at'] ?? null;
            }
            $percent = $value === null ? null : (int) floor(100 * $value / $limit);
            $groups[$provider][] = compact('id', 'label', 'unit', 'limit', 'value', 'source', 'at', 'percent');
        }

        return view('usage', compact('groups', 'synced', 'saved'));
    }
}
