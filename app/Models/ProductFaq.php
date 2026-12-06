<?php

namespace App\Models;

use App\Models\Concerns\TranslatesWithDeepL;
use Database\Factories\ProductFaqFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProductFaq extends Model
{
    /** @use HasFactory<ProductFaqFactory> */
    use HasFactory, TranslatesWithDeepL;

    /**
     * @var list<string>
     */
    protected array $translatable = [
        'question',
        'answer',
    ];

    /**
     * @var list<string>
     */
    protected $fillable = [
        'product_id',
        'question',
        'answer',
        'sort_order',
        'source_locales',
        'is_published',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'source_locales' => 'array',
            'sort_order' => 'integer',
            'is_published' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /**
     * @param  Builder<ProductFaq>  $query
     * @return Builder<ProductFaq>
     */
    public function scopePublished(Builder $query): Builder
    {
        return $query
            ->where('is_published', true)
            ->orderBy('sort_order')
            ->orderBy('id');
    }

    /**
     * Only the changed columns are translated, and only into the languages
     * other than the column's own source language.
     */
    public function translatesOnlyChangedColumns(): bool
    {
        return true;
    }

    /**
     * Each text column remembers the language it was written in, so the other
     * languages are translated from it.
     */
    public function usesPerColumnSourceLocale(): bool
    {
        return true;
    }

    /**
     * @return array{id: int, question: string, answer: string}
     */
    public function toPageShare(?string $locale = null): array
    {
        return [
            'id' => $this->id,
            'question' => $this->translated('question', $locale),
            'answer' => $this->translated('answer', $locale),
        ];
    }
}
