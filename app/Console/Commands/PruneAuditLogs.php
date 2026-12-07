<?php

namespace App\Console\Commands;

use App\Models\AuditLog;
use Illuminate\Console\Command;

class PruneAuditLogs extends Command
{
    protected $signature = 'audit:prune {--dry-run : Report how many entries would be removed without removing them}';

    protected $description = 'Remove audit log entries older than their retention period (config/audit.php)';

    public function handle(): int
    {
        foreach (AuditLog::categories() as $category) {
            $days = (int) config("audit.retention_days.{$category}");

            if ($days <= 0) {
                $this->line("{$category}: kept forever");

                continue;
            }

            // Query-builder delete: bypasses the model's delete guard, which only protects against edits in the app
            $query = AuditLog::query()->where('category', $category)->where('created_at', '<', now()->subDays($days));
            $count = $this->option('dry-run') ? $query->count() : $query->toBase()->delete();

            $this->line(sprintf('%s: %s %d entries older than %d days', $category, $this->option('dry-run') ? 'would remove' : 'removed', $count, $days));
        }

        return self::SUCCESS;
    }
}
