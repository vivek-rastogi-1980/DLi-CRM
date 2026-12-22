<?php

namespace App\Enums;

/** Pipeline stages, in board order. */
enum DealStage: string
{
    case New = 'New';
    case Contacted = 'Contacted';
    case Qualified = 'Qualified';
    case ProposalSent = 'Proposal Sent';
    case Negotiation = 'Negotiation';
    case Won = 'Won';
    case Lost = 'Lost';

    public function isOpen(): bool
    {
        return ! in_array($this, [self::Won, self::Lost], true);
    }

    /** @return list<self> */
    public static function open(): array
    {
        return array_values(array_filter(self::cases(), fn (self $stage) => $stage->isOpen()));
    }

    /** @return list<self> */
    public static function closed(): array
    {
        return [self::Won, self::Lost];
    }

    public function slug(): string
    {
        return str($this->value)->slug()->toString();
    }
}
