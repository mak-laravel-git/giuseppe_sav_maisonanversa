<?php

namespace App\Enums;

enum InquiryType: string
{
    case Contact = 'contact';
    case Corner = 'corner';
    case Appointment = 'appointment';
    case Consult = 'consult';
    case Feedback = 'feedback';

    /**
     * @return list<self>
     */
    public static function contactKinds(): array
    {
        return [
            self::Appointment,
            self::Consult,
            self::Feedback,
        ];
    }

    /**
     * @return list<self>
     */
    public static function appointmentInbox(): array
    {
        return [
            self::Appointment,
            self::Consult,
        ];
    }

    /**
     * The "Write to us" messages have their own inbox ("Berichten").
     *
     * @return list<self>
     */
    public static function messagesInbox(): array
    {
        return [self::Contact];
    }

    public function isContactKind(): bool
    {
        return in_array($this, self::contactKinds(), true);
    }

    public function isAppointmentInbox(): bool
    {
        return in_array($this, self::appointmentInbox(), true);
    }

    public function subject(): string
    {
        return match ($this) {
            self::Appointment => 'Appointment request',
            self::Consult => 'Private consultation request',
            self::Feedback => 'Feedback',
            self::Corner => 'Club Corner partnership',
            self::Contact => 'Contact',
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Appointment => 'Appointment',
            self::Consult => 'Private consultation',
            self::Feedback => 'Feedback',
            self::Corner => 'Club Corner',
            self::Contact => 'Contact',
        };
    }

    public function confirmationSubject(): string
    {
        return match ($this) {
            self::Appointment => 'We have received your appointment request',
            self::Consult => 'We have received your consultation request',
            self::Feedback => 'Thank you for your feedback',
            self::Corner => 'We have received your request',
            self::Contact => 'We have received your message',
        };
    }
}
