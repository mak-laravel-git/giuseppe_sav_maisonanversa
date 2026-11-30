<?php

namespace App\Console\Commands\Import;

use App\Services\Import\DataImportManager;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('imports:release-stale')]
#[Description('End abandoned or stalled imports and delete old import rows')]
class ReleaseStaleImportsCommand extends Command
{
    public function handle(DataImportManager $manager): int
    {
        $released = $manager->releaseStale();
        $manager->prune();

        $this->info("Released {$released} stale imports.");

        return self::SUCCESS;
    }
}
