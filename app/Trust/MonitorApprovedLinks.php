<?php

namespace App\Trust;

use App\Discovery\PublicTransport;
use App\Operations;
use Illuminate\Support\Facades\DB;

final class MonitorApprovedLinks
{
    public function __construct(private PublicTransport $transport, private LinkMonitor $monitor) {}

    public function check(int $id): int
    {
        if (! config('discovery.collection_enabled') || Operations::paused('outbound') || Operations::paused('collection')) {
            return 0;
        }

        return DB::transaction(function () use ($id) {
            $now = now('UTC');
            $at = $now->toIso8601String();
            if (Operations::paused('outbound') || Operations::paused('collection')) {
                return 0;
            }
            $link = DB::table('scholarship_links as l')->join('approved_application_destinations as a', 'a.link_id', '=', 'l.id')
                ->join('scholarship_revisions as r', 'r.id', '=', 'l.revision_id')->join('source_snapshots as e', 'e.id', '=', 'r.snapshot_id')
                ->join('scholarship_sources as src', 'src.id', '=', 'e.source_id')->join('scholarship_providers as p', 'p.id', '=', 'src.provider_id')
                ->where('p.approval', 'approved')->where('src.approval', 'approved')->where('p.valid_until', '>', $at)->where('src.valid_until', '>', $at)
                ->whereIn('a.exact_url', config('discovery.monitor_urls'))->where('l.id', $id)->whereColumn('l.original_url', 'a.exact_url')->whereNull('a.revoked_at')->where('a.approved_at', '<=', $at)
                ->where('a.expires_at', '>', $at)->whereNotIn('l.health', ['suspicious', 'blocked'])
                ->whereRaw("coalesce((select retry_at from link_health_checks where link_id=l.id order by id desc limit 1),l.checked_at + interval '4 hours','-infinity') <= ?::timestamptz", [$at])
                ->orderByRaw('l.checked_at NULLS FIRST, l.id')->lock('FOR UPDATE SKIP LOCKED')->first(['l.id', 'a.exact_url', 'l.purpose']);
            if (! $link) {
                return 0;
            }
            $start = hrtime(true);
            $final = $link->exact_url;
            try {
                $response = $this->transport->get($final, $final, 0);
            } catch (\DomainException) {
                $response = ['status' => null, 'location' => 'blocked:address', 'body' => ''];
            } catch (\RuntimeException) {
                $response = ['status' => null, 'body' => ''];
            }
            $redirect = $response['location'] ?? null;
            $this->monitor->observe($link->id, $response['status'], $response['status'] ? $final : null, (int) ((hrtime(true) - $start) / 1e6),
                $redirect === null ? [] : [$redirect], null, $response['retry'] ?? null);

            return 1;
        });

    }
}
