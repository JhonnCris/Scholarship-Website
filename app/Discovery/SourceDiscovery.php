<?php

namespace App\Discovery;

interface SourceDiscovery
{
    /** Return untrusted leads only. A lead cannot authorize a fetch or a publication. */
    public function leads(int $scopeId): iterable;
}
