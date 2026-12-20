<?php

namespace App\Trust;

enum Availability: string
{
    case Upcoming = 'upcoming';
    case Open = 'open';
    case Closed = 'closed';
    case Unknown = 'unknown';
}
