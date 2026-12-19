<?php

namespace App\Services\Notifications\Sms;

interface SmsProvider
{
    public function name(): string;

    public function send(string $recipient, string $message): SmsSendResult;
}
