<?php

use App\Models\User;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
 * Loads the demo accounts, buses, routes and trips only when the database has no users yet,
 * so it is safe to run on every deploy (railway/init-app.sh calls it when SEED_DEMO_DATA=true).
 */
Artisan::command('busina:seed-demo', function () {
    if (User::query()->exists()) {
        $this->info('Users already exist, so the demo data was not loaded again.');

        return;
    }

    $this->call('db:seed', ['--force' => true]);
    $this->info('Demo data loaded.');
})->purpose('Load the BUSina demo data into an empty database');
