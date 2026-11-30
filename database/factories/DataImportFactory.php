<?php

namespace Database\Factories;

use App\Enums\DataImportStatus;
use App\Models\DataImport;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<DataImport> */
class DataImportFactory extends Factory
{
    public function definition(): array
    {
        return [
            'type' => DataImport::TYPE_CLUBS,
            'active_key' => DataImport::TYPE_CLUBS,
            'status' => DataImportStatus::Ready,
            'user_id' => User::factory(),
            'original_filename' => 'clubs.csv',
            'file_path' => null,
            'heartbeat_at' => now(),
        ];
    }

    public function status(DataImportStatus $status): static
    {
        return $this->state(fn (): array => [
            'status' => $status,
            'active_key' => $status->isActive() ? DataImport::TYPE_CLUBS : null,
            'finished_at' => $status->isActive() ? null : now(),
        ]);
    }
}
