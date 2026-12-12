<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('domains:check-due')->everyMinute()->withoutOverlapping();
Schedule::command('certificates:check')->daily()->withoutOverlapping();

// Docker runtime only: repair container status / ports and resync the gateway bus.
Schedule::command('containers:reconcile')->everyMinute()->withoutOverlapping()
    ->when(fn () => config('platform.provisioner') === 'docker');

Schedule::command('billing:expire-comps')->hourly()->withoutOverlapping();
Schedule::command('notifications:prune')->daily()->withoutOverlapping();
