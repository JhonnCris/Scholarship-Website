<?php

namespace App\Discovery;

use App\Operations;
use App\Trust\ExactDestination;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

final class FeedInbox
{
    // Public syndication only. A feed never confers publication or article retrieval rights.
    public const SOURCES = [
        'ayala' => ['https://ayala.com/feed/', 'Ayala Corporation', 'Private organization', 60],
        'addu' => ['https://www.addu.edu.ph/feed/', 'Ateneo de Davao University', 'Educational institution', 60],
        'south-cotabato' => ['https://southcotabato.gov.ph/feed/', 'Province of South Cotabato', 'Local government', 60],
        'naga' => ['https://www2.naga.gov.ph/feed/', 'City of Naga', 'Local government', 60],
        'phildev' => ['https://www.phildev.org/feed/', 'PhilDev Foundation', 'Foundation', 60],
        'rafi' => ['https://www.rafi.org.ph/feed/', 'Ramon Aboitiz Foundation Inc.', 'Foundation', 60],
    ];

    public function __construct(private PublicTransport $transport, private ExactDestination $urls) {}

    public function scan(string $key): ?int
    {
        [$url, $name, $type, $minutes] = self::SOURCES[$key];
        if (! config('discovery.collection_enabled') || ! config('discovery.official') || config('discovery.directory_only')
            || Operations::paused('collection') || DB::table('scholarship_providers')->where('registry_key', 'feed-'.$key)
                ->whereIn('approval', ['suspended', 'revoked'])->exists()) {
            return null;
        }
        $cache = Cache::store('database');
        $slot = 'syndication:'.$key;
        if (! $cache->add($slot, true, $minutes * 60)) {
            return null;
        }
        $response = $this->transport->get($url, $url);
        if ($response['status'] !== 200) {
            $delay = $response['retry'] ?? null;
            $seconds = is_numeric($delay) ? (int) $delay : (int) strtotime((string) $delay) - time();
            $cache->put($slot, true, max(86400, $seconds));
            throw new \RuntimeException('Feed unavailable');
        }
        $added = 0;
        foreach ($this->read($key, $response['body']) as $entry) {
            $added += DB::transaction(function () use ($key, $name, $type, $entry) {
                if (Operations::paused('collection')) {
                    return 0;
                }
                $registry = ['registry_key' => 'feed-'.$key];
                DB::table('scholarship_providers')->insertOrIgnore($registry + ['name' => $name, 'approval' => 'pending',
                    'provider_type_id' => DB::table('provider_types')->where('name', $type)->sole()->id]);
                $provider = DB::table('scholarship_providers')->where($registry)->lockForUpdate()->sole();
                if (! in_array($provider->approval, ['pending', 'approved'], true)) {
                    return 0;
                }
                $identity = ['provider_id' => $provider->id, 'official_url' => $entry['url']];
                DB::table('scholarship_sources')->insertOrIgnore($identity + ['approval' => 'discovered']);
                $source = DB::table('scholarship_sources')->where($identity)->lockForUpdate()->sole();
                $text = json_encode($entry, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
                $digest = hash('sha256', $text);
                if (in_array($source->approval, ['suspended', 'revoked'], true)
                    || DB::table('source_snapshots')->where('source_id', $source->id)->orderByDesc('id')->value('content_hash') === $digest) {
                    return 0;
                }
                $id = DB::table('source_snapshots')->insertGetId(['source_id' => $source->id, 'original_url' => $source->official_url,
                    'passage' => $text, 'content_hash' => $digest, 'observed_at' => now()]);
                Operations::log('feed_pending', 'source_snapshots', $id);

                return 1;
            });
        }

        return $added;
    }

    public function read(string $key, string $xml): array
    {
        if (strlen($xml) > 1048576 || preg_match('/<!DOCTYPE|<!ENTITY/i', $xml)) {
            throw new \UnexpectedValueException;
        }
        $dom = new \DOMDocument;
        if (! @$dom->loadXML($xml, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING) || $dom->doctype) {
            throw new \UnexpectedValueException;
        }
        $items = (new \DOMXPath($dom))->query('/rss/channel/item');
        if (! $items || $items->length > 50 || ! $dom->getElementsByTagName('channel')->length) {
            throw new \UnexpectedValueException;
        }
        $host = parse_url(self::SOURCES[$key][0], PHP_URL_HOST);
        $entries = [];
        foreach ($items as $item) {
            if (! $item instanceof \DOMElement) {
                throw new \UnexpectedValueException;
            }
            $value = static fn ($field) => trim($item->getElementsByTagName($field)->item(0)?->textContent ?? '');
            $clean = static fn ($text) => trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
            $title = $clean($value('title'));
            $body = $clean($value('description'));
            $url = $value('link');
            if (! $title || ! $this->urls->permits($url, $host, $url) || str_contains($url, '?')
                || ! preg_match('/\b(scholarships?|iskolar|educational grants?|financial aid)\b/iu', $title.' '.$body)
                || ! preg_match('/\b(apply|applications?|applicants?|intake|deadline|mag-apply|open(?:s|ing)?)\b/iu', $title.' '.$body)
                || preg_match('/\b(awardees|passers|results|graduates|congratulations)\b/iu', $title)) {
                continue;
            }
            $deadline = null;
            if (preg_match('/\bdeadline(?:\s+for applications)?(?:\s+is)?\s*:?\s*([A-Z][a-z]+ \d{1,2}, \d{4})\b/i', $body, $m)) {
                $date = \DateTimeImmutable::createFromFormat('!F j, Y', $m[1]);
                if ($date && $date->format('F j, Y') === $m[1]) {
                    $deadline = $date->format('Y-m-d');
                }
            }
            $entries[$url] = ['feed' => $key, 'url' => $url, 'name' => mb_substr($title, 0, 250),
                'description' => mb_substr($body ?: $title, 0, 1800), 'deadline' => $deadline,
                'risk' => Collection::suspicious($title.' '.$body)];
        }

        return array_values($entries);
    }

    public static function pending()
    {
        return DB::table('source_snapshots as snap')->join('scholarship_sources as src', 'src.id', '=', 'snap.source_id')
            ->join('scholarship_providers as p', 'p.id', '=', 'src.provider_id')
            ->whereIn('p.registry_key', array_map(fn ($key) => 'feed-'.$key, array_keys(self::SOURCES)))
            ->whereIn('src.approval', ['discovered', 'approved'])->whereIn('p.approval', ['pending', 'approved'])
            ->whereExists(fn ($q) => $q->from('audit_logs as a')->whereColumn('a.entity_id', 'snap.id')
                ->where('a.entity_type', 'source_snapshots')->where('a.action', 'feed_pending'))
            ->whereNotExists(fn ($q) => $q->from('audit_logs as d')->whereColumn('d.entity_id', 'snap.id')
                ->where('d.entity_type', 'source_snapshots')->whereIn('d.action', ['feed_reject', 'feed_delete', 'feed_accept']))
            ->whereNotExists(fn ($q) => $q->from('source_snapshots as newer')->whereColumn('newer.source_id', 'src.id')
                ->whereColumn('newer.id', '>', 'snap.id'));
    }
}
