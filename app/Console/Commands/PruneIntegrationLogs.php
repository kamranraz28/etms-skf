<?php

namespace App\Console\Commands;

use App\Models\IntegrationLog;
use Illuminate\Console\Command;

class PruneIntegrationLogs extends Command
{
    protected $signature = 'sap:prune-logs {--days=90 : Keep logs newer than this many days}';

    protected $description = 'Delete SAP integration logs older than the retention period.';

    public function handle(): int
    {
        $days = max(1, (int) $this->option('days'));

        $deleted = IntegrationLog::where('created_at', '<', now()->subDays($days))->delete();

        $this->info("Deleted {$deleted} integration log(s) older than {$days} days.");

        return self::SUCCESS;
    }
}
