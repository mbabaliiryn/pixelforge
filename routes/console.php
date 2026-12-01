<?php

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Schedule::command('pixelforge:reconcile')->everyMinute()->withoutOverlapping();

Artisan::command('about:assessment', function () {
    $this->comment('PromptEdit Pixelforge assessment application.');
})->purpose('Display the app identity');
