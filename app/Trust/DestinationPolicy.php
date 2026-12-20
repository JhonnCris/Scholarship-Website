<?php

namespace App\Trust;

interface DestinationPolicy
{
    public function permits(string $url, string $approvedHost, string $approvedUrl): bool;
}
