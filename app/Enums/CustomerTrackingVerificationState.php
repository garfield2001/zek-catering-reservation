<?php

namespace App\Enums;

enum CustomerTrackingVerificationState: string
{
    case PendingDelivery = 'pending_delivery';
    case Active = 'active';
    case Expired = 'expired';
    case Consumed = 'consumed';
    case Superseded = 'superseded';
    case Locked = 'locked';
    case DeliveryFailed = 'delivery_failed';
}
