<?php

use App\Http\Controllers\Admin\BookingController as AdminBookingController;
use App\Http\Controllers\Admin\BusinessRuleController as AdminBusinessRuleController;
use App\Http\Controllers\Admin\DashboardController as AdminDashboardController;
use App\Http\Controllers\Admin\MachineApprovalController as AdminMachineApprovalController;
use App\Http\Controllers\Admin\MachineController as AdminMachineController;
use App\Http\Controllers\Admin\PaymentController as AdminPaymentController;
use App\Http\Controllers\Admin\ReportController as AdminReportController;
use App\Http\Controllers\Admin\ReviewController as AdminReviewController;
use App\Http\Controllers\Admin\UserController as AdminUserController;
use App\Http\Controllers\Auth\ChangePasswordController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\LogoutController;
use App\Http\Controllers\Auth\PasswordRecoveryController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\BookingDocumentController;
use App\Http\Controllers\Buyer\BookingController as BuyerBookingController;
use App\Http\Controllers\Buyer\DashboardController as BuyerDashboardController;
use App\Http\Controllers\Buyer\ReviewController as BuyerReviewController;
use App\Http\Controllers\CompanyProfileController;
use App\Http\Controllers\EnquiryController;
use App\Http\Controllers\MachineAvailabilityExceptionController;
use App\Http\Controllers\MachineController;
use App\Http\Controllers\MachineImageController;
use App\Http\Controllers\MachineOperationalStatusController;
use App\Http\Controllers\MachineReservedPeriodController;
use App\Http\Controllers\MachineSpecificationController;
use App\Http\Controllers\MachineWeeklyScheduleController;
use App\Http\Controllers\MarketplaceController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\Owner\BookingRequestController as OwnerBookingRequestController;
use App\Http\Controllers\Owner\DashboardController as OwnerDashboardController;
use App\Http\Controllers\Owner\ReviewController as OwnerReviewController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\RescheduleController;
use App\Models\User;
use Illuminate\Support\Facades\Route;

Route::get('/', [MarketplaceController::class, 'home'])->name('home');

Route::get('/about', function () {
    return view('public.about');
})->name('about');

Route::get('/contact', function () {
    return view('public.contact');
})->name('contact');
Route::post('/contact', [EnquiryController::class, 'store'])->middleware('throttle:5,1,enquiry')->name('contact.store');

Route::get('/how-it-works', function () {
    return view('public.how-it-works');
})->name('how-it-works');

Route::get('/machines', [MarketplaceController::class, 'index'])->name('machines');
Route::get('/machines/{machine}', [MarketplaceController::class, 'show'])->whereNumber('machine')->name('machines.show');
Route::get('/machine-details', [MarketplaceController::class, 'legacy'])->name('machine-details');

// Authorized delivery for owner-managed machine images. New uploads are private;
// public access is limited to images belonging to approved machines.
Route::get('/machine-images/{machine}/{image}', [MachineImageController::class, 'show'])
    ->whereNumber(['machine', 'image'])
    ->name('machine-images.show');

Route::middleware('guest')->group(function () {
    Route::view('/forgot-password', 'public.recovery')->name('password.request');
    Route::post('/forgot-password', [PasswordRecoveryController::class, 'send'])->middleware('throttle:5,1,recovery-link')->name('password.email');
    Route::get('/reset-password/{token}', [PasswordRecoveryController::class, 'edit'])->name('password.reset');
    Route::post('/reset-password', [PasswordRecoveryController::class, 'update'])->middleware('throttle:5,1,recovery-reset')->name('password.update');
});

Route::get('/login', function () {
    return view('public.login');
})->name('login');

Route::get('/register', function () {
    return view('public.register');
})->name('register');

Route::post('/register', RegisterController::class)->middleware('throttle:5,1,registration')->name('register.store');

Route::post('/login', LoginController::class)->name('login.store');

Route::post('/logout', LogoutController::class)->middleware('auth')->name('logout');

Route::middleware(['auth', 'role:'.User::ROLE_OWNER])
    ->prefix('owner')
    ->name('owner.')
    ->group(function () {
        Route::get('/dashboard', OwnerDashboardController::class)->name('dashboard');

        Route::get('/company-profile', function () {
            return view('owner.company-profile');
        })->name('company-profile');

        Route::patch('/company-profile', [CompanyProfileController::class, 'update'])->name('company-profile.update');

        Route::get('/machines', [MachineController::class, 'index'])->name('machines');

        Route::get('/machines/create', [MachineController::class, 'create'])->name('machines.create');

        Route::post('/machines', [MachineController::class, 'store'])->name('machines.store');

        Route::get('/machines/{machine}', [MachineController::class, 'show'])
            ->whereNumber('machine')
            ->name('machines.show');

        Route::get('/machines/{machine}/edit', [MachineController::class, 'edit'])
            ->whereNumber('machine')
            ->name('machines.edit');

        Route::patch('/machines/{machine}/resubmit', [MachineController::class, 'resubmit'])->whereNumber('machine')->name('machines.resubmit');
        Route::patch('/machines/{machine}', [MachineController::class, 'update'])
            ->whereNumber('machine')
            ->name('machines.update');

        Route::delete('/machines/{machine}', [MachineController::class, 'destroy'])
            ->whereNumber('machine')
            ->name('machines.destroy');

        Route::post('/machines/{machine}/images', [MachineImageController::class, 'store'])
            ->whereNumber('machine')
            ->name('machines.images.store');

        Route::patch('/machines/{machine}/images/{image}/primary', [MachineImageController::class, 'primary'])
            ->whereNumber(['machine', 'image'])
            ->name('machines.images.primary');

        Route::delete('/machines/{machine}/images/{image}', [MachineImageController::class, 'destroy'])
            ->whereNumber(['machine', 'image'])
            ->name('machines.images.destroy');

        Route::post('/machines/{machine}/specifications', [MachineSpecificationController::class, 'store'])
            ->whereNumber('machine')
            ->name('machines.specifications.store');

        Route::patch('/machines/{machine}/specifications/{specification}', [MachineSpecificationController::class, 'update'])
            ->whereNumber(['machine', 'specification'])
            ->name('machines.specifications.update');

        Route::delete('/machines/{machine}/specifications/{specification}', [MachineSpecificationController::class, 'destroy'])
            ->whereNumber(['machine', 'specification'])
            ->name('machines.specifications.destroy');

        Route::get('/add-machine', [MachineController::class, 'create'])->name('add-machine');

        Route::get('/availability', [MachineWeeklyScheduleController::class, 'index'])->name('availability');

        Route::patch('/machines/{machine}/weekly-schedule', [MachineWeeklyScheduleController::class, 'update'])
            ->whereNumber('machine')
            ->name('machines.weekly-schedule.update');

        Route::post('/machines/{machine}/availability-exceptions', [MachineAvailabilityExceptionController::class, 'store'])
            ->whereNumber('machine')
            ->name('machines.availability-exceptions.store');

        Route::patch('/machines/{machine}/availability-exceptions/{exception}', [MachineAvailabilityExceptionController::class, 'update'])
            ->whereNumber(['machine', 'exception'])
            ->name('machines.availability-exceptions.update');

        Route::delete('/machines/{machine}/availability-exceptions/{exception}', [MachineAvailabilityExceptionController::class, 'destroy'])
            ->whereNumber(['machine', 'exception'])
            ->name('machines.availability-exceptions.destroy');

        Route::post('/machines/{machine}/reserved-periods', [MachineReservedPeriodController::class, 'store'])
            ->whereNumber('machine')
            ->name('machines.reserved-periods.store');

        Route::patch('/machines/{machine}/reserved-periods/{reservedPeriod}', [MachineReservedPeriodController::class, 'update'])
            ->whereNumber(['machine', 'reservedPeriod'])
            ->name('machines.reserved-periods.update');

        Route::delete('/machines/{machine}/reserved-periods/{reservedPeriod}', [MachineReservedPeriodController::class, 'destroy'])
            ->whereNumber(['machine', 'reservedPeriod'])
            ->name('machines.reserved-periods.destroy');

        Route::patch('/machines/{machine}/operational-status', [MachineOperationalStatusController::class, 'update'])
            ->whereNumber('machine')
            ->name('machines.operational-status.update');

        Route::get('/booking-requests', [OwnerBookingRequestController::class, 'index'])->name('booking-requests');
        Route::patch('/booking-requests/{booking}/reschedule/{proposal}', [RescheduleController::class, 'decide'])
            ->whereNumber('booking')->whereUuid('proposal')->name('reschedule');
        Route::get('/booking-requests/{booking}', [OwnerBookingRequestController::class, 'show'])
            ->whereNumber('booking')
            ->name('booking-requests.show');
        Route::patch('/booking-requests/{booking}/accept', [OwnerBookingRequestController::class, 'accept'])
            ->whereNumber('booking')
            ->name('booking-requests.accept');
        Route::patch('/booking-requests/{booking}/reject', [OwnerBookingRequestController::class, 'reject'])
            ->whereNumber('booking')
            ->name('booking-requests.reject');
        Route::patch('/booking-requests/{booking}/start-work', [OwnerBookingRequestController::class, 'startWork'])
            ->whereNumber('booking')
            ->name('booking-requests.start-work');
        Route::patch('/booking-requests/{booking}/finish-work', [OwnerBookingRequestController::class, 'finishWork'])
            ->whereNumber('booking')
            ->name('booking-requests.finish-work');

        Route::get('/accepted-bookings', [OwnerBookingRequestController::class, 'accepted'])->name('accepted-bookings');
        Route::get('/ongoing-work', [OwnerBookingRequestController::class, 'ongoing'])->name('ongoing-work');
        Route::get('/completed-work', [OwnerBookingRequestController::class, 'completed'])->name('completed-work');

        Route::get('/earnings', function () {
            return view('owner.earnings');
        })->name('earnings');

        Route::get('/payment-history', function () {
            return view('owner.payment-history');
        })->name('payment-history');

        Route::get('/reviews', [OwnerReviewController::class, 'index'])->name('reviews');
        Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications');
        Route::patch('/notifications/read-all', [NotificationController::class, 'markAllRead'])->name('notifications.read-all');
        Route::patch('/notifications/{notification}/read', [NotificationController::class, 'markRead'])->whereUuid('notification')->name('notifications.read');
        Route::get('/booking-requests/{booking}/documents/{document}', [BookingDocumentController::class, 'show'])
            ->whereNumber(['booking', 'document'])->name('booking-requests.documents.show');

        Route::get('/profile', function () {
            return view('owner.profile');
        })->name('profile');

        Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');

        Route::patch('/password', [ChangePasswordController::class, 'update'])->name('password.update');
    });

Route::middleware(['auth', 'role:'.User::ROLE_BUYER])
    ->prefix('buyer')
    ->name('buyer.')
    ->group(function () {
        Route::get('/dashboard', BuyerDashboardController::class)->name('dashboard');

        Route::get('/explore-machines', [MarketplaceController::class, 'index'])->name('explore-machines');
        Route::get('/explore-machines/{machine}', [MarketplaceController::class, 'show'])->whereNumber('machine')->name('explore-machines.show');

        Route::get('/booking-requests', [BuyerBookingController::class, 'index'])->name('booking-requests');
        Route::post('/machines/{machine}/bookings', [BuyerBookingController::class, 'store'])
            ->whereNumber('machine')
            ->name('machines.bookings.store');
        Route::post('/machines/{machine}/availability-check', [BuyerBookingController::class, 'checkAvailability'])
            ->whereNumber('machine')
            ->name('machines.availability-check');
        Route::post('/booking-requests/{booking}/reschedule', [RescheduleController::class, 'store'])
            ->whereNumber('booking')->name('reschedule');
        Route::get('/booking-requests/{booking}', [BuyerBookingController::class, 'show'])
            ->whereNumber('booking')
            ->name('booking-requests.show');
        Route::patch('/booking-requests/{booking}/cancel', [BuyerBookingController::class, 'cancel'])
            ->whereNumber('booking')
            ->name('booking-requests.cancel');
        Route::patch('/booking-requests/{booking}/confirm-completion', [BuyerBookingController::class, 'confirmCompletion'])
            ->whereNumber('booking')
            ->name('booking-requests.confirm-completion');

        Route::get('/accepted-bookings', [BuyerBookingController::class, 'accepted'])->name('accepted-bookings');
        Route::get('/ongoing-work', [BuyerBookingController::class, 'ongoing'])->name('ongoing-work');
        Route::get('/completed-bookings', [BuyerBookingController::class, 'completed'])->name('completed-bookings');

        Route::get('/payments', function () {
            return view('buyer.payments');
        })->name('payments');

        Route::get('/reviews', [BuyerReviewController::class, 'index'])->name('reviews');
        Route::post('/booking-requests/{booking}/review', [BuyerReviewController::class, 'store'])
            ->whereNumber('booking')->name('booking-requests.review.store');
        Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications');
        Route::patch('/notifications/read-all', [NotificationController::class, 'markAllRead'])->name('notifications.read-all');
        Route::patch('/notifications/{notification}/read', [NotificationController::class, 'markRead'])->whereUuid('notification')->name('notifications.read');
        Route::get('/booking-requests/{booking}/documents/{document}', [BookingDocumentController::class, 'show'])
            ->whereNumber(['booking', 'document'])->name('booking-requests.documents.show');

        Route::get('/profile', function () {
            return view('buyer.profile');
        })->name('profile');

        Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');

        Route::patch('/password', [ChangePasswordController::class, 'update'])->name('password.update');
    });

Route::middleware(['auth', 'role:'.User::ROLE_ADMIN])
    ->prefix('admin')
    ->name('admin.')
    ->group(function () {
        Route::get('/dashboard', AdminDashboardController::class)->name('dashboard');
        Route::get('/enquiries', [EnquiryController::class, 'index'])->name('enquiries');
        Route::get('/enquiries/{enquiry}', [EnquiryController::class, 'show'])->whereNumber('enquiry')->name('enquiries.show');
        Route::patch('/enquiries/{enquiry}', [EnquiryController::class, 'update'])->whereNumber('enquiry')->name('enquiries.update');

        Route::get('/users', [AdminUserController::class, 'index'])->name('users');
        Route::patch('/users/{user}/status', [AdminUserController::class, 'updateStatus'])
            ->whereNumber('user')
            ->name('users.status.update');

        Route::get('/machines', [AdminMachineController::class, 'index'])->name('machines');

        Route::get('/machine-approvals', [AdminMachineApprovalController::class, 'index'])->name('machine-approvals');
        Route::patch('/machines/{machine}/approve', [AdminMachineApprovalController::class, 'approve'])
            ->whereNumber('machine')
            ->name('machines.approve');
        Route::patch('/machines/{machine}/reject', [AdminMachineApprovalController::class, 'reject'])
            ->whereNumber('machine')
            ->name('machines.reject');

        Route::get('/bookings', [AdminBookingController::class, 'index'])->name('bookings');
        Route::get('/payments', [AdminPaymentController::class, 'index'])->name('payments');
        Route::get('/reviews', [AdminReviewController::class, 'index'])->name('reviews');
        Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications');
        Route::patch('/notifications/read-all', [NotificationController::class, 'markAllRead'])->name('notifications.read-all');
        Route::patch('/notifications/{notification}/read', [NotificationController::class, 'markRead'])->whereUuid('notification')->name('notifications.read');
        Route::get('/reports', AdminReportController::class)->name('reports');

        Route::get('/business-rules', [AdminBusinessRuleController::class, 'index'])->name('business-rules');
        Route::patch('/business-rules/{rule}', [AdminBusinessRuleController::class, 'update'])
            ->whereNumber('rule')
            ->name('business-rules.update');

        Route::get('/profile', function () {
            return view('admin.profile');
        })->name('profile');

        Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');

        Route::patch('/password', [ChangePasswordController::class, 'update'])->name('password.update');
    });
