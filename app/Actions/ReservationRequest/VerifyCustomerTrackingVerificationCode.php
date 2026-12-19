<?php

namespace App\Actions\ReservationRequest;

use App\Enums\CustomerTrackingVerificationState;
use App\Models\CustomerTrackingVerification;
use App\Models\ReservationRequest;
use App\Services\Audit\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

class VerifyCustomerTrackingVerificationCode
{
    public function __construct(private AuditLogger $audit) {}

    public function handle(Request $http, int $verificationId, int $expectedReservationRequestId, string $code): ReservationRequest
    {
        $rateKey = 'customer-tracking-otp:verify:'.hash('sha256', $http->ip().'|'.$verificationId);
        $maximum = max(1, (int) config('customer-tracking.otp.verify_rate_per_15_minutes'));
        if (RateLimiter::tooManyAttempts($rateKey, $maximum)) {
            throw $this->invalid('Too many verification attempts. Request a new code or wait before trying again.');
        }

        $request = DB::transaction(function () use ($verificationId, $expectedReservationRequestId, $code): ?ReservationRequest {
            $verification = CustomerTrackingVerification::query()
                ->with('reservationRequest')
                ->lockForUpdate()
                ->find($verificationId);
            if ($verification === null
                || $verification->reservation_request_id !== $expectedReservationRequestId
                || $verification->state !== CustomerTrackingVerificationState::Active
                || $verification->expires_at->isPast()) {
                return null;
            }

            if (! Hash::check($code, $verification->code_hash)) {
                $attempts = $verification->attempt_count + 1;
                $verification->forceFill(['attempt_count' => $attempts]);
                if ($attempts >= $this->maximumAttempts()) {
                    $verification->forceFill([
                        'state' => CustomerTrackingVerificationState::Locked,
                        'locked_at' => now(),
                    ]);
                }
                $verification->save();

                return null;
            }

            $verification->forceFill([
                'state' => CustomerTrackingVerificationState::Consumed,
                'consumed_at' => now(),
                'code_ciphertext' => null,
            ])->save();
            $this->audit->record('reservation_request.customer_tracking_otp_verified', null, $verification->reservationRequest, null, [
                'verification_id' => $verification->id,
            ]);

            return $verification->reservationRequest;
        });

        if ($request === null) {
            RateLimiter::hit($rateKey, 15 * 60);
            throw $this->invalid('We could not verify that code. Request a new code if it has expired or you have used all attempts.');
        }

        RateLimiter::clear($rateKey);

        return $request;
    }

    private function invalid(string $message): ValidationException
    {
        return ValidationException::withMessages(['verification_code' => $message]);
    }

    private function maximumAttempts(): int
    {
        // The database protects the counter at five. Environment configuration
        // may tighten the limit for an incident, but must never weaken it.
        return min(5, max(1, (int) config('customer-tracking.otp.max_attempts')));
    }
}
