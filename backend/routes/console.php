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

Artisan::command('fiesta:expire-checkouts', function (BookingLifecycle $lifecycle) {
    $this->info($lifecycle->expireAbandonedCheckouts().' payment page(s) closed.');
})->purpose('Close payment pages left open past their expiry (the bag keeps its lines)');

Artisan::command('fiesta:deliver-finished', function (BookingLifecycle $lifecycle) {
    $this->info($lifecycle->deliverFinished().' booking(s) marked as delivered.');
})->purpose('Mark bookings as delivered once their service time has ended (if the provider has not)');

Schedule::command('fiesta:expire-checkouts')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('fiesta:deliver-finished')->everyFiveMinutes()->withoutOverlapping();
