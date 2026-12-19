<?php

namespace App\Enums;

enum OperationalNotificationStatus: string
{
    case Queued = 'queued';
    case Attempting = 'attempting';
    case Accepted = 'accepted';
    case Failed = 'failed';
    case Suppressed = 'suppressed';
}
