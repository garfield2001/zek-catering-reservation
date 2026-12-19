<?php

namespace App\Queries\Operations;

use App\Enums\CancellationRequestStatus;
use App\Enums\PaymentStatus;
use App\Enums\QuotationStatus;
use App\Enums\ReservationChangeRequestStatus;
use App\Enums\ReservationRequestStatus;
use App\Enums\ReservationStatus;
use App\Models\CancellationRequest;
use App\Models\Payment;
use App\Models\PencilBooking;
use App\Models\Quotation;
use App\Models\Reservation;
use App\Models\ReservationChangeRequest;
use App\Models\ReservationRequest;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

/**
 * A read-only, presentation-oriented view over the existing customer and
 * event records. It deliberately does not introduce a replacement lifecycle:
 * operational labels remain derived from each record's authoritative status.
 */
class CustomerRequestsWorkspace
{
    /** @var array<string, array{label: string, description: string}> */
    private const QUEUE_COPY = [
        'new_inquiries' => [
            'label' => 'New inquiries',
            'description' => 'Customer requests that have not yet been reviewed.',
        ],
        'needs_attention' => [
            'label' => 'Needs attention',
            'description' => 'Open requests that need review or more information.',
        ],
        'tentative_leads' => [
            'label' => 'Tentative leads',
            'description' => 'Pencil bookings are prospects only and never hold capacity.',
        ],
        'quotation_progress' => [
            'label' => 'Quotations in progress',
            'description' => 'Draft or issued quotations that still need a customer or internal next step.',
        ],
        'payment_review' => [
            'label' => 'Payments to review',
            'description' => 'Submitted or recorded payments awaiting Administrator verification.',
        ],
        'confirmation_review' => [
            'label' => 'Awaiting confirmation',
            'description' => 'Accepted quotations remain uncommitted until an Administrator confirms capacity.',
        ],
        'confirmed_events' => [
            'label' => 'Confirmed events',
            'description' => 'Only confirmed events consume operational capacity.',
        ],
        'changes_and_cancellations' => [
            'label' => 'Changes & cancellations',
            'description' => 'Customer and internal changes that need review or a financial outcome.',
        ],
        'history' => [
            'label' => 'Completed & historical',
            'description' => 'Completed events and closed inquiries remain available without obscuring current work.',
        ],
    ];

    /**
     * @return array{queues: list<array{key: string, label: string, description: string, count: int}>, activeQueue: string, records: array{data: list<array<string, mixed>>, total: int, pagination: array{current_page: int, last_page: int, previous_page_url: string|null, next_page_url: string|null}|null}}
     */
    public function for(User $user, ?string $requestedQueue): array
    {
        $queues = $this->availableQueues($user);
        $keys = array_column($queues, 'key');
        $activeQueue = in_array($requestedQueue, $keys, true)
            ? $requestedQueue
            : ($keys[0] ?? 'new_inquiries');

        return [
            'queues' => $queues,
            'activeQueue' => $activeQueue,
            'records' => $this->recordsFor($activeQueue, $user),
        ];
    }

    /** @return list<array{key: string, label: string, description: string, count: int}> */
    public function availableQueues(User $user): array
    {
        $canViewRequests = $user->can('viewAny', ReservationRequest::class);
        $canViewPencilBookings = $user->can('viewAny', PencilBooking::class);
        $canViewQuotations = $user->can('viewAny', Quotation::class);
        $canViewPayments = $user->can('viewAny', Payment::class);
        $canViewReservations = $user->can('viewAny', Reservation::class);
        $canViewCancellations = $user->can('viewAny', CancellationRequest::class);

        return collect([
            $canViewRequests ? $this->queue('new_inquiries', $this->newInquiriesCount()) : null,
            $canViewRequests ? $this->queue('needs_attention', $this->needsAttentionCount()) : null,
            $canViewPencilBookings ? $this->queue('tentative_leads', PencilBooking::query()->where('status', 'active')->count()) : null,
            $canViewQuotations ? $this->queue('quotation_progress', Quotation::query()->whereIn('status', [QuotationStatus::Draft->value, QuotationStatus::Issued->value])->count()) : null,
            $canViewPayments ? $this->queue('payment_review', Payment::query()->where('status', PaymentStatus::PendingVerification->value)->count()) : null,
            $canViewReservations ? $this->queue('confirmation_review', $this->confirmationReviewCount()) : null,
            $canViewReservations ? $this->queue('confirmed_events', Reservation::query()->where('status', ReservationStatus::Confirmed->value)->count()) : null,
            ($canViewReservations || $canViewCancellations) ? $this->queue('changes_and_cancellations', $this->openChangeAndCancellationCount($canViewReservations, $canViewCancellations)) : null,
            ($canViewRequests || $canViewReservations) ? $this->queue('history', $this->historyCount($canViewRequests, $canViewReservations)) : null,
        ])->filter()->values()->all();
    }

    /** @return array{key: string, label: string, description: string, count: int} */
    private function queue(string $key, int $count): array
    {
        return ['key' => $key, ...self::QUEUE_COPY[$key], 'count' => $count];
    }

    /** @return array{data: list<array<string, mixed>>, total: int, pagination: array{current_page: int, last_page: int, previous_page_url: string|null, next_page_url: string|null}|null} */
    private function recordsFor(string $queue, User $user): array
    {
        return match ($queue) {
            'new_inquiries' => $this->newInquiryRecords(),
            'needs_attention' => $this->needsAttentionRecords(),
            'tentative_leads' => $this->tentativeLeadRecords(),
            'quotation_progress' => $this->quotationProgressRecords(),
            'payment_review' => $this->paymentReviewRecords(),
            'confirmation_review' => $this->confirmationReviewRecords(),
            'confirmed_events' => $this->confirmedEventRecords(),
            'changes_and_cancellations' => $this->changeAndCancellationRecords(
                $user->can('viewAny', Reservation::class),
                $user->can('viewAny', CancellationRequest::class),
            ),
            'history' => $this->historyRecords(
                $user->can('viewAny', ReservationRequest::class),
                $user->can('viewAny', Reservation::class),
            ),
            default => ['data' => [], 'total' => 0, 'pagination' => null],
        };
    }

    /** @return array{data: list<array<string, mixed>>, total: int, pagination: array{current_page: int, last_page: int, previous_page_url: string|null, next_page_url: string|null}} */
    private function newInquiryRecords(): array
    {
        $page = ReservationRequest::query()->with('quotation.currentVersion')
            ->where('status', ReservationRequestStatus::Submitted->value)->latest('id')->paginate(25)->withQueryString();

        return [
            'data' => $page->getCollection()->map(fn (ReservationRequest $request) => $this->requestRecord($request, 'New inquiry — review required.'))->values()->all(),
            'total' => $page->total(),
            'pagination' => $this->pagination($page),
        ];
    }

    /** @return array{data: list<array<string, mixed>>, total: int, pagination: array{current_page: int, last_page: int, previous_page_url: string|null, next_page_url: string|null}} */
    private function needsAttentionRecords(): array
    {
        $page = ReservationRequest::query()->with('quotation.currentVersion')
            ->whereIn('status', [ReservationRequestStatus::UnderReview->value, ReservationRequestStatus::NeedsInformation->value])
            ->latest('id')->paginate(25)->withQueryString();

        return [
            'data' => $page->getCollection()->map(fn (ReservationRequest $request) => $this->requestRecord(
                $request,
                $request->status === ReservationRequestStatus::NeedsInformation
                    ? 'Waiting for information before a quotation can be prepared.'
                    : 'Review the inquiry and prepare the next customer action.',
            ))->values()->all(),
            'total' => $page->total(),
            'pagination' => $this->pagination($page),
        ];
    }

    /** @return array{data: list<array<string, mixed>>, total: int, pagination: array{current_page: int, last_page: int, previous_page_url: string|null, next_page_url: string|null}} */
    private function tentativeLeadRecords(): array
    {
        $page = PencilBooking::query()->where('status', 'active')->orderByRaw('follow_up_on nulls last')->latest('id')->paginate(25)->withQueryString();

        return [
            'data' => $page->getCollection()->map(fn (PencilBooking $booking) => [
                'id' => $booking->id,
                'kind' => 'Pencil booking',
                'reference' => "Lead #{$booking->id}",
                'customer_name' => $booking->customer_name,
                'event_date' => $booking->event_date->toDateString(),
                'event_start_time' => $booking->event_start_time,
                'guest_count' => $booking->guest_count,
                'status' => 'Tentative lead',
                'next_step' => $booking->follow_up_on ? "Follow up on {$booking->follow_up_on->toDateString()}. This does not hold capacity." : 'Set or complete the next follow-up. This does not hold capacity.',
                'href' => "/admin/pencil-bookings/{$booking->id}",
            ])->values()->all(),
            'total' => $page->total(),
            'pagination' => $this->pagination($page),
        ];
    }

    /** @return array{data: list<array<string, mixed>>, total: int, pagination: array{current_page: int, last_page: int, previous_page_url: string|null, next_page_url: string|null}} */
    private function quotationProgressRecords(): array
    {
        $page = Quotation::query()->with('currentVersion')
            ->whereIn('status', [QuotationStatus::Draft->value, QuotationStatus::Issued->value])
            ->latest('id')->paginate(25)->withQueryString();

        return [
            'data' => $page->getCollection()->map(fn (Quotation $quotation) => [
                'id' => $quotation->id,
                'kind' => 'Quotation',
                'reference' => $quotation->reference,
                'customer_name' => $quotation->customer_name,
                'event_date' => $quotation->event_date?->toDateString(),
                'event_start_time' => $quotation->event_start_time,
                'guest_count' => null,
                'status' => $quotation->status === QuotationStatus::Draft ? 'Preparing quotation' : 'Waiting for customer quotation action',
                'next_step' => $quotation->status === QuotationStatus::Draft ? 'Continue the current draft before issuing it.' : 'Track acceptance without treating this event as confirmed.',
                'href' => "/admin/quotations/{$quotation->id}",
            ])->values()->all(),
            'total' => $page->total(),
            'pagination' => $this->pagination($page),
        ];
    }

    /** @return array{data: list<array<string, mixed>>, total: int, pagination: array{current_page: int, last_page: int, previous_page_url: string|null, next_page_url: string|null}} */
    private function paymentReviewRecords(): array
    {
        $page = Payment::query()->with(['quotation.reservationRequest', 'reservationRequest'])
            ->where('status', PaymentStatus::PendingVerification->value)->latest('id')->paginate(25)->withQueryString();

        return [
            'data' => $page->getCollection()->map(function (Payment $payment): array {
                $reference = "Payment #{$payment->id}";
                $customerName = 'Customer details unavailable';
                $eventDate = null;
                $eventStartTime = null;
                $guestCount = null;

                if ($payment->quotation_id !== null) {
                    $quotation = $payment->quotation;
                    $reference = $quotation->reference;
                    $customerName = $quotation->customer_name;
                    $eventDate = $quotation->event_date?->toDateString();
                    $eventStartTime = $quotation->event_start_time;
                } elseif ($payment->reservation_request_id !== null) {
                    $request = $payment->reservationRequest;
                    $reference = $request->reference;
                    $customerName = $request->customer_name;
                    $eventDate = $request->event_date->toDateString();
                    $eventStartTime = $request->event_start_time;
                    $guestCount = $request->guest_count;
                }

                return [
                    'id' => $payment->id,
                    'kind' => 'Payment',
                    'reference' => $reference,
                    'customer_name' => $customerName,
                    'event_date' => $eventDate,
                    'event_start_time' => $eventStartTime,
                    'guest_count' => $guestCount,
                    'status' => 'Payment awaiting verification',
                    'next_step' => 'Review the recorded amount and evidence. Verification does not confirm a reservation.',
                    'href' => '/admin/payments',
                ];
            })->values()->all(),
            'total' => $page->total(),
            'pagination' => $this->pagination($page),
        ];
    }

    /** @return array{data: list<array<string, mixed>>, total: int, pagination: array{current_page: int, last_page: int, previous_page_url: string|null, next_page_url: string|null}} */
    private function confirmationReviewRecords(): array
    {
        $page = Quotation::query()->where('status', QuotationStatus::Accepted->value)->doesntHave('reservation')->latest('id')->paginate(25)->withQueryString();

        return [
            'data' => $page->getCollection()->map(fn (Quotation $quotation) => [
                'id' => $quotation->id,
                'kind' => 'Accepted quotation',
                'reference' => $quotation->reference,
                'customer_name' => $quotation->customer_name,
                'event_date' => $quotation->event_date?->toDateString(),
                'event_start_time' => $quotation->event_start_time,
                'guest_count' => null,
                'status' => 'Awaiting Administrator confirmation',
                'next_step' => 'Review payment readiness and capacity before committing this event.',
                'href' => "/admin/reservations/quotations/{$quotation->id}",
            ])->values()->all(),
            'total' => $page->total(),
            'pagination' => $this->pagination($page),
        ];
    }

    /** @return array{data: list<array<string, mixed>>, total: int, pagination: array{current_page: int, last_page: int, previous_page_url: string|null, next_page_url: string|null}} */
    private function confirmedEventRecords(): array
    {
        $page = Reservation::query()->with('quotation:id,reference,customer_name')
            ->where('status', ReservationStatus::Confirmed->value)->orderBy('event_date')->orderBy('event_start_time')
            ->paginate(25)->withQueryString();

        return [
            'data' => $page->getCollection()->map(fn (Reservation $reservation) => $this->reservationRecord($reservation, 'Reservation confirmed — capacity is committed for this event date.'))->values()->all(),
            'total' => $page->total(),
            'pagination' => $this->pagination($page),
        ];
    }

    /** @return array<string, mixed> */
    private function requestRecord(ReservationRequest $request, string $nextStep): array
    {
        return [
            'id' => $request->id,
            'kind' => 'Customer request',
            'reference' => $request->reference,
            'customer_name' => $request->customer_name,
            'event_date' => $request->event_date->toDateString(),
            'event_start_time' => $request->event_start_time,
            'guest_count' => $request->guest_count,
            'status' => $request->status->label(),
            'next_step' => $nextStep,
            'href' => "/admin/reservation-requests/{$request->id}",
        ];
    }

    /** @return array<string, mixed> */
    private function reservationRecord(Reservation $reservation, string $nextStep): array
    {
        return [
            'id' => $reservation->id,
            'kind' => 'Reservation',
            'reference' => $reservation->reference,
            'customer_name' => $reservation->quotation->customer_name,
            'event_date' => $reservation->event_date->toDateString(),
            'event_start_time' => $reservation->event_start_time,
            'guest_count' => $reservation->guest_count,
            'status' => $reservation->status->label(),
            'next_step' => $nextStep,
            'href' => "/admin/reservations/quotations/{$reservation->quotation_id}",
        ];
    }

    /** @return array{data: list<array<string, mixed>>, total: int, pagination: null} */
    private function changeAndCancellationRecords(bool $includeChanges, bool $includeCancellations): array
    {
        $changes = $includeChanges
            ? ReservationChangeRequest::query()->with(['quotation:id,reference,customer_name,event_date,event_start_time', 'reservation:id,guest_count'])
                ->whereIn('status', [
                    ReservationChangeRequestStatus::PendingReview->value,
                    ReservationChangeRequestStatus::AwaitingCustomerAgreement->value,
                    ReservationChangeRequestStatus::AwaitingReconfirmation->value,
                ])->latest('requested_at')->limit(25)->get()->map(fn (ReservationChangeRequest $change) => [
                    'id' => "change-{$change->id}",
                    'kind' => 'Reservation change',
                    'reference' => $change->quotation->reference,
                    'customer_name' => $change->quotation->customer_name,
                    'event_date' => $change->quotation->event_date?->toDateString(),
                    'event_start_time' => $change->quotation->event_start_time,
                    'guest_count' => $change->reservation->guest_count,
                    'status' => str($change->status->value)->replace('_', ' ')->title()->toString(),
                    'next_step' => 'Review the requested event or menu change without changing the confirmed record prematurely.',
                    'href' => "/admin/reservations/quotations/{$change->quotation_id}",
                    'sort_at' => $change->requested_at,
                ])
            : collect();
        $cancellations = $includeCancellations
            ? CancellationRequest::query()->with('quotation:id,reference,customer_name,event_date,event_start_time')
                ->whereIn('status', [
                    CancellationRequestStatus::PendingReview->value,
                    CancellationRequestStatus::RefundUnderReview->value,
                    CancellationRequestStatus::RefundApproved->value,
                ])->latest('requested_at')->limit(25)->get()->map(fn (CancellationRequest $cancellation) => [
                    'id' => "cancellation-{$cancellation->id}",
                    'kind' => 'Cancellation or refund',
                    'reference' => $cancellation->quotation->reference,
                    'customer_name' => $cancellation->quotation->customer_name,
                    'event_date' => $cancellation->quotation->event_date?->toDateString(),
                    'event_start_time' => $cancellation->quotation->event_start_time,
                    'guest_count' => null,
                    'status' => $cancellation->status->customerLabel(),
                    'next_step' => 'Review the cancellation or refund outcome. Existing payment history remains preserved.',
                    'href' => '/admin/cancellations',
                    'sort_at' => $cancellation->requested_at,
                ])
            : collect();

        return $this->limitedMergedRecords(
            $changes->merge($cancellations),
            $this->openChangeAndCancellationCount($includeChanges, $includeCancellations),
        );
    }

    /** @return array{data: list<array<string, mixed>>, total: int, pagination: null} */
    private function historyRecords(bool $includeRequests, bool $includeReservations): array
    {
        $completed = $includeReservations
            ? Reservation::query()->with('quotation:id,reference,customer_name')->where('status', ReservationStatus::Completed->value)
                ->latest('completed_at')->limit(25)->get()->map(fn (Reservation $reservation) => [
                    ...$this->reservationRecord($reservation, 'Event completed. Confirmation and financial history remain available.'),
                    'id' => "reservation-{$reservation->id}",
                    'sort_at' => $reservation->completed_at,
                ])
            : collect();
        $closed = $includeRequests
            ? ReservationRequest::query()->where('status', ReservationRequestStatus::Closed->value)->latest('updated_at')->limit(25)->get()
                ->map(fn (ReservationRequest $request) => [
                    ...$this->requestRecord($request, 'Inquiry closed. Open its history for the original request facts.'),
                    'id' => "request-{$request->id}",
                    'sort_at' => $request->updated_at,
                ])
            : collect();

        return $this->limitedMergedRecords(
            $completed->merge($closed),
            $this->historyCount($includeRequests, $includeReservations),
        );
    }

    /**
     * @template TRecord of array<string, mixed>
     *
     * @param  Collection<int, TRecord>  $records
     * @return array{data: list<array<string, mixed>>, total: int, pagination: null}
     */
    private function limitedMergedRecords(Collection $records, int $total): array
    {
        $ordered = $records->sortByDesc('sort_at')->values();

        return [
            'data' => $ordered->take(25)->map(function (array $record): array {
                unset($record['sort_at']);

                return $record;
            })->all(),
            'total' => $total,
            'pagination' => null,
        ];
    }

    /** @return array{current_page: int, last_page: int, previous_page_url: string|null, next_page_url: string|null} */
    private function pagination(LengthAwarePaginator $page): array
    {
        return [
            'current_page' => $page->currentPage(),
            'last_page' => $page->lastPage(),
            'previous_page_url' => $page->previousPageUrl(),
            'next_page_url' => $page->nextPageUrl(),
        ];
    }

    private function newInquiriesCount(): int
    {
        return ReservationRequest::query()->where('status', ReservationRequestStatus::Submitted->value)->count();
    }

    private function needsAttentionCount(): int
    {
        return ReservationRequest::query()->whereIn('status', [ReservationRequestStatus::UnderReview->value, ReservationRequestStatus::NeedsInformation->value])->count();
    }

    private function confirmationReviewCount(): int
    {
        return Quotation::query()->where('status', QuotationStatus::Accepted->value)->doesntHave('reservation')->count();
    }

    private function openChangeAndCancellationCount(bool $includeChanges, bool $includeCancellations): int
    {
        $changes = $includeChanges ? ReservationChangeRequest::query()->whereIn('status', [
            ReservationChangeRequestStatus::PendingReview->value,
            ReservationChangeRequestStatus::AwaitingCustomerAgreement->value,
            ReservationChangeRequestStatus::AwaitingReconfirmation->value,
        ])->count() : 0;
        $cancellations = $includeCancellations ? CancellationRequest::query()->whereIn('status', [
            CancellationRequestStatus::PendingReview->value,
            CancellationRequestStatus::RefundUnderReview->value,
            CancellationRequestStatus::RefundApproved->value,
        ])->count() : 0;

        return $changes + $cancellations;
    }

    private function historyCount(bool $includeRequests, bool $includeReservations): int
    {
        return ($includeRequests ? ReservationRequest::query()->where('status', ReservationRequestStatus::Closed->value)->count() : 0)
            + ($includeReservations ? Reservation::query()->where('status', ReservationStatus::Completed->value)->count() : 0);
    }
}
