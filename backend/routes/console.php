<?php

use App\Services\NotificationService;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('notifications:send-reminders', function (NotificationService $notificationService) {
    $count = $notificationService->sendUpcomingReminders();

    $this->info("Sent {$count} reminder notification(s).");
})->purpose('Send reminder notifications for upcoming confirmed appointments');
