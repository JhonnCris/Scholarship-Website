<?php

namespace App\Discovery;

interface PublicationEligibility
{
    /** Evaluate authoritative records again inside the publishing transaction. */
    public function evaluate(int $candidateId): Decision;
}
