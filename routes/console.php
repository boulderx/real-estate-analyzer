<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('crawl:run sparkasse')->dailyAt('19:00');
Schedule::command('crawl:run immobilien_agentur_franken')->dailyAt('19:00');
Schedule::command('crawl:run infranken')->dailyAt('19:00');
