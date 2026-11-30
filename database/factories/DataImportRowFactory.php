<?php

namespace Database\Factories;

use App\Enums\DataImportRowAction;
use App\Enums\DataImportRowResult;
use App\Models\DataImport;
use App\Models\DataImportRow;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<DataImportRow> */
class DataImportRowFactory extends Factory
{
    public function definition(): array
    {
        $name = 'Padel '.fake()->unique()->numberBetween(1, 99999);

        return [
            'data_import_id' => DataImport::factory(),
            'line_number' => fake()->unique()->numberBetween(2, 99999),
            'action' => DataImportRowAction::Create,
            'result' => DataImportRowResult::Pending,
            'record_id' => null,
            'payload' => ['name' => $name, 'city' => 'Gent', 'sports' => ['padel']],
            'meta' => null,
            'errors' => null,
        ];
    }
}
