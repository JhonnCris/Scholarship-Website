<?php

namespace App\Trust;

enum ProviderApproval: string
{
    case Pending = 'pending';
    case Approved = 'approved';
    case Suspended = 'suspended';
    case Revoked = 'revoked';
}
