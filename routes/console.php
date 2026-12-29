<?php

use Illuminate\Support\Facades\Schedule;

// Jalankan `php artisan schedule:work` (dev) atau cron `* * * * * php artisan schedule:run` (server).
Schedule::command('eoip:run-daily')->dailyAt('06:00')->withoutOverlapping();
Schedule::command('eoip:run-monthly --month='.now()->subMonthNoOverflow()->format('Y-m'))->monthlyOn(1, '06:30')->withoutOverlapping();
