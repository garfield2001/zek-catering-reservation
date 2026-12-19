<?php

namespace App\Jobs;

use App\Enums\CustomerTrackingVerificationDeliveryStatus;
use App\Enums\CustomerTrackingVerificationState;
use App\Models\CustomerTrackingVerification;
use App\Models\CustomerTrackingVerificationDeliveryAttempt;
use App\Services\Notifications\Sms\SmsProvider;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use LogicException;
use Throwable;

/**
 * Carries only the verification row ID. Plaintext OTPs never enter a durable
 * queue payload; the short-lived encrypted ciphertext is unlocked only here.
 */
class DispatchCustomerTrackingVerification implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [30, 120];

    public function __construct(public readonly int $verificationId)
    {
        $this->afterCommit();
    }

    public function handle(SmsProvider $sms): void
    {
        $verification = DB::transaction(function (): ?CustomerTrackingVerification {
            $verification = CustomerTrackingVerification::query()
                ->with('reservationRequest')
                ->lockForUpdate()
                ->find($this->verificationId);
            if ($verification === null
                || $verification->state !== CustomerTrackingVerificationState::PendingDelivery
                || $verification->delivery_status !== CustomerTrackingVerificationDeliveryStatus::Queued) {
                return null;
            }
            if ($verification->expires_at->isPast()) {
                $verification->forceFill([
                    'state' => CustomerTrackingVerificationState::Expired,
                    'delivery_status' => CustomerTrackingVerificationDeliveryStatus::Failed,
                    'expired_at' => now(),
                    'delivery_failed_at' => now(),
                    'delivery_failure_code' => 'expired_before_delivery',
                    'code_ciphertext' => null,
                ])->save();

                return null;
            }
            $verification->forceFill([
                'delivery_status' => CustomerTrackingVerificationDeliveryStatus::Attempting,
                'last_delivery_attempt_at' => now(),
            ])->save();

            return $verification->fresh(['reservationRequest']);
        });

        if ($verification === null) {
            return;
        }

        try {
            $ciphertext = $verification->code_ciphertext;
            if (! is_string($ciphertext) || $ciphertext === '') {
                throw new LogicException('The verification code is no longer available for delivery.');
            }
            $code = Crypt::decryptString($ciphertext);
            $result = $sms->send(
                $verification->reservationRequest->customer_mobile,
                $this->message($code, $verification),
            );
            $this->recordAccepted($verification, $sms->name(), $result->providerMessageId);
        } catch (Throwable $exception) {
            $this->recordFailure($verification);
            if (($this->attempts() + 1) < $this->tries) {
                throw $exception;
            }
        }
    }

    private function message(string $code, CustomerTrackingVerification $verification): string
    {
        $remaining = max(1, now()->diffInMinutes($verification->expires_at, false));

        return "ZEK Catering: Your Track Your Request verification code is {$code}. It expires in {$remaining} minutes. Do not share this code.";
    }

    private function recordAccepted(CustomerTrackingVerification $attempt, string $provider, ?string $messageId): void
    {
        DB::transaction(function () use ($attempt, $provider, $messageId): void {
            $verification = CustomerTrackingVerification::query()->lockForUpdate()->findOrFail($attempt->id);
            if ($verification->state !== CustomerTrackingVerificationState::PendingDelivery) {
                return;
            }
            CustomerTrackingVerificationDeliveryAttempt::create([
                'customer_tracking_verification_id' => $verification->id,
                'attempt_number' => $this->nextAttemptNumber($verification->id),
                'provider' => $provider,
                'outcome' => 'accepted',
                'provider_message_id' => $messageId,
                'attempted_at' => now(),
            ]);
            $verification->forceFill([
                'state' => CustomerTrackingVerificationState::Active,
                'delivery_status' => CustomerTrackingVerificationDeliveryStatus::Accepted,
                'delivery_accepted_at' => now(),
                'delivery_failed_at' => null,
                'delivery_failure_code' => null,
                'code_ciphertext' => null,
            ])->save();
        });
    }

    private function recordFailure(CustomerTrackingVerification $attempt): void
    {
        $final = ($this->attempts() + 1) >= $this->tries;
        DB::transaction(function () use ($attempt, $final): void {
            $verification = CustomerTrackingVerification::query()->lockForUpdate()->findOrFail($attempt->id);
            if ($verification->state !== CustomerTrackingVerificationState::PendingDelivery) {
                return;
            }
            CustomerTrackingVerificationDeliveryAttempt::create([
                'customer_tracking_verification_id' => $verification->id,
                'attempt_number' => $this->nextAttemptNumber($verification->id),
                'provider' => 'sms',
                'outcome' => 'failed',
                'failure_code' => 'transport_failure',
                'attempted_at' => now(),
            ]);
            $verification->forceFill($final ? [
                'state' => CustomerTrackingVerificationState::DeliveryFailed,
                'delivery_status' => CustomerTrackingVerificationDeliveryStatus::Failed,
                'delivery_failed_at' => now(),
                'delivery_failure_code' => 'transport_failure',
                'code_ciphertext' => null,
            ] : [
                'delivery_status' => CustomerTrackingVerificationDeliveryStatus::Queued,
                'delivery_failure_code' => 'transport_failure',
            ])->save();
        });
    }

    private function nextAttemptNumber(int $verificationId): int
    {
        return ((int) CustomerTrackingVerificationDeliveryAttempt::query()
            ->where('customer_tracking_verification_id', $verificationId)
            ->max('attempt_number')) + 1;
    }
}
