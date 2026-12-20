<?php

namespace App\Discovery;

interface DiscoveryAdapter
{
    /** Parse preserved evidence without fetching arbitrary URLs. */
    public function discover(int $sourceSnapshotId): iterable;
}
