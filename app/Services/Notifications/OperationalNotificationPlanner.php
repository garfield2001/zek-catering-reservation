<?php

namespace App\Services\Notifications;

use App\Enums\OperationalNotificationChannel;
use App\Enums\OperationalNotificationStatus;
use App\Jobs\DispatchOperationalNotification;
use App\Models\CancellationRequest;
use App\Models\NotificationDelivery;
use App\Models\Payment;
use App\Models\Quotation;
use App\Models\QuotationVersion;
use App\Models\Reservation;
use App\Models\ReservationChangeRequest;
use App\Models\ReservationRequest;
use App\Models\User;
use App\Services\Access\PermissionResolver;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Plans durable transactional communications only after a business Action has
 * committed. Planning errors are recorded safely and can never reverse a
 * reservation, quotation, payment, or cancellation decision.
 */
class OperationalNotificationPlanner
{
    public function __construct(
        private NotificationContent $content,
        private PermissionResolver $permissions,
    ) {}

    public function inquiryAcknowledged(ReservationRequest $attempt): void
    {
        $request = ReservationRequest::query()->find($attempt->id);
        if ($request === null) {
            return;
        }
        $content = $this->content->inquiryAcknowledgment($request);
        $this->publish([
            ...$this->customerPlans(
                $request,
                null,
                'inquiry_acknowledged',
                'reservation_request',
                $request->id,
                $content,
                url('/track-request'),
            ),
            ...$this->internalPlans(
                $request,
                null,
                'inquiry_submitted',
                'reservation_request',
                $request->id,
                $this->content->internal(
                    "New inquiry {$request->reference}",
                    "A new catering inquiry {$request->reference} needs review.",
                ),
                url("/admin/reservation-requests/{$request->id}"),
                fn (User $user): bool => $this->permissions->allows($user, 'reservation_request.manage'),
            ),
        ]);
    }

    public function quotationIssued(QuotationVersion $attempt): void
    {
        $version = QuotationVersion::query()->with('quotation.reservationRequest')->find($attempt->id);
        if ($version === null) {
            return;
        }
        $quotation = $version->quotation;
        $event = $version->version_number > 1 ? 'quotation_revision_issued' : 'quotation_issued';
        $this->publish($this->customerPlans(
            $quotation->reservationRequest,
            $quotation,
            $event,
            'quotation_version',
            $version->id,
            $this->content->quotationIssued($version),
            // Keep customer access within the established Track Your Request
            // boundary. A notification must never become an alternate access
            // credential for a quotation or disclose its public token.
            url('/track-request'),
        ));
    }

    public function paymentEvidenceReceived(Payment $attempt): void
    {
        $payment = Payment::query()->with(['quotation.reservationRequest', 'reservationRequest'])->find($attempt->id);
        if ($payment === null) {
            return;
        }
        ['request' => $request, 'quotation' => $quotation] = $this->paymentContext($payment);
        if ($request === null && $quotation === null) {
            return;
        }
        $this->publish([
            ...$this->customerPlans(
                $request,
                $quotation,
                'payment_evidence_received',
                'payment',
                $payment->id,
                $this->content->paymentEvidenceReceived($payment),
                url('/track-request'),
            ),
            ...$this->internalPlans(
                $request,
                $quotation,
                'payment_evidence_submitted',
                'payment',
                $payment->id,
                $this->content->internal(
                    "Payment evidence needs review for {$this->reference($payment)}",
                    'Customer payment evidence was submitted and needs Administrator verification.',
                ),
                $quotation ? url("/admin/quotations/{$quotation->id}") : url('/admin/payments'),
                fn (User $user): bool => $user->active && $user->isAdmin(),
            ),
        ]);
    }

    public function paymentReviewed(Payment $attempt, bool $verified): void
    {
        $payment = Payment::query()->with(['quotation.reservationRequest', 'reservationRequest'])->find($attempt->id);
        if ($payment === null) {
            return;
        }
        ['request' => $request, 'quotation' => $quotation] = $this->paymentContext($payment);
        if ($request === null && $quotation === null) {
            return;
        }
        $this->publish($this->customerPlans(
            $request,
            $quotation,
            $verified ? 'payment_verified' : 'payment_rejected',
            'payment',
            $payment->id,
            $verified ? $this->content->paymentVerified($payment) : $this->content->paymentRejected($payment),
            url('/track-request'),
        ));
    }

    public function reservationConfirmed(Reservation $attempt): void
    {
        $reservation = Reservation::query()->with('quotation.reservationRequest')->find($attempt->id);
        if ($reservation === null) {
            return;
        }
        $this->publish($this->customerPlans(
            $reservation->quotation->reservationRequest,
            $reservation->quotation,
            'reservation_confirmed',
            'reservation',
            $reservation->id,
            $this->content->reservationConfirmed($reservation),
            url('/track-request'),
        ));
    }

    public function reservationChangeSubmitted(ReservationChangeRequest $attempt): void
    {
        $change = ReservationChangeRequest::query()->with('quotation.reservationRequest')->find($attempt->id);
        if ($change === null) {
            return;
        }
        $this->publish($this->internalPlans(
            $change->quotation->reservationRequest,
            $change->quotation,
            'reservation_change_submitted',
            'reservation_change_request',
            $change->id,
            $this->content->internal(
                "Reservation change needs review for {$change->quotation->reference}",
                'A reservation change request needs Administrator review.',
            ),
            url("/admin/reservations/quotations/{$change->quotation_id}"),
            fn (User $user): bool => $user->active && $user->isAdmin(),
        ));
    }

    public function reservationChangeReviewed(ReservationChangeRequest $attempt, bool $approved): void
    {
        $change = ReservationChangeRequest::query()->with('quotation.reservationRequest')->find($attempt->id);
        if ($change === null) {
            return;
        }
        $this->publish($this->customerPlans(
            $change->quotation->reservationRequest,
            $change->quotation,
            $approved ? 'reservation_change_approved' : 'reservation_change_declined',
            'reservation_change_request',
            $change->id,
            $this->content->reservationChangeReviewed($change, $approved),
            url('/track-request'),
        ));
    }

    public function cancellationSubmitted(CancellationRequest $attempt): void
    {
        $cancellation = CancellationRequest::query()->with('quotation.reservationRequest')->find($attempt->id);
        if ($cancellation === null) {
            return;
        }
        $this->publish($this->internalPlans(
            $cancellation->quotation->reservationRequest,
            $cancellation->quotation,
            'cancellation_submitted',
            'cancellation_request',
            $cancellation->id,
            $this->content->internal(
                "Cancellation request needs review for {$cancellation->quotation->reference}",
                'A customer cancellation request needs Administrator review.',
            ),
            url("/admin/reservations/quotations/{$cancellation->quotation_id}"),
            fn (User $user): bool => $user->active && $user->isAdmin(),
        ));
    }

    public function cancellationFinalized(CancellationRequest $attempt): void
    {
        $cancellation = CancellationRequest::query()->with('quotation.reservationRequest')->find($attempt->id);
        if ($cancellation === null) {
            return;
        }
        $this->publish($this->customerPlans(
            $cancellation->quotation->reservationRequest,
            $cancellation->quotation,
            'cancellation_finalized',
            'cancellation_request',
            $cancellation->id,
            $this->content->cancellationFinalized($cancellation),
            url('/track-request'),
        ));
    }

    /**
     * @param  array<int, array<string, mixed>>  $plans
     */
    private function publish(array $plans): void
    {
        try {
            $queued = DB::transaction(function () use ($plans): array {
                $deliveries = [];
                foreach ($plans as $plan) {
                    $delivery = NotificationDelivery::firstOrCreate(
                        ['deduplication_key' => $plan['deduplication_key']],
                        $plan,
                    );
                    if ($delivery->wasRecentlyCreated && $delivery->status === OperationalNotificationStatus::Queued) {
                        $deliveries[] = $delivery->id;
                    }
                }

                return $deliveries;
            });
            foreach ($queued as $deliveryId) {
                DispatchOperationalNotification::dispatch($deliveryId)
                    ->onQueue((string) config('operational-notifications.queue'));
            }
        } catch (QueryException $exception) {
            Log::error('Operational notification planning failed.', [
                'exception' => $exception::class,
            ]);
        } catch (Throwable $exception) {
            Log::error('Operational notification dispatch could not be queued.', [
                'exception' => $exception::class,
            ]);
        }
    }

    /**
     * @param  array{subject: string, heading: string, body: string, action_label: string, sms: string}  $content
     * @return array<int, array<string, mixed>>
     */
    private function customerPlans(?ReservationRequest $request, ?Quotation $quotation, string $event, string $sourceType, int $sourceId, array $content, string $emailActionUrl): array
    {
        $email = $quotation !== null && filled($quotation->customer_email)
            ? $quotation->customer_email
            : $request?->customer_email;
        $mobile = $quotation !== null
            ? $quotation->customer_mobile
            : $request?->customer_mobile;

        return [
            $this->plan($request, $quotation, $event, $sourceType, $sourceId, 'customer', null, OperationalNotificationChannel::Email, $email, $content, $emailActionUrl),
            $this->plan($request, $quotation, $event, $sourceType, $sourceId, 'customer', null, OperationalNotificationChannel::Sms, $mobile, $content, url('/track-request')),
        ];
    }

    /**
     * @param  callable(User): bool  $recipient
     * @param  array{subject: string, heading: string, body: string, action_label: string, sms: string}  $content
     * @return array<int, array<string, mixed>>
     */
    private function internalPlans(?ReservationRequest $request, ?Quotation $quotation, string $event, string $sourceType, int $sourceId, array $content, string $actionUrl, callable $recipient): array
    {
        return User::query()
            ->where('active', true)
            ->with(['roles.permissions', 'permissionOverrides'])
            ->get()
            ->filter($recipient)
            ->map(fn (User $user) => $this->plan(
                $request,
                $quotation,
                $event,
                $sourceType,
                $sourceId,
                'team_member',
                $user,
                OperationalNotificationChannel::Email,
                $user->email,
                $content,
                $actionUrl,
            ))
            ->values()
            ->all();
    }

    /**
     * @param  array{subject: string, heading: string, body: string, action_label: string, sms: string}  $content
     * @return array<string, mixed>
     */
    private function plan(?ReservationRequest $request, ?Quotation $quotation, string $event, string $sourceType, int $sourceId, string $recipientKind, ?User $user, OperationalNotificationChannel $channel, ?string $address, array $content, string $actionUrl): array
    {
        [$status, $failure] = $this->initialStatus($channel, $address);
        $recipientId = $user?->id;
        if ($channel === OperationalNotificationChannel::Sms) {
            $content['sms'] = rtrim($content['sms']).' '.url('/track-request');
        }

        return [
            'reservation_request_id' => $request?->id,
            'quotation_id' => $quotation?->id,
            'event_type' => $event,
            'source_type' => $sourceType,
            'source_id' => $sourceId,
            'deduplication_key' => implode(':', [$event, $sourceType, $sourceId, $recipientKind, $recipientId ?? 'customer', $channel->value]),
            'recipient_kind' => $recipientKind,
            'recipient_user_id' => $recipientId,
            'channel' => $channel,
            'recipient_address' => $address !== null ? trim($address) : null,
            'status' => $status,
            'content_snapshot' => ['schema' => 1, ...$content],
            'action_url' => $status === OperationalNotificationStatus::Queued ? $actionUrl : null,
            'queued_at' => $status === OperationalNotificationStatus::Queued ? now() : null,
            'failure_code' => $failure,
        ];
    }

    /** @return array{OperationalNotificationStatus, ?string} */
    private function initialStatus(OperationalNotificationChannel $channel, ?string $address): array
    {
        if ($channel === OperationalNotificationChannel::Email && ! config('operational-notifications.email.enabled')) {
            return [OperationalNotificationStatus::Suppressed, 'email_disabled'];
        }
        if ($channel === OperationalNotificationChannel::Sms && ! config('operational-notifications.sms.enabled')) {
            return [OperationalNotificationStatus::Suppressed, 'sms_disabled'];
        }
        if ($channel === OperationalNotificationChannel::Sms
            && (! app()->environment(['local', 'testing'])
                || ! in_array(config('operational-notifications.sms.driver'), ['log', 'simulation'], true))) {
            return [OperationalNotificationStatus::Suppressed, 'sms_provider_unconfigured'];
        }
        if (blank($address)) {
            return [OperationalNotificationStatus::Suppressed, 'missing_contact'];
        }
        if ($channel === OperationalNotificationChannel::Email && filter_var($address, FILTER_VALIDATE_EMAIL) === false) {
            return [OperationalNotificationStatus::Suppressed, 'invalid_contact'];
        }
        if ($channel === OperationalNotificationChannel::Sms && (mb_strlen(trim($address)) < 7 || mb_strlen(trim($address)) > 40)) {
            return [OperationalNotificationStatus::Suppressed, 'invalid_contact'];
        }

        return [OperationalNotificationStatus::Queued, null];
    }

    private function reference(Payment $payment): string
    {
        ['request' => $request, 'quotation' => $quotation] = $this->paymentContext($payment);

        if ($quotation !== null) {
            return $quotation->reference;
        }
        if ($request !== null) {
            return $request->reference;
        }

        return 'a customer request';
    }

    /** @return array{request: ReservationRequest|null, quotation: Quotation|null} */
    private function paymentContext(Payment $payment): array
    {
        $quotation = $payment->quotation_id !== null ? $payment->quotation : null;
        $request = $quotation !== null
            ? $quotation->reservationRequest
            : ($payment->reservation_request_id !== null ? $payment->reservationRequest : null);

        return ['request' => $request, 'quotation' => $quotation];
    }
}
