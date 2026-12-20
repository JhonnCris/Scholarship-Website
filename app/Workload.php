<?php

namespace App;

enum Workload: string
{
    case Safety = 'safety';
    case LinkHealth = 'links';
    case Deadlines = 'deadlines';
    case Publication = 'publication';
    case Notifications = 'notifications';
    case Discovery = 'discovery';
    case Extraction = 'extraction';
    case Analytics = 'analytics';
}
