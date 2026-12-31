<?php

namespace App\Providers;

use App\Models\Booking;
use App\Models\User;
use App\Policies\BookingPolicy;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // The application ships Bootstrap 5 and no Tailwind stylesheet. Laravel's
        // default Tailwind pagination renders unstyled, oversized SVGs here, so
        // use the Bootstrap 5 template already used by the marketplace lists.
        Paginator::useBootstrapFive();

        ResetPassword::createUrlUsing(
            static fn (User $user, string $token): string => rtrim(config('app.url'), '/').route('password.reset', [
                'token' => $token,
                'email' => $user->getEmailForPasswordReset(),
            ], false)
        );

        Gate::policy(Booking::class, BookingPolicy::class);

        View::composer(['components.owner.header', 'components.buyer.header', 'components.admin.header'], function ($view): void {
            $view->with('unreadNotificationCount', Auth::user()?->unreadNotifications()->count() ?? 0);
        });
        View::composer(['components.owner.sidebar', 'components.owner.header'], function ($view): void {
            $user = Auth::user();
            $company = $user?->company;
            $pendingBookingRequests = 0;

            if ($user && $company && $user->isOwner()) {
                $pendingBookingRequests = Booking::query()
                    ->where('status', 'pending')
                    ->whereHas('machine', fn ($query) => $query->where('company_id', $company->id))
                    ->count();
            }

            $ownerName = $user?->name ?: 'Owner';
            $displayName = $company?->company_name ?: $ownerName;
            $initials = Str::of($displayName)
                ->replaceMatches('/[^A-Za-z0-9 ]+/', ' ')
                ->trim()
                ->explode(' ')
                ->filter()
                ->take(2)
                ->map(fn ($part) => Str::upper(Str::substr($part, 0, 1)))
                ->implode('');

            $view->with([
                'ownerCompany' => $company,
                'ownerName' => $ownerName,
                'ownerInitials' => $initials !== '' ? $initials : 'OW',
                'ownerPendingBookingRequestsCount' => $pendingBookingRequests,
            ]);
        });

        View::composer(['components.buyer.sidebar', 'components.buyer.header'], function ($view): void {
            $user = Auth::user();
            $pendingBookingRequests = 0;

            if ($user && $user->isBuyer()) {
                $pendingBookingRequests = Booking::query()
                    ->where('buyer_id', $user->getKey())
                    ->where('status', Booking::STATUS_PENDING)
                    ->count();
            }

            $buyerName = $user?->name ?: 'Buyer';
            $initials = Str::of($buyerName)
                ->replaceMatches('/[^A-Za-z0-9 ]+/', ' ')
                ->trim()
                ->explode(' ')
                ->filter()
                ->take(2)
                ->map(fn ($part) => Str::upper(Str::substr($part, 0, 1)))
                ->implode('');

            $view->with([
                'buyerName' => $buyerName,
                'buyerInitials' => $initials !== '' ? $initials : 'BU',
                'buyerPendingBookingRequestsCount' => $pendingBookingRequests,
            ]);
        });
    }
}
