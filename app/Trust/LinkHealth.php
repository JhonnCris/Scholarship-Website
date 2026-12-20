<?php

namespace App\Trust;

enum LinkHealth: string
{
    case Unchecked = 'unchecked';
    case Operational = 'operational';
    case TemporarilyUnavailable = 'temporarily_unavailable';
    case Broken = 'broken';
    case Suspicious = 'suspicious';
    case Blocked = 'blocked';
}
