<?php

namespace App\Enums;

enum ActivityType: string
{
    case Call = 'Call';
    case Meeting = 'Meeting';
    case Email = 'Email';
    case WhatsApp = 'WhatsApp';
    case Note = 'Note';

    public function icon(): string
    {
        return match ($this) {
            self::Call => 'telephone',
            self::Meeting => 'people',
            self::Email => 'envelope',
            self::WhatsApp => 'whatsapp',
            self::Note => 'journal-text',
        };
    }
}
