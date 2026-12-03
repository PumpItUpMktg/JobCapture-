<?php

namespace App\Console\Commands;

use App\Support\Database\LegacyMigrationAdopter;
use Illuminate\Console\Command;

/** Manual / dry-run entry point for {@see LegacyMigrationAdopter}, which also runs on its own before every `migrate`. */
class AdoptConsolidatedMigrationsCommand extends Command
{
    protected $signature = 'jobcapture:adopt-consolidated-migrations {--dry-run : Report what would change without writing}';

    protected $description = 'Record the consolidated create migrations as run on a database built from the legacy (pre-consolidation) migrations.';

    public function handle(LegacyMigrationAdopter $adopter): int
    {
        $result = $adopter->adopt((bool) $this->option('dry-run'));

        if ($result['status'] === 'refused') {
            $this->error($result['message']);

            return self::FAILURE;
        }

        $this->info($result['message']);

        return self::SUCCESS;
    }
}
