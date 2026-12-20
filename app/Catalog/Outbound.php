<?php

namespace App\Catalog;

use App\Operations;
use App\Trust\ExactDestination;
use App\Trust\VerificationWindow;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use Uri\Rfc3986\Uri;

final class Outbound
{
    public function __construct(private ExactDestination $policy, private VerificationWindow $window) {}

    public function approved(object $listing, string $purpose): ?object
    {
        if (Operations::paused('outbound')) {
            return null;
        }
        if ($purpose === 'application' && $listing->availability !== 'open') {
            return null;
        }
        $now = now('UTC');
        $row = DB::table('scholarship_links as l')
            ->join('approved_application_destinations as a', 'a.link_id', '=', 'l.id')
            ->where('l.revision_id', $listing->revision_id)->where('l.purpose', $purpose)
            ->where('l.health', 'operational')->whereNull('a.revoked_at')
            ->where('a.approved_at', '<=', $now)->where('a.expires_at', '>', $now)
            ->where('l.valid_until', '>', $now)->whereNotNull('l.checked_at')
            ->whereColumn('l.original_url', 'a.exact_url')->whereColumn('l.final_url', 'a.exact_url')->first();
        if (! $row) {
            return null;
        }
        $near = $listing->deadline && $listing->deadline <= now('Asia/Manila')->addDays(7)->toDateString();
        if (! $this->window->current($now->toDateTimeImmutable(), new DateTimeImmutable($listing->checked_at),
            new DateTimeImmutable($row->checked_at), new DateTimeImmutable($row->valid_until), $near)) {
            return null;
        }
        $host = Uri::parse($row->exact_url)?->getHost();
        if (! $host || ! $this->policy->permits($row->final_url, $host, $row->exact_url)) {
            return null;
        }

        return (object) ['id' => $row->id, 'host' => $host, 'url' => $row->final_url, 'version' => hash('sha256', json_encode([$row->final_url, $row->approved_at], JSON_THROW_ON_ERROR)), 'checked' => $row->checked_at];
    }
}
