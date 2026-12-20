<?php

namespace App\Discovery;

final class PublicationPolicy
{
    public function allowsAutomation(Decision $decision, bool $sourceAuthorized): bool
    {
        return false;
    }
}
