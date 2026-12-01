<?php

namespace App\Console\Commands\Maintenance;

use App\Exceptions\ActivityDataClearException;
use App\Services\ActivityData\ActivityDataClearExecutor;
use App\Services\ActivityData\ActivityDataClearPlan;
use App\Services\ActivityData\ActivityDataClearPlanner;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

#[Signature('maison:clear-activity-data {--execute : Apply the changes (default is a dry run)} {--plan= : Plan code printed by the dry run, required with --execute}')]
#[Description('Delete all community content, notifications, appointment and feedback requests and Heritage Letter signups')]
class ClearActivityDataCommand extends Command
{
    private const CONFIRMATION = 'DELETE';

    public function handle(ActivityDataClearPlanner $planner, ActivityDataClearExecutor $executor): int
    {
        $plan = $planner->build();

        $this->report($plan);

        if (! $this->option('execute')) {
            $this->newLine();
            $this->info('DRY RUN: nothing was changed.');
            $this->line("To apply exactly this plan: php artisan maison:clear-activity-data --execute --plan={$plan->code()}");

            return self::SUCCESS;
        }

        if ($plan->isEmpty()) {
            $this->info('Nothing to delete.');

            return self::SUCCESS;
        }

        if ($this->option('plan') !== $plan->code()) {
            $this->error($this->option('plan') === null
                ? 'Add --plan=<code> from a dry run you have reviewed. Nothing was changed.'
                : 'The plan code does not match the current data. Run the dry run again and review it. Nothing was changed.');

            return self::FAILURE;
        }

        if (! app()->isDownForMaintenance()) {
            $this->warn('The site is NOT in maintenance mode. Running "php artisan down" first is strongly advised.');
        }

        $database = DB::connection()->getDatabaseName();
        $answer = $this->ask("This permanently deletes the data listed above from database \"{$database}\". Type ".self::CONFIRMATION.' to continue');

        if ($answer !== self::CONFIRMATION) {
            $this->info('Aborted. Nothing was changed.');

            return self::FAILURE;
        }

        try {
            $result = $executor->execute($plan->code());
        } catch (ActivityDataClearException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->newLine();
        $this->info("Done. Deleted {$result['plan']->totalRows()} row(s).");
        $this->line('Backup of the deleted rows and uploaded files: '.storage_path('app/private/'.$result['backup']));
        $this->line('It holds personal data. Copy it somewhere safe, then delete it when no longer needed.');

        foreach ($result['problems'] as $problem) {
            $this->warn($problem);
        }

        return self::SUCCESS;
    }

    private function report(ActivityDataClearPlan $plan): void
    {
        $connection = DB::connection();

        $this->line('Environment: '.app()->environment());
        $this->line("Database: {$connection->getName()} / {$connection->getDatabaseName()}");
        $this->line('Site: '.config('app.url'));

        $rows = [];

        foreach (ActivityDataClearPlanner::TARGET_TABLES as $table => $group) {
            $rows[] = [$group, $table, count($plan->rows[$table])];
        }

        $this->section("Rows to DELETE ({$plan->totalRows()})", ['Group', 'Table', 'Rows'], $rows);
        $this->line('translations and inquiries lose only the rows counted here.');

        $this->section('Requests by type', ['Type', 'Action', 'Rows'], $plan->inquiryTypes);
        $this->section('Heritage Letter signups to DELETE', ['Source', 'Status', 'Rows'], $plan->subscribers);

        $this->section(
            'Uploaded files to back up and DELETE ('.count($plan->uploads).')',
            ['Path'],
            array_map(fn (string $path): array => [$path], $plan->uploads),
        );
        $this->line('The chat and match card folders of the deleted sessions are removed too.');

        $kept = [];

        foreach (array_filter($plan->kept) as $table => $count) {
            $kept[] = [$table, $count];
        }

        $this->section('KEPT (not changed)', ['Table', 'Rows'], $kept);
        $this->line('Clubs, accounts, orders, content pages, Club Corner requests and Brevo are not changed.');

        $warnings = $plan->warnings;

        foreach ($plan->skippedUploads as $path) {
            $warnings[] = "Stored file path \"{$path}\" is outside its upload folder. The file is NOT deleted.";
        }

        if ($warnings !== []) {
            $this->newLine();
            $this->warn('WARNINGS');

            foreach ($warnings as $warning) {
                $this->warn(" - {$warning}");
            }
        }

        $this->newLine();
        $this->line("Plan code: {$plan->code()}");
    }

    /**
     * @param  list<string>  $headers
     * @param  list<array<int|string, mixed>>  $rows
     */
    private function section(string $title, array $headers, array $rows): void
    {
        $this->newLine();
        $this->info($title);

        if ($rows === []) {
            $this->line('  none');

            return;
        }

        $this->table($headers, array_map(array_values(...), $rows));
    }
}
