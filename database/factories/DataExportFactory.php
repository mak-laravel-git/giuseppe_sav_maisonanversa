<?php

namespace Database\Factories;

use App\Enums\DataExportStatus;
use App\Models\DataExport;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<DataExport> */
class DataExportFactory extends Factory
{
    public function definition(): array
    {
        return [
            'type' => DataExport::TYPE_CLUBS,
            'format' => DataExport::FORMAT_XLSX,
            'active_key' => null,
            'status' => DataExportStatus::Queued,
            'user_id' => User::factory(),
            'locale' => 'nl',
        ];
    }

    public function completed(): static
    {
        return $this->state(fn (): array => [
            'status' => DataExportStatus::Completed,
            'file_path' => 'exports/'.fake()->uuid().'.xlsx',
            'row_count' => 1,
            'finished_at' => now(),
            'expires_at' => now()->addDay(),
        ]);
    }
}
