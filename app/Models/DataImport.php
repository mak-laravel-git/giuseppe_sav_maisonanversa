<?php

namespace App\Models;

use App\Enums\DataImportStatus;
use Database\Factories\DataImportFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One uploaded spreadsheet and its progress. Only one import per type can be
 * open at a time: `active_key` is unique and cleared when the import ends.
 */
class DataImport extends Model
{
    /** @use HasFactory<DataImportFactory> */
    use HasFactory;

    public const TYPE_CLUBS = 'clubs';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'type',
        'active_key',
        'status',
        'user_id',
        'original_filename',
        'file_path',
        'total_rows',
        'actionable_rows',
        'processed_rows',
        'created_count',
        'updated_count',
        'unchanged_count',
        'error_count',
        'failed_count',
        'failure_reason',
        'meta',
        'heartbeat_at',
        'confirmed_at',
        'finished_at',
    ];

    /**
     * @var array<string, int>
     */
    protected $attributes = [
        'total_rows' => 0,
        'actionable_rows' => 0,
        'processed_rows' => 0,
        'created_count' => 0,
        'updated_count' => 0,
        'unchanged_count' => 0,
        'error_count' => 0,
        'failed_count' => 0,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => DataImportStatus::class,
            'meta' => 'array',
            'heartbeat_at' => 'datetime',
            'confirmed_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function rows(): HasMany
    {
        return $this->hasMany(DataImportRow::class);
    }

    /**
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    public function scopeOfType(Builder $query, string $type): Builder
    {
        return $query->where('type', $type);
    }

    /**
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->whereIn('status', DataImportStatus::active());
    }

    /**
     * Share of the rows to write that are done, from 0 to 100.
     */
    public function progressPercentage(): int
    {
        if ($this->status === DataImportStatus::Completed) {
            return 100;
        }

        return $this->actionable_rows === 0
            ? 0
            : (int) floor($this->processed_rows / $this->actionable_rows * 100);
    }
}
