<?php

namespace App\Trust;

enum ScholarshipTrust: string
{
    case PendingVerification = 'pending_verification';
    case Verified = 'verified';
    case RecheckRequired = 'recheck_required';
    case Quarantined = 'quarantined';
    case Rejected = 'rejected';
}
