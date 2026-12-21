<?php

namespace App\Discovery;

use App\Trust\ExactDestination;
use Illuminate\Support\Facades\DB;

final class StoredAnnouncement implements DiscoveryAdapter
{
    public function transcription(string $text): array
    {
        foreach (preg_split('/\R/u', $text) as $line) {
            if (trim($line) !== '' && ! preg_match('/^\s*(Title|Program ID|Cycle|Description|Deadline|Instructions|Benefits|Eligibility|Open|Requirement|Application URL)\s*:\s*\S/i', $line)) {
                throw new \UnexpectedValueException;
            }
        }

        return $this->validate($this->labelled($text));
    }

    public function discover(int $sourceSnapshotId): iterable
    {
        $snapshot = DB::table('source_snapshots')->where('id', $sourceSnapshotId)->sole();
        $text = trim($snapshot->passage);
        if (strlen($text) > 1048576 || ! mb_check_encoding($text, 'UTF-8')) {
            throw new \UnexpectedValueException('Unsupported document size or encoding');
        }
        $method = DB::table('snapshot_receipts as receipt')->join('source_collection_runs as run', 'run.id', '=', 'receipt.run_id')->join('source_requests as r', 'r.id', '=', 'run.request_id')->where('receipt.snapshot_id', $snapshot->id)->orderByDesc('run.id')->value('r.method');
        if (in_array($method, ['document', 'sitemap'], true)) {
            throw new \UnexpectedValueException;
        }
        if ($method === 'transcription') {
            $doc = json_decode($text, true, 8, JSON_THROW_ON_ERROR);
            yield $this->transcription($doc['transcription'] ?? '');

            return;
        }
        if (str_starts_with($text, '<')) {
            if (preg_match('/<!ENTITY|<!DOCTYPE[^>]+(?:SYSTEM|PUBLIC)/i', $text)) {
                throw new \UnexpectedValueException;
            }
            $dom = new \DOMDocument;
            $flags = LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING;
            if ($method === 'rss') {
                if (! @$dom->loadXML($text, $flags) || $dom->doctype) {
                    throw new \UnexpectedValueException;
                }
                $items = (new \DOMXPath($dom))->query('/rss/channel/item');
                if (! $items || ! $items->length || $items->length > 30) {
                    throw new \UnexpectedValueException;
                }
                foreach ($items as $item) {
                    if (! $item instanceof \DOMElement) {
                        throw new \UnexpectedValueException;
                    }
                    $title = $item->getElementsByTagName('title')->item(0)?->textContent;
                    $desc = $item->getElementsByTagName('description')->item(0)?->textContent ?? '';
                    yield $this->validate($this->labelled('Title: '.$title."\n".strip_tags(preg_replace('~<br\s*/?>~i', "\n", $desc))));
                }

                return;
            }
            $dom->loadHTML('<?xml encoding="UTF-8">'.$text, $flags);
            $xpath = new \DOMXPath($dom);
            $scripts = $xpath->query('//script[@type="application/ld+json"]');
            if (! $scripts->length) {
                $nodes = $xpath->query('//article');
                if (! $nodes->length || $nodes->length > 30) {
                    throw new \UnexpectedValueException;
                }
                foreach ($nodes as $article) {
                    $lines = [];
                    foreach ($xpath->query('.//h1|.//h2|.//p|.//li', $article) as $node) {
                        $lines[] = (str_starts_with($node->nodeName, 'h') ? 'Title: ' : '').trim($node->textContent);
                    }
                    yield $this->validate($this->labelled(implode("\n", $lines)));
                }

                return;
            }
            if ($scripts->length !== 1) {
                throw new \UnexpectedValueException;
            }
            $text = $scripts->item(0)->textContent;
        }
        $row = json_decode($text, true, 12, JSON_THROW_ON_ERROR);
        $list = is_array($row) && array_is_list($row) ? $row : [$row];
        if (! $list || count($list) > 30) {
            throw new \UnexpectedValueException;
        }
        foreach ($list as $entry) {
            yield $this->validate($entry);
        }
    }

    private function labelled(string $text): array
    {
        $fields = ['open' => 'open', 'opens' => 'opens', 'title' => 'name', 'program id' => 'identifier', 'cycle' => 'cycle', 'description' => 'description', 'deadline' => 'deadline', 'instructions' => 'instructions', 'benefits' => 'benefits', 'eligibility' => 'eligibility', 'application url' => 'applicationUrl'];
        $row = ['@type' => 'Scholarship'];
        foreach (preg_split('/\R/u', $text) as $line) {
            if (! str_contains($line, ':')) {
                continue;
            }
            [$key,$value] = array_map('trim', explode(':', $line, 2));
            $key = strtolower($key);
            if ($key === 'requirement') {
                $row['requirements'][] = $value;
            } elseif (isset($fields[$key])) {
                if (isset($row[$fields[$key]])) {
                    throw new \UnexpectedValueException;
                }
                $row[$fields[$key]] = $key === 'open' ? match (strtolower($value)) {
                    'yes' => true,'no' => false,default => throw new \UnexpectedValueException
                } : $value;
            }
        }

        return $row;
    }

    private function validate(mixed $row): array
    {
        if (! is_array($row) || ($row['@type'] ?? null) !== 'Scholarship') {
            throw new \UnexpectedValueException('Unsupported announcement');
        }
        $valid = validator($row, [
            'identifier' => ['required', 'string', 'max:100', 'regex:/^[A-Za-z0-9_.-]+$/D'],
            'cycle' => 'required|string|max:80', 'name' => 'required|string|max:250', 'description' => 'required|string|max:20000',
            'benefits' => 'nullable|string|max:6000', 'eligibility' => 'nullable|string|max:6000', 'instructions' => 'nullable|string|max:6000',
            'open' => 'sometimes|boolean', 'deadline' => 'nullable|date_format:Y-m-d', 'requirements' => 'array|list|max:80', 'requirements.*' => 'required|string|max:500|distinct',
            'applicationUrl' => 'nullable|string|max:1500',
            'opens' => 'nullable|date_format:Y-m-d',
        ]);
        if ($valid->fails()) {
            throw new \UnexpectedValueException('Unsupported or inconsistent fields');
        }
        $v = $valid->validated();
        if (isset($v['opens'], $v['deadline']) && $v['opens'] > $v['deadline']) {
            throw new \UnexpectedValueException('Inconsistent announcement dates');
        }
        $v['cycle'] = trim($v['cycle']);
        foreach (array_merge(array_values($v), $v['requirements'] ?? []) as $field) {
            if (is_string($field) && str_contains($field, "\0")) {
                throw new \UnexpectedValueException('Invalid text');
            }
        }
        if (isset($v['applicationUrl']) && ! app(ExactDestination::class)->permits($v['applicationUrl'], strtolower((string) parse_url($v['applicationUrl'], PHP_URL_HOST)), $v['applicationUrl'])) {
            throw new \UnexpectedValueException('Invalid application destination');
        }

        return $v;
    }
}
