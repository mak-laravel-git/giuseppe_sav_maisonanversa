<?php

namespace App\Console\Commands\Export;

use App\Services\Export\DataExportManager;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('exports:prune')]
#[Description('End stalled exports and delete export files past their time')]
class PruneDataExportsCommand extends Command
{
    public function handle(DataExportManager $manager): int
    {
        $released = $manager->releaseStale();
        $expired = $manager->prune();

        $this->info("Released {$released} stalled exports, deleted {$expired} expired files.");

        return self::SUCCESS;
    }
}
