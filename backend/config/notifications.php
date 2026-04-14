<?php

return [
    'mail_enabled' => (bool) env('NOTIFICATION_MAIL_ENABLED', true),
    'reminder_minutes_before' => (int) env('NOTIFICATION_REMINDER_MINUTES_BEFORE', 120),
    'reminder_window_minutes' => (int) env('NOTIFICATION_REMINDER_WINDOW_MINUTES', 30),
];
