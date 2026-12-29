<?php

use App\Services\Billing\PaddleClient;
use Illuminate\Support\Facades\Schedule;

Schedule::command('domains:check-due')->everyMinute()->withoutOverlapping();
// An active domain whose DNS record was removed: noticed within about two hours (two failed checks in a row).
Schedule::command('domains:recheck-active')->hourly()->withoutOverlapping();
Schedule::command('certificates:check')->daily()->withoutOverlapping();

// Docker runtime only: repair container status / ports and resync the gateway bus.
Schedule::command('containers:reconcile')->everyMinute()->withoutOverlapping()
    ->when(fn () => config('platform.provisioner') === 'docker');
// Docker runtime only: start preview servers that are missing, failed or stopped (e.g. after a reboot).
Schedule::command('containers:ensure-preview')->everyTenMinutes()->withoutOverlapping()
    ->when(fn () => config('platform.provisioner') === 'docker');

Schedule::command('billing:expire-comps')->hourly()->withoutOverlapping();
Schedule::command('plans:notify-ending')->hourly()->withoutOverlapping();
Schedule::command('notifications:prune')->daily()->withoutOverlapping();
Schedule::command('payments:renew')->hourly()->withoutOverlapping();
Schedule::command('billing:apply-scheduled')->everyFifteenMinutes()->withoutOverlapping();
Schedule::command('billing:sync')->dailyAt('03:30')->withoutOverlapping()
    ->when(fn () => PaddleClient::configured());
Schedule::command('billing:bdt-rate')->everySixHours()->withoutOverlapping();
Schedule::command('mail:check')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('usage:rollup')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('domains:enforce-limits')->hourly()->withoutOverlapping();
// Follow-up emails and SMS. Does nothing until switched on in Admin → Settings → Follow-ups.
Schedule::command('followups:run')->hourly()->withoutOverlapping();
