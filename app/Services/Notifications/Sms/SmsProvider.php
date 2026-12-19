<?php

namespace App\Services\Notifications\Sms;

interface SmsProvider
{
    public function name(): string;

    /**
     * OTP use is opt-in. A provider used for ordinary notification logging is
     * not automatically safe for customer authentication messages.
     */
    public function supportsOtp(): bool;

    public function send(string $recipient, string $message): SmsSendResult;
}
