<?php

use Illuminate\Support\Facades\Schedule;

// Keep the integration audit table bounded. Requires the Laravel scheduler
// (cron: * * * * * php /var/www/etms/artisan schedule:run) on the server.
Schedule::command('sap:prune-logs --days=90')->dailyAt('02:30');
