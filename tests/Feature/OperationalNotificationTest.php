<?php

namespace Tests\Feature;

use App\Actions\Package\PublishPackageVersion;
use App\Actions\Package\SavePackageMenuConfiguration;
use App\Actions\Package\SavePackageVersion;
use App\Actions\Package\SaveProduct;
use App\Actions\Payments\ReviewPayment;
use App\Actions\Payments\SubmitCustomerPaymentEvidence;
use App\Actions\Quotation\CreateManualQuotation;
use App\Actions\Quotation\IssueQuotation;
use App\Enums\OperationalNotificationChannel;
use App\Enums\OperationalNotificationStatus;
use App\Jobs\DispatchOperationalNotification;
use App\Mail\OperationalNotificationMail;
use App\Models\Dish;
use App\Models\DishCategory;
use App\Models\NotificationDelivery;
use App\Models\NotificationDeliveryAttempt;
use App\Models\Product;
use App\Models\ProductFamily;
use App\Models\Quotation;
use App\Models\ReservationRequest;
use App\Models\Role;
use App\Models\User;
use App\Queries\Notifications\DeliveryHistory;
use App\Services\Notifications\OperationalNotificationPlanner;
use App\Services\Notifications\Sms\SmsProvider;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use RuntimeException;
use Tests\Support\LegacyCollections;
use Tests\TestCase;

class OperationalNotificationTest extends TestCase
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
        config()->set('operational-notifications.email.enabled', true);
        config()->set('operational-notifications.sms.enabled', false);
    }

    public function test_issuing_a_quotation_plans_idempotent_channel_records_without_exposing_the_public_token(): void
    {
        Queue::fake();
        $quotation = $this->manualQuotation('customer@example.test');

        $result = app(IssueQuotation::class)->handle($this->administrator, $quotation->currentVersion);
        $version = $result['version'];

        $this->assertDatabaseCount('notification_deliveries', 2);
        $email = NotificationDelivery::query()->where('channel', 'email')->sole();
        $sms = NotificationDelivery::query()->where('channel', 'sms')->sole();
        $this->assertSame(OperationalNotificationStatus::Queued, $email->status);
        $this->assertSame(OperationalNotificationStatus::Suppressed, $sms->status);
        $this->assertSame('sms_disabled', $sms->failure_code);
        $this->assertSame(url('/track-request'), $email->action_url);
        $this->assertStringNotContainsString($result['public_token'], json_encode($email->content_snapshot, JSON_THROW_ON_ERROR));
        $this->assertStringNotContainsString($result['public_token'], $email->action_url);
        $this->assertStringContainsString(url('/track-request'), $sms->content_snapshot['sms']);
        $this->assertStringNotContainsString($result['public_token'], $sms->content_snapshot['sms']);
        Queue::assertPushed(DispatchOperationalNotification::class, 1);

        app(OperationalNotificationPlanner::class)->quotationIssued($version);
        $this->assertDatabaseCount('notification_deliveries', 2);
    }

    public function test_missing_optional_email_and_disabled_sms_are_recorded_as_safe_suppressions(): void
    {
        Queue::fake();
        $quotation = $this->manualQuotation(null);
        app(IssueQuotation::class)->handle($this->administrator, $quotation->currentVersion);

        $this->assertDatabaseHas('notification_deliveries', [
            'event_type' => 'quotation_issued',
            'channel' => 'email',
            'status' => 'suppressed',
            'failure_code' => 'missing_contact',
        ]);
        $this->assertDatabaseHas('notification_deliveries', [
            'event_type' => 'quotation_issued',
            'channel' => 'sms',
            'status' => 'suppressed',
            'failure_code' => 'sms_disabled',
        ]);
        Queue::assertNothingPushed();
    }

    public function test_an_enabled_sms_flag_without_an_approved_adapter_is_suppressed_instead_of_queued(): void
    {
        Queue::fake();
        config()->set('operational-notifications.sms.enabled', true);
        config()->set('operational-notifications.sms.driver', 'disabled');
        $quotation = $this->manualQuotation('customer@example.test');

        app(IssueQuotation::class)->handle($this->administrator, $quotation->currentVersion);

        $this->assertDatabaseHas('notification_deliveries', [
            'event_type' => 'quotation_issued',
            'channel' => 'sms',
            'status' => 'suppressed',
            'failure_code' => 'sms_provider_unconfigured',
        ]);
        Queue::assertPushed(DispatchOperationalNotification::class, 1);
    }

    public function test_customer_payment_evidence_plans_customer_and_administrator_review_messages_without_verifying_payment(): void
    {
        Queue::fake();
        $quotation = $this->manualQuotation('customer@example.test');
        app(IssueQuotation::class)->handle($this->administrator, $quotation->currentVersion);

        $payment = app(SubmitCustomerPaymentEvidence::class)->handle(
            $quotation->fresh(['currentVersion']),
            ['idempotency_key' => (string) str()->uuid()],
            UploadedFile::fake()->image('receipt.png'),
        );

        $this->assertSame('pending_verification', $payment->status->value);
        $this->assertDatabaseHas('notification_deliveries', [
            'event_type' => 'payment_evidence_received',
            'recipient_kind' => 'customer',
            'channel' => 'email',
            'status' => 'queued',
        ]);
        $this->assertDatabaseHas('notification_deliveries', [
            'event_type' => 'payment_evidence_submitted',
            'recipient_kind' => 'team_member',
            'recipient_user_id' => $this->administrator->id,
            'channel' => 'email',
            'status' => 'queued',
        ]);
        $this->assertDatabaseMissing('notification_deliveries', [
            'event_type' => 'reservation_confirmed',
        ]);

        app(ReviewPayment::class)->verify($this->administrator, $payment, null, 100000, 'Payment verified.');
        $this->assertDatabaseHas('notification_deliveries', [
            'event_type' => 'payment_verified',
            'recipient_kind' => 'customer',
            'channel' => 'email',
            'status' => 'queued',
        ]);
    }

    public function test_public_inquiry_plans_a_customer_acknowledgment_and_authorized_internal_review_once(): void
    {
        Queue::fake();
        $product = $this->publishedMain();
        $version = $product->currentVersion;
        $selection = [
            'type' => 'package',
            'product_id' => $product->id,
            'version_id' => $version->id,
            'quantity' => 150,
            'groups' => [[
                'quantity' => 150,
                'selections' => [
                    'food_items' => collect($version->snapshot()['menu']['food_items'])->pluck('id')->all(),
                    'food_sizes' => [],
                ],
            ]],
        ];
        $payload = [
            'idempotency_key' => (string) str()->uuid(),
            'full_name' => 'Maria Santos',
            'mobile_number' => '09171234567',
            'email' => 'customer@example.test',
            'event_date' => now('Asia/Manila')->addDays(20)->toDateString(),
            'event_start_time' => '10:00',
            'venue_information' => 'City venue',
        ];
        $session = ['storefront.selection' => ['package:'.$product->id => $selection]];

        $this->withSession($session)->post('/reservation-request', $payload)->assertRedirect();
        $request = ReservationRequest::sole();
        $this->assertDatabaseHas('notification_deliveries', [
            'reservation_request_id' => $request->id,
            'event_type' => 'inquiry_acknowledged',
            'recipient_kind' => 'customer',
            'channel' => 'email',
            'status' => 'queued',
        ]);
        $this->assertDatabaseHas('notification_deliveries', [
            'reservation_request_id' => $request->id,
            'event_type' => 'inquiry_submitted',
            'recipient_kind' => 'team_member',
            'recipient_user_id' => $this->administrator->id,
            'channel' => 'email',
            'status' => 'queued',
        ]);

        $this->withSession($session)->post('/reservation-request', $payload)->assertRedirect();
        $this->assertSame(3, NotificationDelivery::query()->where('reservation_request_id', $request->id)->count());
    }

    public function test_email_job_records_transport_acceptance_without_claiming_recipient_delivery(): void
    {
        Mail::fake();
        $delivery = $this->queuedEmailDelivery();

        (new DispatchOperationalNotification($delivery->id))->handle(app(SmsProvider::class));

        $delivery->refresh();
        $this->assertSame(OperationalNotificationStatus::Accepted, $delivery->status);
        $this->assertNotNull($delivery->accepted_at);
        $this->assertDatabaseHas('notification_delivery_attempts', [
            'notification_delivery_id' => $delivery->id,
            'attempt_number' => 1,
            'outcome' => 'accepted',
        ]);
        Mail::assertSent(OperationalNotificationMail::class, 1);
    }

    public function test_transport_failure_keeps_the_delivery_queued_for_a_retry_and_records_a_safe_attempt(): void
    {
        $delivery = $this->queuedEmailDelivery();
        Mail::shouldReceive('to')->once()->andThrow(new RuntimeException('Do not disclose transport detail.'));

        try {
            (new DispatchOperationalNotification($delivery->id))->handle(app(SmsProvider::class));
            $this->fail('A retryable transport failure must be returned to the queue worker.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Do not disclose transport detail.', $exception->getMessage());
        }

        $delivery->refresh();
        $this->assertSame(OperationalNotificationStatus::Queued, $delivery->status);
        $this->assertSame('transport_failure', $delivery->failure_code);
        $this->assertDatabaseHas('notification_delivery_attempts', [
            'notification_delivery_id' => $delivery->id,
            'attempt_number' => 1,
            'outcome' => 'failed',
            'failure_code' => 'transport_failure',
        ]);
    }

    public function test_postgresql_enforces_recipient_integrity_and_append_only_delivery_attempt_history(): void
    {
        $quotation = $this->manualQuotation('customer@example.test');
        $delivery = $this->queuedEmailDelivery($quotation);
        $attempt = NotificationDeliveryAttempt::create([
            'notification_delivery_id' => $delivery->id,
            'attempt_number' => 1,
            'provider' => 'test',
            'outcome' => 'failed',
            'failure_code' => 'transport_failure',
            'attempted_at' => now(),
        ]);

        try {
            DB::transaction(fn () => DB::table('notification_deliveries')->insert([
                'quotation_id' => $quotation->id,
                'event_type' => 'invalid',
                'source_type' => 'quotation',
                'source_id' => $quotation->id,
                'deduplication_key' => 'invalid-team-recipient',
                'recipient_kind' => 'team_member',
                'recipient_user_id' => null,
                'channel' => 'email',
                'status' => 'suppressed',
                'content_snapshot' => json_encode(['schema' => 1], JSON_THROW_ON_ERROR),
                'failure_code' => 'missing_contact',
                'created_at' => now(),
                'updated_at' => now(),
            ]));
            $this->fail('A team-member delivery must name its intended team member.');
        } catch (QueryException) {
            $this->addToAssertionCount(1);
        }

        try {
            DB::transaction(fn () => DB::table('notification_delivery_attempts')->where('id', $attempt->id)->update(['provider' => 'tampered']));
            $this->fail('Delivery attempt history must be append-only.');
        } catch (QueryException) {
            $this->assertDatabaseHas('notification_delivery_attempts', ['id' => $attempt->id, 'provider' => 'test']);
        }
    }

    public function test_staff_delivery_history_excludes_internal_recipients_and_contact_addresses(): void
    {
        $quotation = $this->manualQuotation('customer@example.test');
        $this->queuedEmailDelivery($quotation);
        NotificationDelivery::create([
            'quotation_id' => $quotation->id,
            'event_type' => 'payment_evidence_submitted',
            'source_type' => 'payment',
            'source_id' => 999,
            'deduplication_key' => 'internal-history-'.$quotation->id,
            'recipient_kind' => 'team_member',
            'recipient_user_id' => $this->administrator->id,
            'channel' => OperationalNotificationChannel::Email,
            'recipient_address' => $this->administrator->email,
            'status' => OperationalNotificationStatus::Queued,
            'content_snapshot' => ['schema' => 1, 'subject' => 'Internal'],
            'action_url' => url('/admin/quotations/'.$quotation->id),
            'queued_at' => now(),
        ]);
        $staff = User::factory()->create(['active' => true]);
        $staff->roles()->attach(Role::where('code', 'staff')->sole());

        $history = app(DeliveryHistory::class)->forQuotation($quotation, $staff);

        $this->assertCount(1, $history);
        $this->assertSame('Customer', $history[0]['recipient']);
        $this->assertArrayNotHasKey('recipient_address', $history[0]);
        $this->assertArrayNotHasKey('content_snapshot', $history[0]);
        $this->assertSame([], $history[0]['attempts']);
        $this->assertNull($history[0]['transport_label']);
    }

    public function test_administrator_history_explains_that_a_simulation_was_not_a_real_customer_delivery(): void
    {
        $quotation = $this->manualQuotation('customer@example.test');
        $delivery = $this->queuedEmailDelivery($quotation);
        NotificationDeliveryAttempt::create([
            'notification_delivery_id' => $delivery->id,
            'attempt_number' => 1,
            'provider' => 'local_simulation',
            'outcome' => 'accepted',
            'attempted_at' => now(),
        ]);
        $delivery->forceFill([
            'status' => OperationalNotificationStatus::Accepted,
            'accepted_at' => now(),
            'failure_code' => null,
        ])->save();

        $history = app(DeliveryHistory::class)->forQuotation($quotation, $this->administrator);

        $this->assertSame('Simulated locally; no real message was sent.', $history[0]['transport_label']);
        $this->assertCount(1, $history[0]['attempts']);
    }

    private function manualQuotation(?string $email): Quotation
    {
        return app(CreateManualQuotation::class)->handle($this->administrator, [
            'customer_name' => 'Maria Santos',
            'customer_mobile' => '09171234567',
            'customer_email' => $email,
            'event_date' => now('Asia/Manila')->addDays(20)->toDateString(),
            'event_start_time' => '10:00',
            'venue_information' => 'City venue',
            'event_notes' => null,
            'lines' => [['description' => 'Catering', 'quantity' => 1, 'unit_price' => '48000.00']],
        ]);
    }

    private function queuedEmailDelivery(?Quotation $quotation = null): NotificationDelivery
    {
        $quotation ??= $this->manualQuotation('customer@example.test');

        return NotificationDelivery::create([
            'quotation_id' => $quotation->id,
            'event_type' => 'test_message',
            'source_type' => 'quotation',
            'source_id' => $quotation->id,
            'deduplication_key' => 'test-email-'.$quotation->id.'-'.str()->uuid(),
            'recipient_kind' => 'customer',
            'channel' => OperationalNotificationChannel::Email,
            'recipient_address' => 'customer@example.test',
            'status' => OperationalNotificationStatus::Queued,
            'content_snapshot' => [
                'schema' => 1,
                'subject' => 'Test message',
                'heading' => 'Test message',
                'body' => 'A safe transactional test message.',
                'action_label' => 'Track your request',
                'sms' => 'Safe test message.',
            ],
            'action_url' => url('/track-request'),
            'queued_at' => now(),
        ]);
    }

    private function publishedMain(): Product
    {
        $family = ProductFamily::query()->where('code', 'main_catering')->sole();
        $category = DishCategory::create([
            'code' => 'notification_main_'.str()->lower(str()->random(6)),
            'name' => 'Notification Main '.str()->lower(str()->random(6)),
            'active' => true,
        ]);
        $first = Dish::create([
            'code' => 'notification_food_'.str()->lower(str()->random(6)),
            'category_id' => $category->id,
            'name' => 'Notification Rice',
            'active' => true,
        ]);
        $second = Dish::create([
            'code' => 'notification_food_'.str()->lower(str()->random(6)),
            'category_id' => $category->id,
            'name' => 'Notification Chicken',
            'active' => true,
        ]);
        $product = app(SaveProduct::class)->handle($this->administrator, [
            'family_id' => $family->id,
            'name' => 'Notification Main Catering',
            'description' => null,
            'active' => true,
        ]);
        $draft = $product->versions()->sole();
        app(SavePackageVersion::class)->handle($this->administrator, $product, [
            'base_price_pesos' => '750.00',
            'selection_policy' => 'uniform',
            'minimum_quantity' => 150,
            'quantity_step' => 1,
            'maximum_quantity' => null,
            'total_selection_count' => 2,
            'draft_revision' => $draft->draft_revision,
        ], $draft);
        $draft->refresh();
        app(SavePackageMenuConfiguration::class)->handle($this->administrator, $draft, [
            'draft_revision' => $draft->draft_revision,
            'total_selection_count' => 2,
            'food_item_ids' => [$first->id, $second->id],
            'required_category_ids' => [],
        ]);
        $draft->refresh();
        app(PublishPackageVersion::class)->handle($this->administrator, $draft, $draft->draft_revision);

        return $product->fresh(['currentVersion']);
    }
}
