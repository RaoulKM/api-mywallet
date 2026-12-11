<?php

namespace App\Providers;

use App\Models\Refund;
use App\Models\SavingsTransaction;
use App\Models\Transfer;
use App\Models\User;
use App\Services\Sms\HttpSmsSender;
use App\Services\Sms\LogSmsSender;
use App\Services\Sms\SmsSender;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // SMS_ENABLED=true: real SMS through the HTTP gateway; false: written to the log only (default code).
        $this->app->bind(SmsSender::class, fn () => config('mywallet.sms.enabled') ? new HttpSmsSender : new LogSmsSender);
    }

    public function boot(): void
    {
        // MySQL / MariaDB in utf8mb4: keeps indexed strings under the index size limit (older servers, MyISAM)
        Schema::defaultStringLength(191);

        Relation::enforceMorphMap([
            'user' => User::class,
            'savings_transaction' => SavingsTransaction::class,
            'transfer' => Transfer::class,
            'refund' => Refund::class,
            'admin' => \App\Models\Admin::class,
            'savings_account' => \App\Models\SavingsAccount::class,
        ]);

        RateLimiter::for('otp', fn (Request $r) => [
            Limit::perMinute(3)->by('otp:'.$r->input('phone').$r->ip()),
            Limit::perHour(10)->by('otp-ip:'.$r->ip()),
        ]);
        RateLimiter::for('auth', fn (Request $r) => Limit::perMinute(10)->by($r->ip()));
    }
}
