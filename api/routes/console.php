<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('domains:check-due')->everyMinute()->withoutOverlapping();
