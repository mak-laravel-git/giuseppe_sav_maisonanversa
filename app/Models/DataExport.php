<?php

namespace App\Models;

use App\Enums\DataExportStatus;
use Database\Factories\DataExportFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One spreadsheet made by the queue for one person. The file holds contact
 * details, so it is only kept until `expires_at`.
 */
class DataExport extends Model
{
    /** @use HasFactory<DataExportFactory> */
    use HasFactory;

    public const TYPE_CLUBS = 'clubs';

    public const FORMAT_XLSX = 'xlsx';

    public const FORMAT_CSV = 'csv';

    public const FORMATS = [self::FORMAT_XLSX, self::FORMAT_CSV];

    /**
     * @var list<string>
     */
    protected $fillable = [
        'type',
        'format',
        'active_key',
        'status',
        'user_id',
        'locale',
        'file_path',
        'row_count',
        'finished_at',
        'expires_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => DataExportStatus::class,
            'row_count' => 'integer',
            'finished_at' => 'datetime',
            'expires_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    public function scopeOfType(Builder $query, string $type): Builder
    {
        return $query->where('type', $type);
    }

    public function isDownloadable(): bool
    {
        return $this->status === DataExportStatus::Completed
            && $this->file_path !== null
            && $this->expires_at?->isFuture() === true;
    }

    public function downloadName(): string
    {
        return "maison-anversa-{$this->type}-{$this->created_at->format('Y-m-d')}.{$this->format}";
    }
}
