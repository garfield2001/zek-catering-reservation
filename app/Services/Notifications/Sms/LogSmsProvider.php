<?php

namespace App\Services\Notifications\Sms;

use Illuminate\Support\Facades\Log;

class LogSmsProvider implements SmsProvider
{
    public function name(): string
    {
        return 'local_log';
    }

    public function supportsOtp(): bool
    {
        return false;
    }

    public function send(string $recipient, string $message): SmsSendResult
    {
        Log::info('Local SMS notification accepted by log transport.', [
            'recipient_hint' => $this->hint($recipient),
            'length' => mb_strlen($message),
        ]);

        return new SmsSendResult;
    }

    private function hint(string $recipient): string
    {
        return str_repeat('•', max(0, mb_strlen($recipient) - 4)).mb_substr($recipient, -4);
    }
}
