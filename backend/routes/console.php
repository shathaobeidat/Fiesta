<?php

use App\Services\Booking\BookingLifecycle;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
| Booking automation. Locally run: php artisan schedule:work
*/

Artisan::command('fiesta:expire-unpaid', function (BookingLifecycle $lifecycle) {
    $this->info($lifecycle->expireUnpaid().' unpaid booking(s) expired.');
})->purpose('Mark unpaid bookings whose payment page closed as expired');

Artisan::command('fiesta:complete-finished', function (BookingLifecycle $lifecycle) {
    $this->info($lifecycle->completeFinished().' booking(s) completed.');
})->purpose('Mark bookings as completed once their service time has ended');

Schedule::command('fiesta:expire-unpaid')->everyMinute()->withoutOverlapping();
Schedule::command('fiesta:complete-finished')->everyFiveMinutes()->withoutOverlapping();
