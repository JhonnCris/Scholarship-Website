<?php

namespace App\Catalog;

use App\Discovery\InitialCatalog;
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
        return $this->links($listing)[$purpose] ?? null;
    }

    /** One fresh authorization snapshot per render or exit. Never reuse it across requests. */
    public function links(object $listing): array
    {
        if (Operations::paused('outbound')) {
            return [];
        }
        $now = now('UTC');
        $rows = DB::table('scholarship_links as l')
            ->join('approved_application_destinations as a', 'a.link_id', '=', 'l.id')
            ->where('l.revision_id', $listing->revision_id)->whereIn('l.purpose', ['source', 'application'])
            ->where('l.health', 'operational')->whereNull('a.revoked_at')
            ->where('a.approved_at', '<=', $now)->where('a.expires_at', '>', $now)
            ->where('l.valid_until', '>', $now)->whereNotNull('l.checked_at')
            ->whereColumn('l.original_url', 'a.exact_url')->whereColumn('l.final_url', 'a.exact_url')->get();
        // Initial authority is limited to the pinned announcement, never an application destination.
        if ($listing->method === 'owner' && ! $rows->contains('purpose', 'source')) {
            $source = DB::table('scholarship_links as l')
                ->join('scholarship_revisions as r', 'r.id', '=', 'l.revision_id')
                ->join('source_snapshots as e', 'e.id', '=', 'r.snapshot_id')
                ->where('l.revision_id', $listing->revision_id)->where('l.purpose', 'source')
                ->whereColumn('l.final_url', 'e.original_url')->whereColumn('l.original_url', 'e.original_url')
                ->where('l.health', 'operational')->whereNotNull('l.checked_at')->where('l.valid_until', '>', $now)
                ->whereNotExists(fn ($q) => $q->from('approved_application_destinations')->whereColumn('link_id', 'l.id'))
                ->first(['l.*', 'e.original_url as exact_url', 'e.observed_at as approved_at']);
            if ($source && InitialCatalog::enabled()) {
                $rows->push($source);
            }
        }
        $links = [];
        foreach ($rows as $row) {
            if ($row->purpose === 'application' && $listing->availability !== 'open') {
                continue;
            }
            $links[$row->purpose] = $this->verifiedLink($listing, $row, $now->toDateTimeImmutable());
        }
        $links['contact'] = $this->providerEmail($listing, $links['source'] ?? null);

        return array_filter($links);
    }

    private function verifiedLink(object $listing, object $row, DateTimeImmutable $now): ?object
    {
        $near = $listing->deadline && $listing->deadline <= now('Asia/Manila')->addDays(7)->toDateString();
        if (! $this->window->current($now, new DateTimeImmutable($listing->checked_at),
            new DateTimeImmutable($row->checked_at), new DateTimeImmutable($row->valid_until), $near)) {
            return null;
        }
        $host = Uri::parse($row->exact_url)?->getHost();
        if (! $host || ! $this->policy->permits($row->final_url, $host, $row->exact_url)) {
            return null;
        }

        return (object) ['id' => $row->id, 'host' => $host, 'url' => $row->final_url, 'version' => hash('sha256', json_encode([$row->final_url, $row->approved_at], JSON_THROW_ON_ERROR)), 'checked' => $row->checked_at];
    }

    private function providerEmail(object $listing, ?object $source): ?object
    {
        // A reviewed instruction must agree with the original, currently approved source.
        if ($listing->method !== 'human' || ! $listing->instructions) {
            return null;
        }
        $pattern = '/^(?:Contact|Email|Contact email|For inquiries)\h*:\h*([a-z0-9._+\-]+@[a-z0-9.\-]+)\h*\r?$/im';
        if (preg_match_all($pattern, $listing->instructions, $matches) !== 1) {
            return null;
        }
        $email = $matches[1][0];
        if (! $source || ! filter_var($email, FILTER_VALIDATE_EMAIL)
            || strtolower(substr(strrchr($email, '@'), 1)) !== preg_replace('/^www\./', '', $source->host)) {
            return null;
        }
        $passage = DB::table('scholarship_revisions as r')
            ->join('source_snapshots as e', 'e.id', '=', 'r.snapshot_id')
            ->where('r.id', $listing->revision_id)->where('e.original_url', $source->url)->value('e.passage');
        if (! $passage || preg_match_all($pattern, $passage, $original) !== 1 || $original[1][0] !== $email) {
            return null;
        }

        return (object) ['id' => $source->id, 'host' => $email, 'url' => 'mailto:'.$email,
            'version' => hash('sha256', $source->version.'|'.$email), 'checked' => $source->checked];
    }
}
