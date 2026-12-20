<?php

namespace App\Discovery;

enum Decision: string
{
    case Automatic = 'eligible_for_automatic_publication';
    case Review = 'requires_human_review';
    case Blocked = 'blocked';
    case Duplicate = 'duplicate_or_revision';
    case Irrelevant = 'not_a_scholarship';
    case Insufficient = 'insufficient_evidence';
}
