<?php

namespace Tests\Feature;

use App\Actions\Cancellations\CreateCancellationRequest;
use App\Actions\Payments\RecordPayment;
use App\Actions\Payments\ReviewPayment;
use App\Actions\Quotation\CreateManualQuotation;
use App\Actions\Quotation\IssueQuotation;
use App\Actions\Quotation\RecordQuotationAcceptance;
use App\Actions\Reservations\ConfirmReservation;
use App\Actions\Reservations\CreateReservationChangeRequest;
use App\Models\PaymentMethod;
use App\Models\Permission;
use App\Models\Quotation;
use App\Models\Reservation;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class CustomerRequestsWorkspaceTest extends TestCase
{
    use RefreshDatabase;

    public function test_authorized_staff_can_open_the_task_oriented_customer_requests_workspace(): void
    {
        $this->seed(DatabaseSeeder::class);
        $staff = User::factory()->create();
        $staff->roles()->attach(Role::where('code', 'staff')->sole());
        $staff->permissionOverrides()->attach(
            Permission::where('code', 'reservation_request.manage')->sole(),
            ['effect' => 'allow'],
        );

        $this->actingAs($staff)->withSession(['access_version' => $staff->access_version])
            ->get('/admin/customer-requests?queue=not-a-queue')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('admin/customer-requests/index')
                ->where('activeQueue', 'new_inquiries')
                ->where('canCreateRequest', true)
                ->where('queues.0.key', 'new_inquiries')
                ->where('queues.1.key', 'needs_attention')
                ->where('queues.2.key', 'history')
                ->missing('queues.3.key'));
    }

    public function test_staff_without_case_permissions_cannot_open_the_customer_requests_workspace(): void
    {
        $this->seed(DatabaseSeeder::class);
        $staff = User::factory()->create();
        $staff->roles()->attach(Role::where('code', 'staff')->sole());

        $this->actingAs($staff)->withSession(['access_version' => $staff->access_version])
            ->get('/admin/customer-requests')
            ->assertForbidden();
    }

    public function test_staff_with_finance_visibility_can_open_only_their_payment_queue(): void
    {
        $this->seed(DatabaseSeeder::class);
        $staff = User::factory()->create();
        $staff->roles()->attach(Role::where('code', 'staff')->sole());
        $staff->permissionOverrides()->attach(
            Permission::where('code', 'payment.view')->sole(),
            ['effect' => 'allow'],
        );

        $this->actingAs($staff)->withSession(['access_version' => $staff->access_version])
            ->get('/admin/customer-requests')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('activeQueue', 'payment_review')
                ->where('queues.0.key', 'payment_review')
                ->missing('queues.1.key')
                ->where('canCreateRequest', false));
    }

    public function test_reservation_only_staff_do_not_receive_cancellation_rows_from_the_shared_case_queue(): void
    {
        $this->seed(DatabaseSeeder::class);
        $administrator = User::factory()->create(['active' => true]);
        $administrator->roles()->attach(Role::where('code', 'admin')->sole());
        [$quotation, $reservation] = $this->confirmedCase($administrator);
        [$cancellationQuotation] = $this->confirmedCase($administrator);

        app(CreateReservationChangeRequest::class)->handle($administrator, $reservation, [
            'idempotency_key' => (string) str()->uuid(),
            'venue_information' => 'Updated Quezon City venue',
        ], false);
        app(CreateCancellationRequest::class)->handle($administrator, $cancellationQuotation, [
            'idempotency_key' => (string) str()->uuid(),
            'reason' => 'Customer is considering a cancellation.',
        ], false);

        $staff = User::factory()->create();
        $staff->roles()->attach(Role::where('code', 'staff')->sole());
        $staff->permissionOverrides()->attach(
            Permission::where('code', 'reservation.view')->sole(),
            ['effect' => 'allow'],
        );

        $this->actingAs($staff)->withSession(['access_version' => $staff->access_version])
            ->get('/admin/customer-requests?queue=changes_and_cancellations')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('activeQueue', 'changes_and_cancellations')
                ->where('records.total', 1)
                ->where('records.data.0.kind', 'Reservation change'));
    }

    /** @return array{Quotation, Reservation} */
    private function confirmedCase(User $administrator): array
    {
        $quotation = app(CreateManualQuotation::class)->handle($administrator, [
            'customer_name' => 'Ana Santos',
            'customer_mobile' => '09171234567',
            'customer_email' => null,
            'event_date' => now('Asia/Manila')->addDays(35)->toDateString(),
            'event_start_time' => '10:00',
            'venue_information' => 'Quezon City venue',
            'event_notes' => null,
            'lines' => [['description' => 'Catering package', 'quantity' => 80, 'unit_price' => '1250.00']],
        ]);
        $version = app(IssueQuotation::class)->handle($administrator, $quotation->currentVersion)['version'];
        app(RecordQuotationAcceptance::class)->online($version, 'Ana Santos', 'customer-requests-workspace');

        $method = PaymentMethod::where('code', 'gcash')->firstOrFail();
        $method->update(['is_active' => true]);
        $payment = app(RecordPayment::class)->handle(null, $quotation, [
            'payment_method_id' => $method->id,
            'amount_minor' => 2000000,
            'paid_at' => now(),
            'transaction_reference' => null,
            'notes' => null,
            'idempotency_key' => (string) str()->uuid(),
        ], 'customer_submission', UploadedFile::fake()->createWithContent("payment-proof-{$quotation->id}.pdf", "payment proof {$quotation->id}"));
        app(ReviewPayment::class)->verify($administrator, $payment, $quotation->currentVersion);

        return [$quotation->fresh(), app(ConfirmReservation::class)->handle($administrator, $quotation->fresh(), 80)];
    }
}
