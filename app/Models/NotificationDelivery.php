<?php

namespace App\Models;

use App\Enums\OperationalNotificationChannel;
use App\Enums\OperationalNotificationStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A durable record of one transactional communication channel for one
 * persisted business event. "Accepted" means the configured transport
 * accepted the message; it is not proof that the recipient read it.
 *
 * @property OperationalNotificationChannel $channel
 * @property OperationalNotificationStatus $status
 * @property array<string, mixed> $content_snapshot
 * @property CarbonImmutable|null $queued_at
 * @property CarbonImmutable|null $last_attempted_at
 * @property CarbonImmutable|null $accepted_at
 * @property CarbonImmutable|null $failed_at
 */
class NotificationDelivery extends Model
{
    protected $guarded = ['id'];

    protected $hidden = ['recipient_address', 'action_url'];

    protected function casts(): array
    {
        return [
            'channel' => OperationalNotificationChannel::class,
            'status' => OperationalNotificationStatus::class,
            'content_snapshot' => 'array',
            'action_url' => 'encrypted',
            'queued_at' => 'immutable_datetime',
            'last_attempted_at' => 'immutable_datetime',
            'accepted_at' => 'immutable_datetime',
            'failed_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<ReservationRequest, $this> */
    public function reservationRequest(): BelongsTo
    {
        return $this->belongsTo(ReservationRequest::class);
    }

    /** @return BelongsTo<Quotation, $this> */
    public function quotation(): BelongsTo
    {
        return $this->belongsTo(Quotation::class);
    }

    /** @return BelongsTo<User, $this> */
    public function recipientUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recipient_user_id');
    }

    /** @return HasMany<NotificationDeliveryAttempt, $this> */
    public function attempts(): HasMany
    {
        return $this->hasMany(NotificationDeliveryAttempt::class)->orderBy('attempt_number');
    }
}
