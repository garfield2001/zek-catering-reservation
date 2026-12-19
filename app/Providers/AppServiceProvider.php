<?php

namespace App\Providers;

use App\Models\BusinessPolicy;
use App\Models\CancellationRequest;
use App\Models\Dish;
use App\Models\DishCategory;
use App\Models\DishOffering;
use App\Models\FamilyOrderDefault;
use App\Models\IndividualListing;
use App\Models\ListingVersion;
use App\Models\MeasurementUnit;
use App\Models\OfferingOption;
use App\Models\PackageVersion;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Models\PencilBooking;
use App\Models\Product;
use App\Models\ProductFamily;
use App\Models\Quotation;
use App\Models\QuotationAdjustmentRequest;
use App\Models\QuotationTermsVersion;
use App\Models\QuotationVersion;
use App\Models\Reservation;
use App\Models\ReservationRequest;
use App\Models\SelectionGroup;
use App\Models\User;
use App\Policies\BusinessPolicyPolicy;
use App\Policies\CancellationRequestPolicy;
use App\Policies\CatalogPolicy;
use App\Policies\FamilyOrderDefaultPolicy;
use App\Policies\ListingPolicy;
use App\Policies\PackagePolicy;
use App\Policies\PaymentPolicy;
use App\Policies\PencilBookingPolicy;
use App\Policies\ProductFamilyPolicy;
use App\Policies\QuotationPolicy;
use App\Policies\QuotationTermsVersionPolicy;
use App\Policies\ReservationPolicy;
use App\Policies\ReservationRequestPolicy;
use App\Services\Access\PermissionResolver;
use App\Services\Notifications\Sms\DisabledSmsProvider;
use App\Services\Notifications\Sms\LogSmsProvider;
use App\Services\Notifications\Sms\SimulationSmsProvider;
use App\Services\Notifications\Sms\SmsProvider;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(PermissionResolver::class);
        $this->app->singleton(SmsProvider::class, function (): SmsProvider {
            $driver = config('operational-notifications.sms.driver');
            $canUseLocalLog = app()->environment(['local', 'testing']);

            if (! config('operational-notifications.sms.enabled') || ! $canUseLocalLog) {
                return new DisabledSmsProvider;
            }

            return match ($driver) {
                'simulation' => new SimulationSmsProvider,
                'log' => new LogSmsProvider,
                default => new DisabledSmsProvider,
            };
        });
    }

    public function boot(): void
    {
        // Keep customer receipt uploads rate-limited without sharing the
        // bucket with unrelated public selection and request actions. A
        // customer may legitimately submit more than one receipt for the
        // same quotation during a single visit.
        RateLimiter::for('customer-payment-upload', fn (Request $request) => Limit::perMinute(5)
            ->by($request->ip().'|'.$request->route('reference')));

        Gate::define('dashboard.view', fn (User $user) => app(PermissionResolver::class)->allows($user, 'dashboard.view'));
        foreach ([DishCategory::class, Dish::class, DishOffering::class, OfferingOption::class, MeasurementUnit::class] as $model) {
            Gate::policy($model, CatalogPolicy::class);
        }
        Gate::policy(FamilyOrderDefault::class, FamilyOrderDefaultPolicy::class);
        Gate::policy(ProductFamily::class, ProductFamilyPolicy::class);
        Gate::policy(ReservationRequest::class, ReservationRequestPolicy::class);
        Gate::policy(Reservation::class, ReservationPolicy::class);
        Gate::policy(CancellationRequest::class, CancellationRequestPolicy::class);
        Gate::policy(BusinessPolicy::class, BusinessPolicyPolicy::class);
        Gate::policy(Payment::class, PaymentPolicy::class);
        Gate::policy(PaymentMethod::class, PaymentPolicy::class);
        Gate::policy(PencilBooking::class, PencilBookingPolicy::class);
        Gate::policy(QuotationTermsVersion::class, QuotationTermsVersionPolicy::class);
        foreach ([Quotation::class, QuotationVersion::class, QuotationAdjustmentRequest::class] as $model) {
            Gate::policy($model, QuotationPolicy::class);
        }
        Gate::policy(IndividualListing::class, ListingPolicy::class);
        Gate::policy(ListingVersion::class, ListingPolicy::class);
        foreach ([Product::class, PackageVersion::class, SelectionGroup::class] as $model) {
            Gate::policy($model, PackagePolicy::class);
        }
        // No global Admin Gate bypass: Policies must retain last-Admin/target protections.
    }
}
