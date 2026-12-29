<?php

use App\Console\Commands\PurgeExpiredTrashCommand;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command(PurgeExpiredTrashCommand::class)
    ->dailyAt('03:00')
    ->timezone('Asia/Tokyo');
