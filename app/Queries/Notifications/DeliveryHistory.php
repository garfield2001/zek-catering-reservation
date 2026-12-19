<?php

namespace App\Queries\Notifications;

use App\Models\NotificationDelivery;
use App\Models\Quotation;
use App\Models\ReservationRequest;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

class DeliveryHistory
{
    /** @return list<array<string, mixed>> */
    public function forReservationRequest(ReservationRequest $request, User $viewer): array
    {
        return $this->summaries(
            NotificationDelivery::query()->where('reservation_request_id', $request->id),
            $viewer,
        );
    }

    /** @return list<array<string, mixed>> */
    public function forQuotation(Quotation $quotation, User $viewer): array
    {
        return $this->summaries(
            NotificationDelivery::query()->where('quotation_id', $quotation->id),
            $viewer,
        );
    }

    /** @return list<array<string, mixed>> */
    /** @param Builder<NotificationDelivery> $query */
    private function summaries(Builder $query, User $viewer): array
    {
        $canViewInternal = $viewer->active && $viewer->isAdmin();

        return $query
            ->when(! $canViewInternal, fn ($deliveries) => $deliveries->where('recipient_kind', 'customer'))
            ->with(['attempts', 'recipientUser:id,name'])
            ->latest('id')
            ->get()
            ->map(function (NotificationDelivery $delivery) use ($canViewInternal): array {
                $latestAttempt = $delivery->attempts->last();

                return [
                    'id' => $delivery->id,
                    'event' => $this->eventLabel($delivery->event_type),
                    'recipient' => $delivery->recipient_kind === 'customer'
                        ? 'Customer'
                        : 'Team member'.($delivery->recipientUser ? ': '.$delivery->recipientUser->name : ''),
                    'channel' => $delivery->channel->value,
                    'status' => $delivery->status->value,
                    'status_label' => $this->statusLabel($delivery->status->value),
                    'transport_label' => $canViewInternal ? $this->transportLabel($latestAttempt?->provider) : null,
                    'failure_label' => $this->failureLabel($delivery->failure_code),
                    'queued_at' => $delivery->queued_at?->toIso8601String(),
                    'last_attempted_at' => $delivery->last_attempted_at?->toIso8601String(),
                    'accepted_at' => $delivery->accepted_at?->toIso8601String(),
                    'failed_at' => $delivery->failed_at?->toIso8601String(),
                    'attempts' => $canViewInternal ? $delivery->attempts->map(fn ($attempt) => [
                        'id' => $attempt->id,
                        'outcome' => $attempt->outcome,
                        'provider' => $attempt->provider,
                        'attempted_at' => $attempt->attempted_at->toIso8601String(),
                    ])->values() : [],
                ];
            })
            ->all();
    }

    private function eventLabel(string $event): string
    {
        return match ($event) {
            'inquiry_acknowledged' => 'Inquiry acknowledgment',
            'inquiry_submitted' => 'New inquiry review',
            'quotation_issued' => 'Quotation issued',
            'quotation_revision_issued' => 'Quotation revision issued',
            'payment_evidence_received' => 'Payment evidence received',
            'payment_evidence_submitted' => 'Payment review needed',
            'payment_verified' => 'Payment verified',
            'payment_rejected' => 'Payment evidence needs attention',
            'reservation_confirmed' => 'Reservation confirmed',
            'reservation_change_submitted' => 'Reservation change review needed',
            'reservation_change_approved' => 'Reservation change approved',
            'reservation_change_declined' => 'Reservation change declined',
            'cancellation_submitted' => 'Cancellation review needed',
            'cancellation_finalized' => 'Cancellation finalized',
            default => 'Operational update',
        };
    }

    private function statusLabel(string $status): string
    {
        return match ($status) {
            'queued' => 'Queued for delivery',
            'attempting' => 'Delivery attempt in progress',
            'accepted' => 'Accepted by configured transport',
            'failed' => 'Delivery failed',
            'suppressed' => 'Not sent',
            default => 'Unknown delivery state',
        };
    }

    private function failureLabel(?string $failure): ?string
    {
        return match ($failure) {
            'email_disabled' => 'Email notifications are disabled.',
            'sms_disabled' => 'SMS notifications are disabled until a provider is configured.',
            'sms_provider_unconfigured' => 'SMS is enabled, but no approved provider adapter is configured.',
            'missing_contact' => 'No contact detail was available for this channel.',
            'invalid_contact' => 'The stored contact detail is not valid for this channel.',
            'transport_failure' => 'The delivery transport did not accept the message after its retry attempts.',
            default => null,
        };
    }

    private function transportLabel(?string $provider): ?string
    {
        return match ($provider) {
            'local_simulation' => 'Simulated locally; no real message was sent.',
            'local_log', 'log' => 'Recorded by a local log transport; no real message was sent.',
            null => null,
            default => 'Accepted by the configured transport.',
        };
    }
}
