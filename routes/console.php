<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('quotations:expire')->hourly()->withoutOverlapping();
Schedule::command('customer-tracking:expire-verifications')->everyFiveMinutes()->withoutOverlapping();
