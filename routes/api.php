<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\BudgetController;
use App\Http\Controllers\Api\CategoryController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\FinancialReportController;
use App\Http\Controllers\Api\NotificationController;
use App\Http\Controllers\Api\SavingsDepositController;
use App\Http\Controllers\Api\SavingsGoalController;
use App\Http\Controllers\Api\SettingController;
use App\Http\Controllers\Api\SubcategoryController;
use App\Http\Controllers\Api\TransactionController;
use App\Http\Controllers\Api\UserController;
use App\Http\Controllers\Api\WalletController;
use App\Http\Controllers\Api\WishlistController;
use Illuminate\Support\Facades\Route;

Route::post('login', [AuthController::class, 'login'])->middleware('throttle:login');
Route::post('login-google', [AuthController::class, 'loginGoogle'])->middleware('throttle:login-google');
Route::post('register', [AuthController::class, 'register'])->middleware('throttle:register');
Route::post('verify-otp', [AuthController::class, 'verifyOtp'])->middleware('throttle:otp-verify');
Route::post('resend-otp', [AuthController::class, 'resendOtp'])->middleware('throttle:otp-resend');

Route::post('forgot-password', [AuthController::class, 'forgotPassword'])->middleware('throttle:forgot-password');
Route::post('reset-password', [AuthController::class, 'resetPassword'])->middleware('throttle:reset-password');

Route::middleware(['auth:api', 'throttle:api'])->group(function () {
    Route::post('refresh', [AuthController::class, 'refresh'])->middleware('throttle:sensitive-write');
    Route::post('logout', [AuthController::class, 'logout']);
    Route::get('me', [AuthController::class, 'me']);
    // Wallets
    Route::get('wallets', [WalletController::class, 'index'])
        ->name('wallets.index');
    Route::post('wallets', [WalletController::class, 'store'])
        ->middleware('throttle:sensitive-write')
        ->name('wallets.store');

    // User Profile
    Route::put('change-password', [UserController::class, 'changePassword'])->middleware('throttle:change-password');

    Route::prefix('users')->group(function () {
        Route::post('/token-device', [UserController::class, 'addTokenDevice']);
        Route::delete('/avatar', [UserController::class, 'deleteAvatar']);
    });
    Route::apiResource('users', UserController::class)->only(['update', 'destroy']);

    // Transactions
    Route::get('transactions', [TransactionController::class, 'index'])->name('transactions.index');
    Route::post('transactions', [TransactionController::class, 'store'])
        ->middleware('throttle:sensitive-write')
        ->name('transactions.store');
    Route::delete('/transactions/{id}', [TransactionController::class, 'destroy'])
        ->name('transactions.destroy');
    Route::put('/transactions/{id}', [TransactionController::class, 'update'])
        ->middleware('throttle:sensitive-write')
        ->name('transaction.update');
        
    // Wishlists
    Route::prefix('wishlists')->group(function () {
        Route::post('/{id}/archive', [WishlistController::class, 'archive']);
        Route::post('/{id}/unarchive', [WishlistController::class, 'unarchive']);
        Route::post('/{id}/move-to-savings', [WishlistController::class, 'moveToSavings'])
            ->middleware('throttle:sensitive-write');
        Route::post('/{id}/confirm-purchase', [WishlistController::class, 'confirmPurchase'])
            ->middleware('throttle:sensitive-write');
    });
    Route::apiResource('wishlists', WishlistController::class);

    // Dashboard
    Route::prefix('dashboard')->group(function () {
        Route::get('/', [DashboardController::class, 'index']);
        Route::get('/annual-expenses', [DashboardController::class, 'annualExpenses']);
    });

    // Budgets
    Route::prefix('budgets')->group(function () {
        Route::get('/', [BudgetController::class, 'index']);
        Route::post('/allocations', [BudgetController::class, 'storeAllocation']);
        Route::delete('/allocations/{id}', [BudgetController::class, 'destroyAllocation']);
        Route::get('/rollover/check', [BudgetController::class, 'checkRollover']);
        Route::get('/rollover/history', [BudgetController::class, 'rolloverHistory']);
        Route::post('/rollover', [BudgetController::class, 'processRollover'])
            ->middleware('throttle:sensitive-write');
    });

    // Savings
    Route::prefix('savings-goals')->group(function () {
        Route::get('/{savingsGoalId}/deposits', [SavingsDepositController::class, 'index']);
        Route::post('/{savingsGoalId}/deposits', [SavingsDepositController::class, 'store'])
            ->middleware('throttle:sensitive-write');
    });
    Route::apiResource('savings-goals', SavingsGoalController::class);

    // Notifications
    Route::prefix('notifications')->group(function () {
        Route::get('/', [NotificationController::class, 'index']);
        Route::get('/unread-count', [NotificationController::class, 'unreadCount']);
        Route::patch('/read-all', [NotificationController::class, 'markAllAsRead']);
        Route::patch('/{id}/read', [NotificationController::class, 'markAsRead']);
        Route::delete('/{id}', [NotificationController::class, 'destroy']);
    });

    // Categories
    Route::apiResource('categories', CategoryController::class)
        ->only(['index', 'store', 'update', 'destroy']);

    // Subcategories
    Route::prefix('categories/{category}/subcategories')->group(function () {
        Route::get('/', [SubcategoryController::class, 'index']);
        Route::post('/', [SubcategoryController::class, 'store']);
        Route::put('/{subcategory}', [SubcategoryController::class, 'update']);
        Route::delete('/{subcategory}', [SubcategoryController::class, 'destroy']);
    });

    Route::get('/financial-reports', [FinancialReportController::class, 'index']);
    Route::get('/financial-reports/export', [FinancialReportController::class, 'export'])
        ->middleware('throttle:export-report');

    // Settings
    Route::apiResource('settings', SettingController::class);
});
