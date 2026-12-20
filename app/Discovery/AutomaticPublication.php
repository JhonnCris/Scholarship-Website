<?php

namespace App\Discovery;

final class AutomaticPublication implements PublicationEligibility
{
    public function evaluate(int $candidateId): Decision
    {
        return Decision::Blocked;
    }

    public function publish(int $id): Decision
    {
        return Decision::Blocked;
    }
}
