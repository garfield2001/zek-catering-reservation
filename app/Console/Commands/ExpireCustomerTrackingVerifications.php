<?php

namespace App\Console\Commands;

use App\Enums\CustomerTrackingVerificationState;
use App\Models\CustomerTrackingVerification;
use App\Services\Audit\AuditLogger;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ExpireCustomerTrackingVerifications extends Command
{
    protected $signature = 'customer-tracking:expire-verifications';

    protected $description = 'Expire unused customer SMS tracking verification codes.';

    public function handle(AuditLogger $audit): int
    {
        $expired = 0;
        CustomerTrackingVerification::query()
            ->whereIn('state', [CustomerTrackingVerificationState::PendingDelivery, CustomerTrackingVerificationState::Active])
            ->where('expires_at', '<=', now())
            ->orderBy('id')
            ->each(function (CustomerTrackingVerification $verification) use (&$expired, $audit): void {
                $didExpire = DB::transaction(function () use ($verification, $audit): bool {
                    $locked = CustomerTrackingVerification::query()->lockForUpdate()->find($verification->id);
                    if ($locked === null
                        || ! in_array($locked->state, [CustomerTrackingVerificationState::PendingDelivery, CustomerTrackingVerificationState::Active], true)
                        || $locked->expires_at->isFuture()) {
                        return false;
                    }
                    $locked->forceFill([
                        'state' => CustomerTrackingVerificationState::Expired,
                        'expired_at' => now(),
                        'code_ciphertext' => null,
                    ])->save();
                    $audit->record('reservation_request.customer_tracking_otp_expired', null, $locked->reservationRequest, null, [
                        'verification_id' => $locked->id,
                    ]);

                    return true;
                });
                $expired += $didExpire ? 1 : 0;
            });
        $this->components->info("Expired {$expired} customer tracking verification code(s).");

        return self::SUCCESS;
    }
}
