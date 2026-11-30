<?php

namespace App\Models;

use App\Enums\DataImportRowAction;
use App\Enums\DataImportRowResult;
use Database\Factories\DataImportRowFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One line of an import file: the cleaned values, what the preview decided and
 * what happened when it ran.
 */
class DataImportRow extends Model
{
    /** @use HasFactory<DataImportRowFactory> */
    use HasFactory;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'data_import_id',
        'line_number',
        'action',
        'result',
        'record_id',
        'payload',
        'meta',
        'errors',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'action' => DataImportRowAction::class,
            'result' => DataImportRowResult::class,
            'line_number' => 'integer',
            'record_id' => 'integer',
            'payload' => 'array',
            'meta' => 'array',
            'errors' => 'array',
        ];
    }

    public function dataImport(): BelongsTo
    {
        return $this->belongsTo(DataImport::class);
    }
}
