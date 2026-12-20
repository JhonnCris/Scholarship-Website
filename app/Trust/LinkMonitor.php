<?php

namespace App\Trust;

use App\Catalog\Announcements;
use Illuminate\Support\Facades\DB;

final class LinkMonitor
{
    public function __construct(private ExactDestination $policy, private Announcements $events) {}

    // Only trusted worker observations. Never expose this interface to HTTP callers.
    public function observe(int $id, ?int $status, ?string $destination, int $milliseconds, array $redirects = [], ?string $fingerprint = null, ?string $retryAfter = null): string
    {
        return DB::transaction(function () use ($id, $status, $destination, $milliseconds, $redirects, $fingerprint, $retryAfter) {
            $revision = DB::table('scholarship_links as l')->join('scholarship_revisions as r', 'r.id', '=', 'l.revision_id')->where('l.id', $id)->sole(['r.id', 'r.scholarship_id']);
            DB::table('scholarships')->where('id', $revision->scholarship_id)->lockForUpdate()->sole();
            $link = DB::table('scholarship_links')->where('id', $id)->lockForUpdate()->sole();
            $now = now('UTC');
            $at = $now->toIso8601String();
            $approved = DB::table('approved_application_destinations')->where('link_id', $id)->whereNull('revoked_at')->where('expires_at', '>', $at)
                ->where('approved_at', '<=', $at)->lockForUpdate()->first();
            $unsafe = $redirects !== [] || ($approved && $approved->exact_url !== $link->original_url);
            foreach ([...$redirects, ...($destination === null ? [] : [$destination])] as $url) {
                $expected = $approved?->exact_url ?? $link->original_url;
                if (! $this->policy->permits($url, strtolower((string) parse_url($expected, PHP_URL_HOST)), $expected)) {
                    $unsafe = true;
                }
            }
            $held = in_array($link->health, ['blocked', 'suspicious'], true);
            $result = match (true) {
                $held => 'blocked',
                $unsafe => 'suspicious',
                in_array($status, [404, 410], true) => 'broken',
                ! $approved || ! $destination || $status === null || $status < 200 || $status >= 300 => 'unavailable',
                default => 'operational',
            };
            $recent = DB::table('link_health_checks')->where('link_id', $id)->orderByDesc('id')->limit(6)->pluck('result');
            $attempts = 0;
            foreach ($recent as $prior) {
                if ($prior !== 'unavailable') {
                    break;
                }$attempts++;
            }
            $delay = is_numeric($retryAfter) ? (int) $retryAfter : (int) strtotime($retryAfter ?? '') - time();
            $retry = $result === 'unavailable' ? $now->copy()->addSeconds(max(min($delay, 31536000), ($status === 429 ? 3600 : 900) * (2 ** $attempts)))->toIso8601String() : null;
            $check = DB::table('link_health_checks')->insertGetId(['link_id' => $id, 'checked_at' => $at, 'response_code' => $status,
                'final_url' => $destination, 'duration_ms' => $milliseconds, 'fingerprint' => $fingerprint, 'result' => $result, 'retry_at' => $retry]);

            if ($held) {
                return $result;
            }
            DB::table('scholarship_links')->where('id', $id)->update(['health' => $result, 'checked_at' => $at, 'final_url' => $destination,
                'valid_until' => $result === 'operational' ? $now->copy()->addHours(24)->min($approved->expires_at)->toIso8601String() : null]);
            if ($unsafe) {
                DB::table('scholarship_risk_findings')->insert(['scholarship_id' => $revision->scholarship_id, 'reason' => 'Unauthorized destination. Investigate link check '.$check, 'severity' => 'blocking', 'detected_at' => $at]);
                $this->events->record($revision->id, 'unsafe', $check);
            }

            return $result;
        }, 3);
    }
}
