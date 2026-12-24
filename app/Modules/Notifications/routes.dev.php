<?php

use App\Modules\Notifications\Contracts\SmsGateway;
use App\Modules\Notifications\Sms\FakeSmsGateway;
use Illuminate\Support\Facades\Route;

// LOCAL ONLY (see NotificationsServiceProvider::boot): read messages sent by the fake SMS driver.
Route::get('/_dev/sms', function (SmsGateway $gateway) {
    abort_unless($gateway instanceof FakeSmsGateway, 404);

    return view('dev.sms', ['messages' => $gateway->messages()]);
})->name('dev.sms');
