<?php

namespace App\Trust;

use DateTimeImmutable;

final class VerificationWindow
{
    public function current(
        DateTimeImmutable $now,
        ?DateTimeImmutable $reviewed,
        ?DateTimeImmutable $checked,
        ?DateTimeImmutable $expires,
        bool $nearDeadline,
    ): bool {
        $manual = $nearDeadline ? 7 : 30;
        $technical = $nearDeadline ? 6 : 24;

        return $reviewed && $checked && $expires && $now < $expires
            && $reviewed <= $now && $checked <= $now
            && $now->getTimestamp() - $reviewed->getTimestamp() < $manual * 86400
            && $now->getTimestamp() - $checked->getTimestamp() < $technical * 3600;
    }
}
