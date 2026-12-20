<?php

namespace App\Trust;

use App\Models\User;

final class IndependentApproval
{
    // Identity and evidence preconditions only. Enforce recent MFA on the action itself.
    public function eligible(User $requester, User $approver, string $requestedVersion, string $currentVersion): bool
    {
        return ! $requester->is($approver)
            && $requestedVersion !== ''
            && $requestedVersion === $currentVersion
            && $requester->hasPermission('approve-trust-change')
            && $approver->hasPermission('approve-trust-change');
    }
}
