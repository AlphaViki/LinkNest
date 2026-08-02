<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('app:expire-otps')->everyFifteenMinutes();
Schedule::command('app:expire-device-trusts')->dailyAt('04:00');
Schedule::command('app:expire-invites')->hourly();
Schedule::command('app:expire-chat-requests')->dailyAt('03:00');
Schedule::command('app:notify-media-expiring')->dailyAt('08:00');
Schedule::command('app:expire-old-media')->dailyAt('02:00');
Schedule::command('app:clean-orphan-media')->weekly()->sundays()->at('01:00');
