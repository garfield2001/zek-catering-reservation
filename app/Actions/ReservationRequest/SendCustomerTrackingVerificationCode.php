<?php

namespace App\Actions\ReservationRequest;

use App\Enums\CustomerTrackingVerificationDeliveryStatus;
use App\Enums\CustomerTrackingVerificationState;
use App\Jobs\DispatchCustomerTrackingVerification;
use App\Models\CustomerTrackingVerification;
use App\Models\ReservationRequest;
use App\Services\Audit\AuditLogger;
use App\Services\Notifications\Sms\SmsProvider;
use App\Services\ReservationRequest\PhilippineMobileNumber;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;

class SendCustomerTrackingVerificationCode
{
    public function __construct(
        private PhilippineMobileNumber $mobile,
        private SmsProvider $sms,
        private AuditLogger $audit,
    ) {}

    /**
     * @return array{verification: CustomerTrackingVerification|null, request: ReservationRequest|null, state: 'sent'|'cooldown'|'unavailable'|'unknown', retry_after: int|null}
     */
    public function handle(Request $http, string $reference, string $mobile): array
    {
        if (! $this->available()) {
            return ['verification' => null, 'request' => null, 'state' => 'unavailable', 'retry_after' => null];
        }

        $normalized = $this->mobile->normalize($mobile);
        if ($normalized === null) {
            return ['verification' => null, 'request' => null, 'state' => 'unknown', 'retry_after' => null];
        }

        $rateKey = 'customer-tracking-otp:send:'.hash('sha256', $http->ip().'|'.strtoupper(trim($reference)).'|'.$normalized);
        $max = max(1, (int) config('customer-tracking.otp.send_rate_per_hour'));
        if (RateLimiter::tooManyAttempts($rateKey, $max)) {
            return ['verification' => null, 'request' => null, 'state' => 'cooldown', 'retry_after' => RateLimiter::availableIn($rateKey)];
        }
        RateLimiter::hit($rateKey, 3600);

        $result = DB::transaction(function () use ($reference, $normalized): array {
            $request = ReservationRequest::query()
                ->where('reference', strtoupper(trim($reference)))
                ->lockForUpdate()
                ->first();
            if ($request === null || ! $this->mobile->matches($request->customer_mobile, $normalized)) {
                return ['verification' => null, 'request' => null, 'state' => 'unknown', 'retry_after' => null];
            }

            $current = CustomerTrackingVerification::query()
                ->where('reservation_request_id', $request->id)
                ->whereIn('state', [CustomerTrackingVerificationState::PendingDelivery, CustomerTrackingVerificationState::Active])
                ->lockForUpdate()
                ->first();
            if ($current !== null && $current->resend_available_at->isFuture()) {
                return [
                    'verification' => $current,
                    'request' => $request,
                    'state' => 'cooldown',
                    'retry_after' => max(1, now()->diffInSeconds($current->resend_available_at, false)),
                ];
            }
            if ($current !== null && $current->expires_at->isPast()) {
                $current->forceFill([
                    'state' => CustomerTrackingVerificationState::Expired,
                    'expired_at' => now(),
                    'code_ciphertext' => null,
                ])->save();
                $current = null;
            }
            if ($current !== null) {
                $current->forceFill([
                    'state' => CustomerTrackingVerificationState::Superseded,
                    'superseded_at' => now(),
                    'code_ciphertext' => null,
                ])->save();
            }

            $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
            $verification = CustomerTrackingVerification::create([
                'reservation_request_id' => $request->id,
                'code_hash' => Hash::make($code),
                'code_ciphertext' => Crypt::encryptString($code),
                'state' => CustomerTrackingVerificationState::PendingDelivery,
                'attempt_count' => 0,
                'expires_at' => now()->addMinutes(max(1, (int) config('customer-tracking.otp.expires_minutes'))),
                'resend_available_at' => now()->addSeconds(max(0, (int) config('customer-tracking.otp.resend_cooldown_seconds'))),
                'delivery_status' => CustomerTrackingVerificationDeliveryStatus::Queued,
            ]);
            $this->audit->record('reservation_request.customer_tracking_otp_requested', null, $request, null, [
                'verification_id' => $verification->id,
                'expires_at' => $verification->expires_at->toIso8601String(),
            ]);

            return ['verification' => $verification, 'request' => $request, 'state' => 'sent', 'retry_after' => null];
        });

        if ($result['state'] === 'sent') {
            DispatchCustomerTrackingVerification::dispatch($result['verification']->id)
                ->onQueue((string) config('operational-notifications.queue'));
        }

        return $result;
    }

    public function isAvailable(): bool
    {
        return $this->available();
    }

    private function available(): bool
    {
        return (bool) config('customer-tracking.otp.enabled') && $this->sms->supportsOtp();
    }
}
