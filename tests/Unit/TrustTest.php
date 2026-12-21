<?php

namespace Tests\Unit;

use App\Trust\ExactDestination;
use App\Trust\VerificationWindow;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

final class TrustTest extends TestCase
{
    public function test_exact_form_only(): void
    {
        $policy = new ExactDestination;
        $form = 'https://docs.google.com/forms/d/example?cycle=2';
        self::assertTrue($policy->permits($form, 'docs.google.com', $form));
        self::assertFalse($policy->permits($form.'0', 'docs.google.com', $form));
    }

    public function test_rejects_ambiguous_or_unauthorized_destinations(): void
    {
        foreach (['https://evil-example.org', 'https://example.org.invalid', 'https://exаmple.org',
            'http://example.org', 'https://x@example.org', 'https://example.org:8080',
            'https://example.org/%2e%2e/', 'https://example.org/../', 'https://example.org/%zz',
            'https://example.org\\@invalid', 'https://127.0.0.1', 'https://[::1]', 'https://169.254.169.254'] as $url) {
            self::assertFalse((new ExactDestination)->permits($url, 'example.org', $url), $url);
        }
    }

    public function test_freshness_is_exclusive_and_checks_cannot_renew_reviews(): void
    {
        $now = new DateTimeImmutable('2026-01-01T00:00:00Z');
        $window = new VerificationWindow;
        $expiry = $now->modify('+1 day');
        foreach ([true, false] as $near) {
            self::assertTrue($window->current($now, $now, $now, $expiry, $near));
            self::assertFalse($window->current($now, $now, $now, $now, $near));
            self::assertFalse($window->current($now, $now, $now->modify($near ? '-6 hours' : '-24 hours'), $expiry, $near));
            self::assertFalse($window->current($now, $now->modify($near ? '-7 days' : '-30 days'), $now, $expiry, $near));
        }
    }
}
