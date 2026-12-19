<?php

namespace App\Models;

use App\Enums\CustomerTrackingVerificationDeliveryStatus;
use App\Enums\CustomerTrackingVerificationState;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A short-lived customer tracking verification challenge. The code hash is
 * authoritative for verification; the separately encrypted ciphertext exists
 * only until the queued delivery has been accepted by a transport.
 *
 * @property CustomerTrackingVerificationState $state
 * @property CustomerTrackingVerificationDeliveryStatus $delivery_status
 * @property CarbonImmutable $expires_at
 * @property CarbonImmutable $resend_available_at
 * @property CarbonImmutable|null $expired_at
 * @property CarbonImmutable|null $delivery_accepted_at
 * @property CarbonImmutable|null $delivery_failed_at
 * @property CarbonImmutable|null $consumed_at
 * @property CarbonImmutable|null $superseded_at
 * @property CarbonImmutable|null $locked_at
 */
class CustomerTrackingVerification extends Model
{
    protected $guarded = ['id'];

    protected $hidden = ['code_hash', 'code_ciphertext'];

    protected function casts(): array
    {
        return [
            'state' => CustomerTrackingVerificationState::class,
            'delivery_status' => CustomerTrackingVerificationDeliveryStatus::class,
            'expires_at' => 'immutable_datetime',
            'expired_at' => 'immutable_datetime',
            'resend_available_at' => 'immutable_datetime',
            'last_delivery_attempt_at' => 'immutable_datetime',
            'delivery_accepted_at' => 'immutable_datetime',
            'delivery_failed_at' => 'immutable_datetime',
            'consumed_at' => 'immutable_datetime',
            'superseded_at' => 'immutable_datetime',
            'locked_at' => 'immutable_datetime',
            'attempt_count' => 'integer',
        ];
    }

    /** @return BelongsTo<ReservationRequest, $this> */
    public function reservationRequest(): BelongsTo
    {
        return $this->belongsTo(ReservationRequest::class);
    }

    /** @return HasMany<CustomerTrackingVerificationDeliveryAttempt, $this> */
    public function deliveryAttempts(): HasMany
    {
        return $this->hasMany(CustomerTrackingVerificationDeliveryAttempt::class)
            ->orderBy('attempt_number');
    }
}
