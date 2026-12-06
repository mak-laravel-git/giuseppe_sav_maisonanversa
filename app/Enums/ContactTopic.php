<?php

namespace App\Enums;

/**
 * The subject a visitor picks in the "Write to us" contact form.
 */
enum ContactTopic: string
{
    case Heritage = 'heritage';
    case Order = 'order';
    case Care = 'care';
    case ClubCorner = 'club_corner';
    case Press = 'press';
    case Other = 'other';

    /**
     * The English source label, used as the translation key everywhere.
     */
    public function label(): string
    {
        return match ($this) {
            self::Heritage => 'Heritage Nº 001',
            self::Order => 'My order',
            self::Care => 'Care & warranty',
            self::ClubCorner => 'Club Corner',
            self::Press => 'Press',
            self::Other => 'Something else',
        };
    }

    /**
     * Press questions go to the press mailbox, everything else to the main one.
     */
    public function isPress(): bool
    {
        return $this === self::Press;
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(
            static fn (self $topic): array => [
                'value' => $topic->value,
                'label' => $topic->label(),
            ],
            self::cases(),
        );
    }
}
