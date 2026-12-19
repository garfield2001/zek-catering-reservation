<?php

namespace Tests\Feature;

use App\Actions\Package\PublishPackageVersion;
use App\Actions\Package\SavePackageMenuConfiguration;
use App\Actions\Package\SavePackageVersion;
use App\Actions\Package\SaveProduct;
use App\Actions\ReservationRequest\SendCustomerTrackingVerificationCode;
use App\Enums\CustomerTrackingVerificationState;
use App\Jobs\DispatchCustomerTrackingVerification;
use App\Models\CustomerTrackingVerification;
use App\Models\CustomerTrackingVerificationDeliveryAttempt;
use App\Models\Dish;
use App\Models\DishCategory;
use App\Models\Permission;
use App\Models\Product;
use App\Models\ProductFamily;
use App\Models\ReservationRequest;
use App\Models\Role;
use App\Models\User;
use App\Services\Notifications\Sms\SmsProvider;
use App\Services\Notifications\Sms\SmsSendResult;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Tests\Support\LegacyCollections;
use Tests\TestCase;

class CustomerTrackingOtpTest extends TestCase
{
    use RefreshDatabase;

    private User $administrator;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        LegacyCollections::seed();
        $this->administrator = User::factory()->create(['active' => true]);
        $this->administrator->roles()->attach(Role::where('code', 'admin')->sole());
        config()->set('operational-notifications.sms.enabled', true);
        config()->set('operational-notifications.sms.driver', 'simulation');
        config()->set('customer-tracking.otp.enabled', true);
        config()->set('customer-tracking.otp.resend_cooldown_seconds', 60);
        config()->set('customer-tracking.otp.max_attempts', 5);
    }

    public function test_customer_can_verify_the_registered_mobile_with_a_simulated_code_without_exposing_it_in_history_or_queue_payloads(): void
    {
        Queue::fake();
        $request = $this->request();

        $this->post('/track-request/sms-verification', [
            'reference' => $request->reference,
            'mobile_number' => '+639171234567',
        ])->assertRedirect('/track-request');

        $verification = CustomerTrackingVerification::sole();
        $code = Crypt::decryptString($verification->getRawOriginal('code_ciphertext'));
        $this->assertMatchesRegularExpression('/^\d{6}$/', $code);
        $this->assertNotSame($code, $verification->code_hash);
        $this->assertDatabaseMissing('audit_events', ['after_data' => json_encode(['code' => $code])]);
        Queue::assertPushed(DispatchCustomerTrackingVerification::class, fn ($job) => $job->verificationId === $verification->id && ! str_contains(serialize($job), $code));

        (new DispatchCustomerTrackingVerification($verification->id))->handle(app(SmsProvider::class));
        $verification->refresh();
        $this->assertSame(CustomerTrackingVerificationState::Active, $verification->state);
        $this->assertNull($verification->code_ciphertext);

        $this->post('/track-request/sms-verification/confirm', ['verification_code' => $code])
            ->assertRedirect("/track-request/{$request->reference}");
        $this->assertSame(CustomerTrackingVerificationState::Consumed, $verification->fresh()->state);
        $this->get("/track-request/{$request->reference}")->assertOk();
        $this->assertDatabaseHas('audit_events', [
            'action' => 'reservation_request.customer_tracking_otp_verified',
            'subject_id' => $request->id,
        ]);
    }

    public function test_unknown_reference_or_incorrect_mobile_gets_the_same_safe_response_and_never_creates_a_code(): void
    {
        $request = $this->request();
        foreach ([
            ['reference' => 'ZEK-NOT-FOUND', 'mobile_number' => '09171234567'],
            ['reference' => $request->reference, 'mobile_number' => '09170000000'],
        ] as $payload) {
            $this->post('/track-request/sms-verification', $payload)
                ->assertRedirect('/track-request')
                ->assertSessionHas('status', 'If those details match an existing request, a verification code will be sent shortly. You can also use your Customer Access Code.');
        }
        $this->assertDatabaseCount('customer_tracking_verifications', 0);
    }

    public function test_expired_reused_and_cross_request_codes_cannot_authorize_customer_access(): void
    {
        Queue::fake();
        $first = $this->request('OTP-FIRST');
        $second = $this->request('OTP-SECOND');
        [$verification, $code] = $this->issueAndDeliver($first);

        $this->withSession(['customer_tracking_otp' => [
            'verification_id' => $verification->id,
            'reservation_request_id' => $second->id,
        ]])->post('/track-request/sms-verification/confirm', ['verification_code' => $code])
            ->assertSessionHasErrors('verification_code');
        $this->assertSame(CustomerTrackingVerificationState::Active, $verification->fresh()->state);

        $this->withSession(['customer_tracking_otp' => [
            'verification_id' => $verification->id,
            'reservation_request_id' => $first->id,
        ]])->post('/track-request/sms-verification/confirm', ['verification_code' => $code])
            ->assertRedirect("/track-request/{$first->reference}");
        $this->post('/track-request/sms-verification/confirm', ['verification_code' => $code])
            ->assertSessionHasErrors('verification_code');

        [$expired, $expiredCode] = $this->issueAndDeliver($second);
        $this->travel(6)->minutes();
        $this->withSession(['customer_tracking_otp' => [
            'verification_id' => $expired->id,
            'reservation_request_id' => $second->id,
        ]])->post('/track-request/sms-verification/confirm', ['verification_code' => $expiredCode])
            ->assertSessionHasErrors('verification_code');
    }

    public function test_incorrect_attempts_lock_a_code_and_resend_supersedes_the_previous_code_after_cooldown(): void
    {
        Queue::fake();
        $request = $this->request();
        [$verification] = $this->issueAndDeliver($request);
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->withSession(['customer_tracking_otp' => [
                'verification_id' => $verification->id,
                'reservation_request_id' => $request->id,
            ]])->post('/track-request/sms-verification/confirm', ['verification_code' => '000000'])
                ->assertSessionHasErrors('verification_code');
        }
        $this->assertSame(CustomerTrackingVerificationState::Locked, $verification->fresh()->state);

        $this->post('/track-request/sms-verification', ['reference' => $request->reference, 'mobile_number' => '09171234567'])->assertRedirect();
        $this->assertDatabaseCount('customer_tracking_verifications', 2);

        $active = CustomerTrackingVerification::latest('id')->firstOrFail();
        $this->travel(61)->seconds();
        $this->post('/track-request/sms-verification', ['reference' => $request->reference, 'mobile_number' => '09171234567'])->assertRedirect();
        $this->assertSame(CustomerTrackingVerificationState::Superseded, $active->fresh()->state);
        $this->assertDatabaseCount('customer_tracking_verifications', 3);
    }

    public function test_disabled_sms_leaves_access_code_as_the_safe_alternative_without_creating_a_verification(): void
    {
        config()->set('operational-notifications.sms.enabled', false);
        $request = $this->request();
        $this->post('/track-request/sms-verification', ['reference' => $request->reference, 'mobile_number' => '09171234567'])
            ->assertRedirect()
            ->assertSessionHas('status', 'SMS verification is unavailable at the moment. Use your Customer Access Code to continue.');
        $this->assertDatabaseCount('customer_tracking_verifications', 0);
    }

    public function test_lookup_restores_only_a_live_sms_challenge_and_gives_an_expired_challenge_a_safe_recovery_path(): void
    {
        Queue::fake();
        $request = $this->request();

        $this->post('/track-request/sms-verification', [
            'reference' => $request->reference,
            'mobile_number' => '+639171234567',
        ])->assertRedirect('/track-request');

        $this->get('/track-request')
            ->assertInertia(fn ($page) => $page
                ->where('smsVerificationAvailable', true)
                ->where('pendingSmsVerification.reference', $request->reference)
                ->where('pendingSmsVerification.mobile_number', '09171234567')
                ->where('pendingSmsVerification.delivery_status', 'queued')
                ->where('smsVerificationNotice', null));

        $this->travel(6)->minutes();

        $this->get('/track-request')
            ->assertInertia(fn ($page) => $page
                ->where('pendingSmsVerification', null)
                ->where('smsVerificationNotice', 'Your previous verification code has expired. Send a new code to continue.'));
    }

    public function test_expired_tracking_sessions_redirect_to_the_lookup_instead_of_returning_a_public_validation_error(): void
    {
        $request = $this->request();

        $this->get("/track-request/{$request->reference}")
            ->assertRedirect('/track-request')
            ->assertSessionHas('status', 'Your tracking session has expired. Verify this request again to continue.');
    }

    public function test_switching_to_customer_access_code_clears_an_unfinished_sms_challenge(): void
    {
        Queue::fake();
        $smsRequest = $this->request('OTP-SMS');
        $accessRequest = $this->request('OTP-ACCESS');
        $accessRequest->forceFill([
            'customer_access_code_hash' => Hash::make('ACCESS-CODE'),
        ])->save();

        $this->post('/track-request/sms-verification', [
            'reference' => $smsRequest->reference,
            'mobile_number' => '09171234567',
        ])->assertRedirect('/track-request');

        $this->post('/track-request/access', [
            'reference' => $accessRequest->reference,
            'mobile_number' => '09171234567',
            'access_code' => 'ACCESS-CODE',
        ])->assertRedirect("/track-request/{$accessRequest->reference}")
            ->assertSessionMissing('customer_tracking_otp');
    }

    public function test_scheduler_expiry_clears_unused_delivery_ciphertext_and_preserves_safe_history(): void
    {
        Queue::fake();
        $request = $this->request();
        $this->post('/track-request/sms-verification', ['reference' => $request->reference, 'mobile_number' => '09171234567']);
        $verification = CustomerTrackingVerification::sole();
        $this->assertNotNull($verification->code_ciphertext);
        $this->travel(6)->minutes();

        $this->artisan('customer-tracking:expire-verifications')->assertExitCode(0);

        $verification->refresh();
        $this->assertSame(CustomerTrackingVerificationState::Expired, $verification->state);
        $this->assertNull($verification->code_ciphertext);
        $this->assertDatabaseHas('audit_events', [
            'action' => 'reservation_request.customer_tracking_otp_expired',
            'subject_id' => $request->id,
        ]);
    }

    public function test_simulation_is_fail_closed_when_the_application_environment_is_production(): void
    {
        app()->detectEnvironment(fn () => 'production');
        app()->forgetInstance(SmsProvider::class);
        try {
            $this->assertFalse(app(SendCustomerTrackingVerificationCode::class)->isAvailable());
            $this->assertDatabaseCount('customer_tracking_verifications', 0);
        } finally {
            app()->detectEnvironment(fn () => 'testing');
            app()->forgetInstance(SmsProvider::class);
        }
    }

    public function test_otp_send_rate_limit_and_failed_simulated_transport_are_recorded_without_exposing_a_code(): void
    {
        Queue::fake();
        $request = $this->request();
        for ($attempt = 0; $attempt < 6; $attempt++) {
            $this->post('/track-request/sms-verification', ['reference' => $request->reference, 'mobile_number' => '09171234567'])->assertRedirect();
        }
        $key = 'customer-tracking-otp:send:'.hash('sha256', '127.0.0.1|'.$request->reference.'|09171234567');
        $this->assertTrue(RateLimiter::tooManyAttempts($key, 5));
        $this->assertDatabaseCount('customer_tracking_verifications', 1);

        app()->instance(SmsProvider::class, new class implements SmsProvider
        {
            public function name(): string
            {
                return 'failing-test';
            }

            public function supportsOtp(): bool
            {
                return true;
            }

            public function send(string $recipient, string $message): SmsSendResult
            {
                throw new \RuntimeException('simulated transport failure');
            }
        });
        $verification = CustomerTrackingVerification::sole();
        try {
            (new DispatchCustomerTrackingVerification($verification->id))->handle(app(SmsProvider::class));
            $this->fail('A retryable simulated transport failure must return to the worker.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('simulated transport failure', $exception->getMessage());
        }
        $this->assertDatabaseHas('customer_tracking_verification_delivery_attempts', [
            'customer_tracking_verification_id' => $verification->id,
            'outcome' => 'failed',
            'failure_code' => 'transport_failure',
        ]);
    }

    public function test_administrator_gets_privacy_safe_verification_history_while_authorized_staff_do_not_get_destination_or_attempt_details(): void
    {
        Queue::fake();
        $request = $this->request();
        [$verification] = $this->issueAndDeliver($request);
        $staff = User::factory()->create(['active' => true]);
        $staff->roles()->attach(Role::where('code', 'staff')->sole());
        $staff->permissionOverrides()->attach(
            Permission::where('code', 'reservation_request.view')->sole(),
            ['effect' => 'allow'],
        );

        $this->actingAs($this->administrator)->withSession(['access_version' => $this->administrator->access_version])
            ->get("/admin/reservation-requests/{$request->id}")
            ->assertInertia(fn ($page) => $page->where('trackingVerifications.0.id', $verification->id)
                ->where('trackingVerifications.0.destination_hint', '0917â€¢â€¢â€¢4567'));
        $this->actingAs($staff)->withSession(['access_version' => $staff->access_version])
            ->get("/admin/reservation-requests/{$request->id}")
            ->assertInertia(fn ($page) => $page->where('trackingVerifications.0.destination_hint', null)
                ->where('trackingVerifications.0.attempts', []));
    }

    public function test_postgresql_enforces_one_current_verification_and_append_only_delivery_attempt_history(): void
    {
        $request = $this->request();
        $verification = CustomerTrackingVerification::create($this->verificationData($request));
        $attempt = CustomerTrackingVerificationDeliveryAttempt::create([
            'customer_tracking_verification_id' => $verification->id,
            'attempt_number' => 1,
            'provider' => 'simulation',
            'outcome' => 'failed',
            'failure_code' => 'transport_failure',
            'attempted_at' => now(),
        ]);
        try {
            DB::transaction(fn () => DB::table('customer_tracking_verifications')->insert($this->verificationData($request)));
            $this->fail('Only one active verification may belong to a request.');
        } catch (QueryException) {
            $this->addToAssertionCount(1);
        }
        try {
            DB::transaction(fn () => DB::table('customer_tracking_verification_delivery_attempts')->whereKey($attempt->id)->update(['provider' => 'tampered']));
            $this->fail('Verification delivery attempts must be append-only.');
        } catch (QueryException) {
            $this->assertDatabaseHas('customer_tracking_verification_delivery_attempts', ['id' => $attempt->id, 'provider' => 'simulation']);
        }
    }

    /** @return array{0: CustomerTrackingVerification, 1: string} */
    private function issueAndDeliver(ReservationRequest $request): array
    {
        $this->post('/track-request/sms-verification', ['reference' => $request->reference, 'mobile_number' => '09171234567'])->assertRedirect();
        $verification = CustomerTrackingVerification::where('reservation_request_id', $request->id)->latest('id')->firstOrFail();
        $code = Crypt::decryptString($verification->getRawOriginal('code_ciphertext'));
        (new DispatchCustomerTrackingVerification($verification->id))->handle(app(SmsProvider::class));

        return [$verification->fresh(), $code];
    }

    /** @return array<string, mixed> */
    private function verificationData(ReservationRequest $request): array
    {
        return [
            'reservation_request_id' => $request->id,
            'code_hash' => bcrypt('123456'),
            'code_ciphertext' => Crypt::encryptString('123456'),
            'state' => 'pending_delivery',
            'attempt_count' => 0,
            'expires_at' => now()->addMinutes(5),
            'resend_available_at' => now()->addMinute(),
            'delivery_status' => 'queued',
            'created_at' => now(),
            'updated_at' => now(),
        ];
    }

    private function request(string $reference = 'OTP-REQUEST'): ReservationRequest
    {
        $product = $this->publishedMain();

        return ReservationRequest::create([
            'reference' => $reference.'-'.Str::upper(Str::random(6)),
            'idempotency_key' => (string) Str::uuid(),
            'origin' => 'public',
            'status' => 'submitted',
            'customer_name' => 'OTP Customer',
            'customer_mobile' => '09171234567',
            'customer_email' => null,
            'event_date' => now('Asia/Manila')->addDays(20)->toDateString(),
            'event_start_time' => '10:00:00',
            'event_end_time' => '14:00:00',
            'timezone' => 'Asia/Manila',
            'venue_information' => 'OTP test venue',
            'guest_count' => 150,
            'main_package_version_id' => $product->currentVersion->id,
            'estimated_subtotal_minor' => 100000,
            'currency' => 'PHP',
            'commercial_snapshot' => ['schema' => 1],
        ]);
    }

    private function publishedMain(): Product
    {
        $family = ProductFamily::query()->where('code', 'main_catering')->sole();
        $suffix = Str::lower(Str::random(8));
        $category = DishCategory::create(['code' => 'otp_category_'.$suffix, 'name' => 'OTP Category '.$suffix, 'active' => true]);
        $first = Dish::create(['code' => 'otp_food_a_'.$suffix, 'category_id' => $category->id, 'name' => 'OTP Food A '.$suffix, 'active' => true]);
        $second = Dish::create(['code' => 'otp_food_b_'.$suffix, 'category_id' => $category->id, 'name' => 'OTP Food B '.$suffix, 'active' => true]);
        $product = app(SaveProduct::class)->handle($this->administrator, ['family_id' => $family->id, 'name' => 'OTP Package '.$suffix, 'description' => null, 'active' => true]);
        $draft = $product->versions()->sole();
        app(SavePackageVersion::class)->handle($this->administrator, $product, [
            'base_price_pesos' => '750.00', 'selection_policy' => 'uniform', 'minimum_quantity' => 150,
            'quantity_step' => 1, 'maximum_quantity' => null, 'total_selection_count' => 2, 'draft_revision' => $draft->draft_revision,
        ], $draft);
        $draft->refresh();
        app(SavePackageMenuConfiguration::class)->handle($this->administrator, $draft, [
            'draft_revision' => $draft->draft_revision, 'total_selection_count' => 2,
            'food_item_ids' => [$first->id, $second->id], 'required_category_ids' => [],
        ]);
        $draft->refresh();
        app(PublishPackageVersion::class)->handle($this->administrator, $draft, $draft->draft_revision);

        return $product->fresh(['currentVersion']);
    }
}
