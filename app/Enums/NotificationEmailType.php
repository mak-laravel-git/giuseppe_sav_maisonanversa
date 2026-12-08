<?php

namespace App\Enums;

/**
 * The kinds of team notification a recipient can subscribe to.
 */
enum NotificationEmailType: string
{
    case Contact = 'contact';
    case Press = 'press';
    case Feedback = 'feedback';
    case ClubCorner = 'club_corner';
    case Orders = 'orders';
    case Returns = 'returns';

    /**
     * The English source label, used as the translation key.
     */
    public function label(): string
    {
        return match ($this) {
            self::Contact => 'Contact messages',
            self::Press => 'Press questions',
            self::Feedback => 'Feedback',
            self::ClubCorner => 'Club Corner requests',
            self::Orders => 'New orders',
            self::Returns => 'Returns',
        };
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(
            static fn (self $type): array => [
                'value' => $type->value,
                'label' => $type->label(),
            ],
            self::cases(),
        );
    }
}
