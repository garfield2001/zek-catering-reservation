<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** @property CarbonImmutable $attempted_at */
class CustomerTrackingVerificationDeliveryAttempt extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['attempted_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<CustomerTrackingVerification, $this> */
    public function verification(): BelongsTo
    {
        return $this->belongsTo(CustomerTrackingVerification::class, 'customer_tracking_verification_id');
    }
}
