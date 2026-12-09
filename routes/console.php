<?php

use App\Support\ReportTemporaryFiles;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('reports:clean-temporary', function () {
    $result = ReportTemporaryFiles::cleanup();
    $this->info('Limpeza de temporários: '.$result['removed'].' removidos; '.$result['preserved'].' preservados; '.$result['failed'].' falhas.');

    return $result['failed'] ? 1 : 0;
})->purpose('Remove expired private report workspaces');

Schedule::command('reports:clean-temporary')->everyTenMinutes();
Schedule::command('notifications:dispatch')->everyMinute();
Schedule::command('notifications:scan')->hourly();
Schedule::command('emails:dispatch')->everyMinute();
Schedule::command('emails:scan-overdue')->hourly();
