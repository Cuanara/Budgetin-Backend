<?php

namespace App\Providers;

use App\Repositories\AuthRepository;
use App\Repositories\BudgetRepository;
use App\Repositories\CategoryRepository;
use App\Repositories\WalletRepository;
use App\Repositories\DashboardRepository;
use App\Repositories\DatabaseBackupRepository;
use App\Repositories\EmailVerificationRepository;
use App\Repositories\FinancialReportRepository;
use App\Repositories\NotificationDeliveryAttemptRepository;
use App\Repositories\NotificationDeliveryRepository;
use App\Repositories\NotificationTriggerRepository;
use App\Repositories\SavingsDepositRepository;
use App\Repositories\SavingsGoalRepository;
use App\Repositories\SubcategoryRepository;
use App\Repositories\TransactionRepository;
use App\Repositories\UserDeviceTokenRepository;
use App\Repositories\UserRepository;
use App\Repositories\WishlistRepository;
use App\Repositories\SettingRepository;

use App\Repositories\Contracts\AuthRepositoryInterface;
use App\Repositories\Contracts\BudgetRepositoryInterface;
use App\Repositories\Contracts\CategoryRepositoryInterface;
use App\Repositories\Contracts\DashboardRepositoryInterface;
use App\Repositories\Contracts\DatabaseBackupRepositoryInterface;
use App\Repositories\Contracts\EmailVerificationRepositoryInterface;
use App\Repositories\Contracts\FinancialReportRepositoryInterface;
use App\Repositories\Contracts\NotificationDeliveryAttemptRepositoryInterface;
use App\Repositories\Contracts\NotificationDeliveryRepositoryInterface;
use App\Repositories\Contracts\NotificationTriggerRepositoryInterface;
use App\Repositories\Contracts\SavingsDepositRepositoryInterface;
use App\Repositories\Contracts\SavingsGoalRepositoryInterface;
use App\Repositories\Contracts\SubcategoryRepositoryInterface;
use App\Repositories\Contracts\TransactionRepositoryInterface;
use App\Repositories\Contracts\UserDeviceTokenRepositoryInterface;
use App\Repositories\Contracts\UserRepositoryInterface;
use App\Repositories\Contracts\WishlistRepositoryInterface;
use App\Repositories\Contracts\WalletRepositoryInterface;
use App\Repositories\Contracts\SettingRepositoryInterface;

use Illuminate\Support\ServiceProvider;

class RepositoryServiceProvider extends ServiceProvider
{
    /**
     * @var array<class-string, class-string>
     */
    public array $bindings = [
        AuthRepositoryInterface::class => AuthRepository::class,
        UserRepositoryInterface::class => UserRepository::class,
        TransactionRepositoryInterface::class => TransactionRepository::class,
        BudgetRepositoryInterface::class => BudgetRepository::class,
        SavingsGoalRepositoryInterface::class => SavingsGoalRepository::class,
        SavingsDepositRepositoryInterface::class => SavingsDepositRepository::class,
        EmailVerificationRepositoryInterface::class => EmailVerificationRepository::class,
        DashboardRepositoryInterface::class => DashboardRepository::class,
        WishlistRepositoryInterface::class => WishlistRepository::class,
        CategoryRepositoryInterface::class => CategoryRepository::class,
        WalletRepositoryInterface::class => WalletRepository::class,
        SettingRepositoryInterface::class => SettingRepository::class,
        SubcategoryRepositoryInterface::class => SubcategoryRepository::class,
        DatabaseBackupRepositoryInterface::class => DatabaseBackupRepository::class,
        FinancialReportRepositoryInterface::class => FinancialReportRepository::class,
        NotificationDeliveryRepositoryInterface::class => NotificationDeliveryRepository::class,
        NotificationDeliveryAttemptRepositoryInterface::class => NotificationDeliveryAttemptRepository::class,
        UserDeviceTokenRepositoryInterface::class => UserDeviceTokenRepository::class,
        NotificationTriggerRepositoryInterface::class => NotificationTriggerRepository::class,
    ];
}
