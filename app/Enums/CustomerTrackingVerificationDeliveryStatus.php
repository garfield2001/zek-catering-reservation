<?php

namespace App\Enums;

enum CustomerTrackingVerificationDeliveryStatus: string
{
    case Queued = 'queued';
    case Attempting = 'attempting';
    case Accepted = 'accepted';
    case Failed = 'failed';
}
