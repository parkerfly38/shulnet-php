<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('banners:send-push-notifications')
    ->everyFifteenMinutes()
    ->withoutOverlapping()
    ->runInBackground();

Schedule::command('membership:generate-dues')
    ->daily()
    ->at('01:00')
    ->withoutOverlapping()
    ->runInBackground();

// Morning, so reminders arrive at a reasonable hour.
Schedule::command('honors:send-reminders')
    ->daily()
    ->at('08:00')
    ->withoutOverlapping();

Schedule::command('ai:prune-conversations --days=30')
    ->daily()
    ->at('02:00')
    ->withoutOverlapping();

// Audit log retention (see config/audit.php)
Schedule::command('audit:prune')
    ->daily()
    ->at('03:00')
    ->withoutOverlapping();

// Bank (ACH) payments: settle Authorize.Net eChecks, catch returns, and back up Stripe's webhook.
Schedule::command('payments:reconcile-bank')
    ->hourly()
    ->withoutOverlapping();

// Autopay: after dues are generated, and late enough that receipts arrive in the morning.
Schedule::command('autopay:charge')
    ->daily()
    ->at('12:00')
    ->withoutOverlapping();

// Invoice reminders: after autopay, so nobody is asked to pay what was just charged.
Schedule::command('invoices:send-reminders')
    ->daily()
    ->at('13:00')
    ->withoutOverlapping();

// Yahrzeit reminders to mourners.
Schedule::command('yahrzeits:send-reminders')
    ->daily()
    ->at('13:00')
    ->withoutOverlapping();

// Statements left over from a big batch.
Schedule::command('statements:send')
    ->everyMinute()
    ->withoutOverlapping();

// Text messages. Every minute, since they are often about something today.
Schedule::command('sms:send')
    ->everyMinute()
    ->withoutOverlapping(10);

// Service times: after midnight in the Americas, so each day's run adds one more day.
Schedule::command('services:generate')
    ->daily()
    ->at('09:00')
    ->withoutOverlapping();

// Weekly service schedule: hourly, since the office picks the day and hour in its own time zone.
Schedule::command('services:email-schedule')
    ->hourly()
    ->withoutOverlapping();

// Sign-up sheet reminders to members who took a slot.
Schedule::command('signups:send-reminders')
    ->daily()
    ->at('13:00')
    ->withoutOverlapping();
