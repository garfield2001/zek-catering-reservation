<?php

namespace App\Jobs;

use App\Enums\OperationalNotificationChannel;
use App\Enums\OperationalNotificationStatus;
use App\Mail\OperationalNotificationMail;
use App\Models\NotificationDelivery;
use App\Models\NotificationDeliveryAttempt;
use App\Services\Notifications\Sms\SmsProvider;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Throwable;

class DispatchOperationalNotification implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [30, 120];

    public function __construct(public readonly int $deliveryId)
    {
        // This is a second safety net in addition to planner calls occurring
        // after their business transaction has returned. It prevents an async
        // driver from seeing a delivery before its durable row has committed.
        $this->afterCommit();
    }

    public function handle(SmsProvider $sms): void
    {
        $delivery = DB::transaction(function (): ?NotificationDelivery {
            $delivery = NotificationDelivery::query()->lockForUpdate()->find($this->deliveryId);
            if ($delivery === null || in_array($delivery->status, [OperationalNotificationStatus::Accepted, OperationalNotificationStatus::Suppressed], true)) {
                return null;
            }
            $delivery->forceFill([
                'status' => OperationalNotificationStatus::Attempting,
                'last_attempted_at' => now(),
                'failure_code' => null,
            ])->save();

            return $delivery->fresh();
        });
        if ($delivery === null || blank($delivery->recipient_address)) {
            return;
        }

        try {
            $provider = $this->send($delivery, $sms);
            $this->recordAccepted($delivery, $provider['name'], $provider['message_id']);
        } catch (Throwable $exception) {
            $this->recordFailure($delivery, $exception);
        }
    }

    /** @return array{name: string, message_id: ?string} */
    private function send(NotificationDelivery $delivery, SmsProvider $sms): array
    {
        if ($delivery->channel === OperationalNotificationChannel::Email) {
            Mail::to($delivery->recipient_address)->send(new OperationalNotificationMail($delivery));

            return ['name' => (string) config('mail.default'), 'message_id' => null];
        }
        $result = $sms->send(
            $delivery->recipient_address,
            (string) ($delivery->content_snapshot['sms'] ?? ''),
        );

        return ['name' => $sms->name(), 'message_id' => $result->providerMessageId];
    }

    private function recordAccepted(NotificationDelivery $attempt, string $provider, ?string $messageId): void
    {
        DB::transaction(function () use ($attempt, $provider, $messageId): void {
            $delivery = NotificationDelivery::query()->lockForUpdate()->findOrFail($attempt->id);
            if ($delivery->status === OperationalNotificationStatus::Accepted) {
                return;
            }
            NotificationDeliveryAttempt::create([
                'notification_delivery_id' => $delivery->id,
                'attempt_number' => $this->nextAttemptNumber($delivery->id),
                'provider' => $provider,
                'outcome' => 'accepted',
                'provider_message_id' => $messageId,
                'attempted_at' => now(),
            ]);
            $delivery->forceFill([
                'status' => OperationalNotificationStatus::Accepted,
                'accepted_at' => now(),
                'failed_at' => null,
                'failure_code' => null,
            ])->save();
        });
    }

    private function recordFailure(NotificationDelivery $attempt, Throwable $exception): void
    {
        $finalAttempt = $this->attempts() >= $this->tries;
        DB::transaction(function () use ($attempt, $finalAttempt): void {
            $delivery = NotificationDelivery::query()->lockForUpdate()->findOrFail($attempt->id);
            if ($delivery->status === OperationalNotificationStatus::Accepted) {
                return;
            }
            NotificationDeliveryAttempt::create([
                'notification_delivery_id' => $delivery->id,
                'attempt_number' => $this->nextAttemptNumber($delivery->id),
                'provider' => $delivery->channel === OperationalNotificationChannel::Email
                    ? (string) config('mail.default')
                    : 'sms',
                'outcome' => 'failed',
                'failure_code' => 'transport_failure',
                'attempted_at' => now(),
            ]);
            $delivery->forceFill([
                'status' => $finalAttempt
                    ? OperationalNotificationStatus::Failed
                    : OperationalNotificationStatus::Queued,
                'failed_at' => $finalAttempt ? now() : null,
                'failure_code' => 'transport_failure',
            ])->save();
        });

        if (! $finalAttempt) {
            throw $exception;
        }
    }

    private function nextAttemptNumber(int $deliveryId): int
    {
        return ((int) NotificationDeliveryAttempt::query()
            ->where('notification_delivery_id', $deliveryId)
            ->max('attempt_number')) + 1;
    }
}
