<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('usage:aggregate')->hourly()->withoutOverlapping();
Schedule::command('billing:run')->dailyAt('00:15')->withoutOverlapping();
