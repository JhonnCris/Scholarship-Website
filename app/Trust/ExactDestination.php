<?php

namespace App\Trust;

use Uri\Rfc3986\Uri;

final class ExactDestination implements DestinationPolicy
{
    // Inputs for approval must come from the current evidence record.
    // Authorization alone never grants permission to make a network request.
    public function permits(#[\SensitiveParameter] string $url, string $approvedHost, #[\SensitiveParameter] string $approvedUrl): bool
    {
        if ($url !== $approvedUrl || ! preg_match('~\Ahttps://([a-zA-Z0-9.-]+)(?::443)?(?:[/?][!-\x7e]*)?\z~D', $url, $match)) {
            return false;
        }

        $host = strtolower($match[1]);
        if ($host !== $approvedHost || ! filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME)
            || ! preg_match('/\.[a-z]{2,63}$/D', $host) || str_contains($host, 'xn--')
            || strpbrk($url, '\\#') !== false || preg_match('~%(?:0.|1.|7f|25|2e|2f|5c)|/(?:\.|\.\.)(?:/|\?|$)~i', $url)) {
            return false;
        }

        $uri = Uri::parse($url);

        return $uri !== null && $uri->getHost() === $host && $uri->getUserInfo() === null;
    }
}
