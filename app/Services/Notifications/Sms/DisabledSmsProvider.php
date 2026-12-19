<?php

namespace App\Services\Notifications\Sms;

use LogicException;

class DisabledSmsProvider implements SmsProvider
{
    public function name(): string
    {
        return 'disabled';
    }

    public function supportsOtp(): bool
    {
        return false;
    }

    public function send(string $recipient, string $message): SmsSendResult
    {
        throw new LogicException('SMS delivery is disabled.');
    }
}
