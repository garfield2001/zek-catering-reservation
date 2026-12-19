<?php

namespace App\Services\Notifications\Sms;

final readonly class SmsSendResult
{
    public function __construct(public ?string $providerMessageId = null) {}
}
