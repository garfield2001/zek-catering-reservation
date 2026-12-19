<?php

namespace App\Queries\ReservationRequests;

use App\Models\CustomerTrackingVerification;
use App\Models\ReservationRequest;
use App\Models\User;
use App\Services\ReservationRequest\PhilippineMobileNumber;

class TrackingVerificationHistory
{
    public function __construct(private PhilippineMobileNumber $mobile) {}

    /** @return list<array<string, mixed>> */
    public function forReservationRequest(ReservationRequest $request, User $viewer): array
    {
        $administrator = $viewer->active && $viewer->isAdmin();

        return CustomerTrackingVerification::query()
            ->where('reservation_request_id', $request->id)
            ->with('deliveryAttempts')
            ->latest('id')
            ->get()
            ->map(fn (CustomerTrackingVerification $verification) => [
                'id' => $verification->id,
                'state' => $verification->state->value,
                'state_label' => $this->stateLabel($verification->state->value),
                'delivery_status' => $verification->delivery_status->value,
                'delivery_label' => $this->deliveryLabel($verification->delivery_status->value),
                'failure_label' => $this->failureLabel($verification->delivery_failure_code),
                'expires_at' => $verification->expires_at->toIso8601String(),
                'created_at' => $verification->created_at->toIso8601String(),
                'destination_hint' => $administrator ? $this->mobile->mask($request->customer_mobile) : null,
                'attempts' => $administrator ? $verification->deliveryAttempts->map(fn ($attempt) => [
                    'outcome' => $attempt->outcome,
                    'provider' => $attempt->provider,
                    'attempted_at' => $attempt->attempted_at->toIso8601String(),
                ])->values() : [],
            ])
            ->all();
    }

    private function stateLabel(string $state): string
    {
        return match ($state) {
            'pending_delivery' => 'Waiting to send',
            'active' => 'Code sent and available',
            'expired' => 'Code expired',
            'consumed' => 'Code used',
            'superseded' => 'Replaced by a newer code',
            'locked' => 'Code locked after unsuccessful attempts',
            'delivery_failed' => 'Code could not be delivered',
            default => 'Unknown verification state',
        };
    }

    private function deliveryLabel(string $status): string
    {
        return match ($status) {
            'queued' => 'Queued',
            'attempting' => 'Sending',
            'accepted' => 'Accepted by configured transport',
            'failed' => 'Delivery failed',
            default => 'Unknown delivery state',
        };
    }

    private function failureLabel(?string $failure): ?string
    {
        return match ($failure) {
            'transport_failure' => 'The configured SMS transport did not accept the code.',
            'expired_before_delivery' => 'The code expired before it could be sent.',
            default => null,
        };
    }
}
