<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('harga-pangan:auto-copy')
    ->everyMinute()
    ->timezone('Asia/Jakarta')
    ->withoutOverlapping(15);

Schedule::command('panel-harga:auto-send')
    ->everyMinute()
    ->timezone('Asia/Jakarta')
    ->withoutOverlapping(30);

Schedule::command('panel-harga:sync-consumer')
    ->everyMinute()
    ->timezone('Asia/Jakarta')
    ->withoutOverlapping(15);

Schedule::command('silinda:sync-prices --scheduled')
    ->everyMinute()
    ->timezone('Asia/Jakarta')
    ->withoutOverlapping(15);

Schedule::command('panel-harga:sync-ciayumajakuning --scheduled')
    ->everyMinute()
    ->timezone('Asia/Jakarta')
    ->withoutOverlapping(15);

Schedule::command('producer-prices:sync-bapanas --scheduled')
    ->everyMinute()
    ->timezone('Asia/Jakarta')
    ->withoutOverlapping(15);
