<?php

namespace App\Services\Notifications;

use App\Models\CancellationRequest;
use App\Models\Payment;
use App\Models\QuotationVersion;
use App\Models\Reservation;
use App\Models\ReservationChangeRequest;
use App\Models\ReservationRequest;

class NotificationContent
{
    /** @return array{subject: string, heading: string, body: string, action_label: string, sms: string} */
    public function inquiryAcknowledgment(ReservationRequest $request): array
    {
        return $this->message(
            "We received your catering inquiry ({$request->reference})",
            'Your catering inquiry was received',
            "We received your inquiry {$request->reference}. Our team will review it. An inquiry does not reserve an event date or confirm availability.",
            'Track your request',
            "ZEK Catering: We received inquiry {$request->reference}. It is under review and does not reserve your date. Track: ",
        );
    }

    /** @return array{subject: string, heading: string, body: string, action_label: string, sms: string} */
    public function quotationIssued(QuotationVersion $version): array
    {
        $quotation = $version->quotation;
        $isRevision = $version->version_number > 1;

        return $this->message(
            $isRevision
                ? "Your revised ZEK Catering quotation {$quotation->reference} is ready"
                : "Your ZEK Catering quotation {$quotation->reference} is ready",
            $isRevision ? 'Your revised quotation is ready' : 'Your quotation is ready',
            "Quotation {$quotation->reference}, version {$version->version_number}, is ready for your review. A quotation is not a confirmed reservation.",
            'Track your request',
            "ZEK Catering: Quotation {$quotation->reference} v{$version->version_number} is ready. Review it in Track Your Request: ",
        );
    }

    /** @return array{subject: string, heading: string, body: string, action_label: string, sms: string} */
    public function paymentEvidenceReceived(Payment $payment): array
    {
        $reference = $this->paymentReference($payment);

        return $this->message(
            "Payment evidence received for {$reference}",
            'We received your payment evidence',
            "We received your payment evidence for {$reference}. It is awaiting Administrator verification and does not yet confirm a payment or reservation.",
            'Track your request',
            "ZEK Catering: We received payment evidence for {$reference}. It is awaiting verification. Track: ",
        );
    }

    /** @return array{subject: string, heading: string, body: string, action_label: string, sms: string} */
    public function paymentVerified(Payment $payment): array
    {
        $reference = $this->paymentReference($payment);

        return $this->message(
            "Payment review update for {$reference}",
            'Your payment was verified',
            "An Administrator verified a payment for {$reference}. Payment verification does not itself confirm a reservation; any confirmation is recorded separately after capacity review.",
            'Track your request',
            "ZEK Catering: A payment for {$reference} was verified. Reservation confirmation, if applicable, is recorded separately. Track: ",
        );
    }

    /** @return array{subject: string, heading: string, body: string, action_label: string, sms: string} */
    public function paymentRejected(Payment $payment): array
    {
        $reference = $this->paymentReference($payment);

        return $this->message(
            "Payment review update for {$reference}",
            'Your payment evidence needs attention',
            "We could not verify the payment evidence for {$reference}. Review the current payment instructions and contact ZEK Catering if you need help before submitting replacement evidence.",
            'Track your request',
            "ZEK Catering: Payment evidence for {$reference} needs attention. Review Track Your Request: ",
        );
    }

    /** @return array{subject: string, heading: string, body: string, action_label: string, sms: string} */
    public function reservationConfirmed(Reservation $reservation): array
    {
        return $this->message(
            "Reservation {$reservation->reference} confirmed",
            'Your reservation is confirmed',
            "Your ZEK Catering reservation {$reservation->reference} has been confirmed by an Administrator after payment and capacity review.",
            'Track your request',
            "ZEK Catering: Reservation {$reservation->reference} is confirmed. Track your request: ",
        );
    }

    /** @return array{subject: string, heading: string, body: string, action_label: string, sms: string} */
    public function reservationChangeReviewed(ReservationChangeRequest $change, bool $approved): array
    {
        $reference = $change->quotation->reference;
        $body = $approved
            ? "Your requested change for {$reference} was approved for the next required step. Your existing confirmed reservation remains unchanged until any required customer agreement, payment review, and Administrator re-confirmation are complete."
            : "Your requested change for {$reference} was declined. Your existing confirmed reservation remains unchanged.";

        return $this->message(
            $approved ? "Reservation change approved for {$reference}" : "Reservation change update for {$reference}",
            $approved ? 'Your reservation change was approved' : 'Your reservation change was declined',
            $body,
            'Track your request',
            $approved
                ? "ZEK Catering: A requested change for {$reference} was approved for the next review step. Track: "
                : "ZEK Catering: A requested change for {$reference} was declined. Your reservation is unchanged. Track: ",
        );
    }

    /** @return array{subject: string, heading: string, body: string, action_label: string, sms: string} */
    public function cancellationFinalized(CancellationRequest $cancellation): array
    {
        $reference = $cancellation->quotation->reference;

        return $this->message(
            "Cancellation finalized for {$reference}",
            'Your cancellation was finalized',
            "The cancellation for {$reference} was finalized by an Administrator. Any refund review or payment history is handled separately and remains visible in Track Your Request.",
            'Track your request',
            "ZEK Catering: Cancellation for {$reference} was finalized. Any refund review is separate. Track: ",
        );
    }

    /** @return array{subject: string, heading: string, body: string, action_label: string, sms: string} */
    public function internal(string $subject, string $body): array
    {
        return $this->message($subject, 'Operational review needed', $body, 'Open the case', 'ZEK Catering: '.$subject.'. ');
    }

    /** @return array{subject: string, heading: string, body: string, action_label: string, sms: string} */
    private function message(string $subject, string $heading, string $body, string $actionLabel, string $sms): array
    {
        return [
            'subject' => $subject,
            'heading' => $heading,
            'body' => $body,
            'action_label' => $actionLabel,
            'sms' => $sms,
        ];
    }

    private function paymentReference(Payment $payment): string
    {
        if ($payment->quotation_id !== null) {
            return $payment->quotation->reference;
        }
        if ($payment->reservation_request_id !== null) {
            return $payment->reservationRequest->reference;
        }

        return 'your request';
    }
}
