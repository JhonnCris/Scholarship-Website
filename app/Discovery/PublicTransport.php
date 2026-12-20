<?php

namespace App\Discovery;

use App\Trust\ExactDestination;

class PublicTransport
{
    public function __construct(private ExactDestination $policy) {}

    protected function addresses(string $host): array
    {
        return gethostbynamel($host.'.') ?: [];
    }

    public function get(string $url, string $approved, int $limit = 1048576): array
    {
        $host = strtolower((string) parse_url($approved, PHP_URL_HOST));
        if (! $this->policy->permits($url, $host, $approved) || str_ends_with($host, '.local') || str_ends_with($host, '.internal')) {
            throw new \DomainException('Unauthorized URL');
        }
        $ips = $this->addresses($host);
        if (! $ips) {
            throw new \RuntimeException('Resolution unavailable');
        }
        foreach ($ips as $ip) {
            if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_GLOBAL_RANGE)) {
                throw new \DomainException('Non-public address');
            }
        }

        return $this->request($url, $host, $ips[0], $limit);
    }

    protected function request(string $url, string $host, string $ip, int $limit): array
    {
        if (! extension_loaded('curl')) {
            throw new \RuntimeException('cURL unavailable');
        }
        $body = '';
        $headers = [];
        $size = 0;
        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_RESOLVE => ["$host:443:$ip"], CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_NOBODY => $limit === 0, CURLOPT_PROXY => '', CURLOPT_FOLLOWLOCATION => false, CURLOPT_SSL_VERIFYPEER => true, CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_CONNECTTIMEOUT => 4, CURLOPT_TIMEOUT => 12, CURLOPT_USERAGENT => 'IskoLink/1.0 authorized-source-monitor',
            CURLOPT_HEADERFUNCTION => function ($ch, $line) use (&$headers, &$size) {
                $size += strlen($line);
                if ($size > 32768) {
                    return 0;
                }
                if (str_contains($line, ':')) {
                    [$k,$v] = explode(':', $line, 2);
                    $headers[strtolower(trim($k))] = trim($v);
                }

                return strlen($line);
            },
            CURLOPT_WRITEFUNCTION => function ($ch, $bytes) use (&$body, $limit) {
                if (strlen($bytes) + strlen($body) > $limit) {
                    return 0;
                }
                $body .= $bytes;

                return strlen($bytes);
            }]);
        if (curl_exec($ch) === false || curl_getinfo($ch, CURLINFO_PRIMARY_IP) !== $ip) {
            throw new \RuntimeException('Fetch failed or exceeded limits');
        }

        return ['status' => curl_getinfo($ch, CURLINFO_RESPONSE_CODE), 'body' => $body, 'location' => $headers['location'] ?? null, 'retry' => $headers['retry-after'] ?? null];
    }
}
