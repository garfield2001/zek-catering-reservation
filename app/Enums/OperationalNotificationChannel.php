<?php

namespace App\Enums;

enum OperationalNotificationChannel: string
{
    case Email = 'email';
    case Sms = 'sms';
}
