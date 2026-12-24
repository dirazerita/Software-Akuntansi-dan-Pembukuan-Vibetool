<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('akuntansi:harian')->dailyAt('05:10')->withoutOverlapping();
Schedule::command('akuntansi:sambungan')->everyFiveMinutes()->withoutOverlapping(10);
Schedule::command('akuntansi:antrean')->everyMinute()->withoutOverlapping(5);
