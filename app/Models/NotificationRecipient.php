<?php

namespace App\Models;

use App\Enums\NotificationEmailType;
use Database\Factories\NotificationRecipientFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * A team mailbox that receives notifications. These addresses are private: unlike
 * the Site settings emails they are never shown on the website.
 */
class NotificationRecipient extends Model
{
    /** @use HasFactory<NotificationRecipientFactory> */
    use HasFactory;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'email',
        'name',
        'types',
        'is_active',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'types' => 'array',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function receives(NotificationEmailType $type): bool
    {
        return in_array($type->value, $this->types ?? [], true);
    }
}
