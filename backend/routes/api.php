<?php

use App\Http\Controllers\Api\Auth\AuthController;
use App\Http\Controllers\Api\Auth\EmailVerificationController;
use App\Http\Controllers\Api\Auth\PasswordResetController;
use App\Http\Controllers\Api\Admin\BookingController as AdminBookingController;
use App\Http\Controllers\Api\Admin\ReviewController as AdminReviewController;
use App\Http\Controllers\Api\Admin\ServiceCategoryController;
use App\Http\Controllers\Api\Admin\ServiceController;
use App\Http\Controllers\Api\Admin\DashboardController as AdminDashboardController;
use App\Http\Controllers\Api\Admin\FlaggedIssueController;
use App\Http\Controllers\Api\Admin\ProviderManagementController as AdminProviderManagementController;
use App\Http\Controllers\Api\Admin\ReportController;
use App\Http\Controllers\Api\Admin\UserManagementController;
use App\Http\Controllers\Api\BookingAvailabilityController;
use App\Http\Controllers\Api\CatalogController;
use App\Http\Controllers\Api\CustomerBookingController;
use App\Http\Controllers\Api\HealthCheckController;
use App\Http\Controllers\Api\NotificationController;
use App\Http\Controllers\Api\PaymentController;
use App\Http\Controllers\Api\AvatarController;
use App\Http\Controllers\Api\ProfileController;
use App\Http\Controllers\Api\ProviderDashboardController;
use App\Http\Controllers\Api\ProviderBookingController;
use App\Http\Controllers\Api\ProviderDirectoryController;
use App\Http\Controllers\Api\ProviderImageController;
use App\Http\Controllers\Api\ProviderManagementController;
use App\Http\Controllers\Api\ReviewController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function (): void {
    Route::get('/health', HealthCheckController::class);
    Route::get('/catalog/categories', [CatalogController::class, 'categories']);
    Route::get('/catalog/services', [CatalogController::class, 'services']);
    Route::get('/catalog/services/{service}', [CatalogController::class, 'showService']);
    Route::get('/providers', [ProviderDirectoryController::class, 'index']);
    Route::get('/providers/{provider}', [ProviderDirectoryController::class, 'show']);
    Route::get('/booking-slots', BookingAvailabilityController::class);

    Route::prefix('auth')->group(function (): void {
        Route::post('/register', [AuthController::class, 'register']);
        Route::post('/login', [AuthController::class, 'login']);
        Route::post('/forgot-password', [PasswordResetController::class, 'forgot']);
        Route::post('/reset-password', [PasswordResetController::class, 'reset']);
    });

    Route::middleware(['auth:sanctum', 'account.active'])->group(function (): void {
        // Logout and email verification do not require a verified email
        Route::post('/auth/logout', [AuthController::class, 'logout']);
        Route::post('/email/verification-notification', [EmailVerificationController::class, 'resend'])
            ->middleware('throttle:6,1');
        Route::get('/email/verify/{id}/{hash}', [EmailVerificationController::class, 'verify'])
            ->middleware('signed')
            ->name('verification.verify');

        // All remaining authenticated routes require email verification
        Route::middleware('verified')->group(function (): void {
        Route::get('/profile', [ProfileController::class, 'show']);
        Route::patch('/profile', [ProfileController::class, 'update']);
        Route::post('/profile/avatar', [AvatarController::class, 'update']);
        Route::get('/bookings', [CustomerBookingController::class, 'index']);
        Route::post('/bookings', [CustomerBookingController::class, 'store']);
        Route::get('/bookings/{booking}', [CustomerBookingController::class, 'show']);
        Route::post('/bookings/{booking}/cancel', [CustomerBookingController::class, 'cancel']);
        Route::post('/bookings/{booking}/reschedule', [CustomerBookingController::class, 'reschedule']);
        Route::get('/payments', [PaymentController::class, 'index']);
        Route::get('/payments/{payment}', [PaymentController::class, 'show']);
        Route::post('/payments/bookings/{booking}/attempt', [PaymentController::class, 'attempt']);
        Route::get('/notifications', [NotificationController::class, 'index']);
        Route::post('/notifications/{notification}/read', [NotificationController::class, 'markAsRead']);
        Route::get('/reviews', [ReviewController::class, 'index']);
        Route::post('/reviews', [ReviewController::class, 'store']);

        Route::middleware('role:provider')->prefix('provider')->group(function (): void {
            Route::get('/dashboard', ProviderDashboardController::class);
            Route::get('/profile', [ProviderManagementController::class, 'show']);
            Route::put('/profile', [ProviderManagementController::class, 'upsertProfile']);
            Route::post('/profile/image', [ProviderImageController::class, 'update']);
            Route::put('/services', [ProviderManagementController::class, 'syncServices']);
            Route::put('/availability', [ProviderManagementController::class, 'updateAvailability']);
            Route::post('/blocked-times', [ProviderManagementController::class, 'storeBlockedWindow']);
            Route::delete('/blocked-times/{blockedWindow}', [ProviderManagementController::class, 'destroyBlockedWindow']);
            Route::get('/requests', [ProviderBookingController::class, 'requests']);
            Route::get('/bookings', [ProviderBookingController::class, 'index']);
            Route::get('/bookings/{booking}', [ProviderBookingController::class, 'show']);
            Route::post('/bookings/{booking}/accept', [ProviderBookingController::class, 'accept']);
            Route::post('/bookings/{booking}/reject', [ProviderBookingController::class, 'reject']);
            Route::patch('/bookings/{booking}/status', [ProviderBookingController::class, 'updateStatus']);
        });

        Route::middleware('role:admin')->prefix('admin')->group(function (): void {
            Route::get('/dashboard', AdminDashboardController::class);
            Route::get('/users', [UserManagementController::class, 'index']);
            Route::patch('/users/{user}', [UserManagementController::class, 'update']);
            Route::get('/providers', [AdminProviderManagementController::class, 'index']);
            Route::patch('/providers/{provider}', [AdminProviderManagementController::class, 'update']);
            Route::get('/categories', [ServiceCategoryController::class, 'index']);
            Route::post('/categories', [ServiceCategoryController::class, 'store']);
            Route::patch('/categories/{category}', [ServiceCategoryController::class, 'update']);
            Route::delete('/categories/{category}', [ServiceCategoryController::class, 'destroy']);

            Route::get('/services', [ServiceController::class, 'index']);
            Route::post('/services', [ServiceController::class, 'store']);
            Route::patch('/services/{service}', [ServiceController::class, 'update']);
            Route::delete('/services/{service}', [ServiceController::class, 'destroy']);
            Route::get('/reports/bookings', [ReportController::class, 'bookings']);
            Route::get('/reports/payments', [ReportController::class, 'payments']);
            Route::patch('/bookings/{booking}', [AdminBookingController::class, 'update']);
            Route::delete('/reviews/{review}', [AdminReviewController::class, 'destroy']);
            Route::get('/issues', [FlaggedIssueController::class, 'index']);
            Route::post('/issues', [FlaggedIssueController::class, 'store']);
            Route::patch('/issues/{issue}', [FlaggedIssueController::class, 'update']);
        });
        }); // end verified
    });
});
