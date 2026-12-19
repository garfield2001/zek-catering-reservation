<?php

namespace App\Queries\Dashboard;

use App\Enums\CancellationRequestStatus;
use App\Enums\PaymentStatus;
use App\Enums\QuotationStatus;
use App\Enums\ReservationRequestStatus;
use App\Enums\ReservationStatus;
use App\Models\CancellationRequest;
use App\Models\Payment;
use App\Models\Quotation;
use App\Models\Reservation;
use App\Models\ReservationRequest;
use App\Models\User;

class OperationsDashboard
{
    // @return array{cards: list<array{label: string, count: int, href: string, description: string, tone: 'neutral'|'attention'|'success'}>, upcomingReservations: list<array{id: int, reference: string, customerName: string, eventDate: string, eventStartTime: string|null, guestCount: int|null, status: string}>}
    public function for(User $user): array
    {
        $cards = [];

        if ($user->can('viewAny', ReservationRequest::class)) {
            $cards[] = [
                'label' => 'New inquiries',
                'count' => ReservationRequest::query()
                    ->where('status', ReservationRequestStatus::Submitted->value)->count(),
                'href' => '/admin/customer-requests?queue=new_inquiries',
                'description' => 'New customer requests that need an initial review.',
                'tone' => 'attention',
            ];
            $cards[] = [
                'label' => 'Needs attention',
                'count' => ReservationRequest::query()
                    ->whereIn('status', [
                        ReservationRequestStatus::UnderReview->value,
                        ReservationRequestStatus::NeedsInformation->value,
                    ])->count(),
                'href' => '/admin/customer-requests?queue=needs_attention',
                'description' => 'Open customer requests that need review or more information.',
                'tone' => 'attention',
            ];
        }

        if ($user->can('viewAny', Quotation::class)) {
            $cards[] = [
                'label' => 'Quotations in progress',
                'count' => Quotation::query()->where('status', QuotationStatus::Draft->value)->count(),
                'href' => '/admin/customer-requests?queue=quotation_progress',
                'description' => 'Drafts and issued quotations that still need a next step.',
                'tone' => 'neutral',
            ];
        }

        if ($user->can('viewAny', Payment::class)) {
            $cards[] = [
                'label' => 'Payments to verify',
                'count' => Payment::query()->where('status', PaymentStatus::PendingVerification->value)->count(),
                'href' => '/admin/customer-requests?queue=payment_review',
                'description' => 'Submitted proof and recorded receipts awaiting Administrator review.',
                'tone' => 'attention',
            ];
        }

        if ($user->can('viewAny', Reservation::class)) {
            $cards[] = [
                'label' => 'Awaiting confirmation',
                'count' => Quotation::query()
                    ->whereHas('versions.acceptance')
                    ->whereDoesntHave('reservation')
                    ->count(),
                'href' => '/admin/customer-requests?queue=confirmation_review',
                'description' => 'Acceptance does not reserve capacity; review payment readiness and availability.',
                'tone' => 'attention',
            ];
        }

        if ($user->can('viewAny', CancellationRequest::class)) {
            $cards[] = [
                'label' => 'Cancellation and refund cases',
                'count' => CancellationRequest::query()
                    ->whereIn('status', [
                        CancellationRequestStatus::PendingReview->value,
                        CancellationRequestStatus::RefundUnderReview->value,
                        CancellationRequestStatus::RefundApproved->value,
                    ])->count(),
                'href' => '/admin/customer-requests?queue=changes_and_cancellations',
                'description' => 'Open cases requiring review or an offline refund outcome.',
                'tone' => 'attention',
            ];
        }

        $upcomingReservations = $user->can('viewAny', Reservation::class)
            ? Reservation::query()
                ->with('quotation:id,reference,customer_name')
                ->whereIn('status', [
                    ReservationStatus::Confirmed->value,
                    ReservationStatus::Completed->value,
                ])
                ->whereDate('event_date', '>=', now('Asia/Manila')->toDateString())
                ->orderBy('event_date')
                ->orderBy('event_start_time')
                ->limit(6)
                ->get()
                ->map(fn (Reservation $reservation): array => [
                    'id' => $reservation->id,
                    'reference' => $reservation->reference,
                    'customerName' => $reservation->quotation->customer_name,
                    'eventDate' => $reservation->event_date->toDateString(),
                    'eventStartTime' => $reservation->event_start_time,
                    'guestCount' => $reservation->guest_count,
                    'status' => $reservation->status->value,
                ])->values()->all()
            : [];

        return ['cards' => $cards, 'upcomingReservations' => $upcomingReservations];
    }
}
