<?php

namespace App\Services\Notifications\Sms;

use Illuminate\Support\Facades\Log;
use LogicException;

/**
 * Local/testing-only transport. Its private log channel intentionally contains
 * the complete message so a developer can complete an OTP flow without a real
 * carrier account. AppServiceProvider refuses to bind this in production.
 */
class SimulationSmsProvider implements SmsProvider
{
    public function name(): string
    {
        return 'local_simulation';
    }

    public function supportsOtp(): bool
    {
        return app()->environment(['local', 'testing']);
    }

    public function send(string $recipient, string $message): SmsSendResult
    {
        if (! $this->supportsOtp()) {
            throw new LogicException('The SMS simulation transport is unavailable outside local and testing environments.');
        }

        Log::channel((string) config('operational-notifications.sms.simulation_log_channel'))
            ->info('SIMULATED SMS — never a real delivery.', [
                'recipient' => $recipient,
                'message' => $message,
            ]);

        return new SmsSendResult('simulation-'.str()->uuid());
    }
}
