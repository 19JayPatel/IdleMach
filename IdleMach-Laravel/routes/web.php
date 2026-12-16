<?php

use App\Http\Controllers\Auth\ChangePasswordController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\LogoutController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\CompanyProfileController;
use App\Http\Controllers\MachineAvailabilityExceptionController;
use App\Http\Controllers\MachineController;
use App\Http\Controllers\MachineImageController;
use App\Http\Controllers\MachineOperationalStatusController;
use App\Http\Controllers\MachineReservedPeriodController;
use App\Http\Controllers\MachineSpecificationController;
use App\Http\Controllers\MachineWeeklyScheduleController;
use App\Http\Controllers\ProfileController;
use App\Models\User;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('public.home');
})->name('home');

Route::get('/about', function () {
    return view('public.about');
})->name('about');

Route::get('/contact', function () {
    return view('public.contact');
})->name('contact');

Route::get('/how-it-works', function () {
    return view('public.how-it-works');
})->name('how-it-works');

Route::get('/machines', function () {
    return view('public.machines');
})->name('machines');

Route::get('/machine-details', function () {
    return view('public.machine-details');
})->name('machine-details');

// Authorized delivery for owner-managed machine images. New uploads are private;
// public access is limited to images belonging to approved machines.
Route::get('/machine-images/{machine}/{image}', [MachineImageController::class, 'show'])
    ->whereNumber(['machine', 'image'])
    ->name('machine-images.show');

Route::get('/login', function () {
    return view('public.login');
})->name('login');

Route::get('/register', function () {
    return view('public.register');
})->name('register');

Route::post('/register', RegisterController::class)->name('register.store');

Route::post('/login', LoginController::class)->name('login.store');

Route::post('/logout', LogoutController::class)->middleware('auth')->name('logout');

Route::middleware(['auth', 'role:'.User::ROLE_OWNER])
    ->prefix('owner')
    ->name('owner.')
    ->group(function () {
        Route::get('/dashboard', function () {
            return view('owner.dashboard');
        })->name('dashboard');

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

        Route::get('/booking-requests', function () {
            return view('owner.booking-requests');
        })->name('booking-requests');

        Route::get('/accepted-bookings', function () {
            return view('owner.accepted-bookings');
        })->name('accepted-bookings');

        Route::get('/ongoing-work', function () {
            return view('owner.ongoing-work');
        })->name('ongoing-work');

        Route::get('/completed-work', function () {
            return view('owner.completed-work');
        })->name('completed-work');

        Route::get('/earnings', function () {
            return view('owner.earnings');
        })->name('earnings');

        Route::get('/payment-history', function () {
            return view('owner.payment-history');
        })->name('payment-history');

        Route::get('/reviews', function () {
            return view('owner.reviews');
        })->name('reviews');

        Route::get('/notifications', function () {
            return view('owner.notifications');
        })->name('notifications');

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
        Route::get('/dashboard', function () {
            return view('buyer.dashboard');
        })->name('dashboard');

        Route::get('/explore-machines', function () {
            return view('buyer.explore-machines');
        })->name('explore-machines');

        Route::get('/booking-requests', function () {
            return view('buyer.booking-requests');
        })->name('booking-requests');

        Route::get('/accepted-bookings', function () {
            return view('buyer.accepted-bookings');
        })->name('accepted-bookings');

        Route::get('/ongoing-work', function () {
            return view('buyer.ongoing-work');
        })->name('ongoing-work');

        Route::get('/completed-bookings', function () {
            return view('buyer.completed-bookings');
        })->name('completed-bookings');

        Route::get('/payments', function () {
            return view('buyer.payments');
        })->name('payments');

        Route::get('/reviews', function () {
            return view('buyer.reviews');
        })->name('reviews');

        Route::get('/notifications', function () {
            return view('buyer.notifications');
        })->name('notifications');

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
        Route::get('/dashboard', function () {
            return view('admin.dashboard');
        })->name('dashboard');

        Route::get('/users', function () {
            return view('admin.users');
        })->name('users');

        Route::get('/machines', function () {
            return view('admin.machines');
        })->name('machines');

        Route::get('/machine-approvals', function () {
            return view('admin.machine-approvals');
        })->name('machine-approvals');

        Route::get('/bookings', function () {
            return view('admin.bookings');
        })->name('bookings');

        Route::get('/payments', function () {
            return view('admin.payments');
        })->name('payments');

        Route::get('/reviews', function () {
            return view('admin.reviews');
        })->name('reviews');

        Route::get('/reports', function () {
            return view('admin.reports');
        })->name('reports');

        Route::get('/business-rules', function () {
            return view('admin.business-rules');
        })->name('business-rules');

        Route::get('/profile', function () {
            return view('admin.profile');
        })->name('profile');

        Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');

        Route::patch('/password', [ChangePasswordController::class, 'update'])->name('password.update');
    });
