<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\CancellationRequest;
use App\Models\Payment;
use App\Models\PencilBooking;
use App\Models\Quotation;
use App\Models\Reservation;
use App\Models\ReservationRequest;
use App\Queries\Operations\CustomerRequestsWorkspace;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class CustomerRequestsWorkspaceController extends Controller
{
    public function __invoke(Request $request, CustomerRequestsWorkspace $workspace): Response
    {
        $user = $request->user();
        abort_unless(
            $user->can('viewAny', ReservationRequest::class)
            || $user->can('viewAny', PencilBooking::class)
            || $user->can('viewAny', Quotation::class)
            || $user->can('viewAny', Reservation::class)
            || $user->can('viewAny', Payment::class)
            || $user->can('viewAny', CancellationRequest::class),
            403,
        );

        return Inertia::render('admin/customer-requests/index', [
            ...$workspace->for($user, $request->string('queue')->toString()),
            'canCreateRequest' => $user->can('create', ReservationRequest::class),
        ]);
    }
}
