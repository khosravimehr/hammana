<?php

namespace App\Modules\Wallet;

use App\Modules\Notifications\Notifications\MemberNotice;
use App\Modules\Wallet\Console\ReconcilePaymentsCommand;
use App\Modules\Wallet\Contracts\PaymentGateway;
use App\Modules\Wallet\Events\PaymentSucceeded;
use App\Modules\Wallet\Gateways\FakeGateway;
use App\Modules\Wallet\Gateways\ZarinpalGateway;
use App\Modules\Wallet\Http\Controllers\DevBankController;
use App\Modules\Wallet\Http\Controllers\PaymentCallbackController;
use App\Modules\Wallet\Livewire\WalletPage;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;
use RuntimeException;

class WalletServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(PaymentGateway::class, function ($app) {
            $driver = (string) config('zaryab.payments.driver');

            if ($driver === 'fake' && $app->environment('production')) {
                throw new RuntimeException('The fake payment gateway cannot be used in production. Set PAYMENT_DRIVER.');
            }

            return match ($driver) {
                'fake' => new FakeGateway,
                'zarinpal' => new ZarinpalGateway([
                    ...config('zaryab.payments.zarinpal'),
                    'merchant_id' => (string) (config('zaryab.payments.zarinpal.merchant_id') ?: throw new RuntimeException('ZARINPAL_MERCHANT_ID is not configured.')),
                ]),
                default => throw new RuntimeException("Unknown payment driver [{$driver}]."),
            };
        });
    }

    public function boot(): void
    {
        Livewire::component('wallet.page', WalletPage::class);

        Event::listen(PaymentSucceeded::class, function (PaymentSucceeded $event) {
            $event->payment->user->notify(new MemberNotice('payment', 'پرداخت '.fa_money($event->payment->amount_rial).' با موفقیت انجام شد و به کیف پول شما اضافه شد.', route('wallet')));
        });

        Route::middleware('web')->group(function () {
            Route::middleware(['auth', 'active', 'role:member'])->get('/wallet', WalletPage::class)->name('wallet');

            // Gateway return URL: identifies the payment only; verification decides the outcome.
            Route::get('/payments/callback/{gateway}', PaymentCallbackController::class)
                ->where('gateway', '[a-z]+')->middleware('throttle:60,1')->name('payments.callback');

            if ($this->app->environment(['local', 'testing']) && config('zaryab.payments.driver') === 'fake') {
                Route::get('/_dev/bank/{authority}', [DevBankController::class, 'show'])->name('dev.bank');
                Route::post('/_dev/bank/{authority}', [DevBankController::class, 'settle'])->name('dev.bank.settle');
            }
        });

        if ($this->app->runningInConsole()) {
            $this->commands([ReconcilePaymentsCommand::class]);
        }

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule) {
            $schedule->command('payments:reconcile')->everyTenMinutes()->withoutOverlapping()->onOneServer();
        });
    }
}
