<?php

use Illuminate\Support\Facades\Schedule;

/*
| Scheduled tasks (production: cron `* * * * * php artisan schedule:run`; locally `composer run dev`
| runs schedule:work). The Channex feed check (every 15 minutes) and nightly full sync come with M5.
*/

// Expired password-reset (60 min) and staff-invitation (72 h) tokens. Separate tables, so clearing
// one never touches the other.
Schedule::command('auth:clear-resets users')->hourly();
Schedule::command('auth:clear-resets invites')->daily();
