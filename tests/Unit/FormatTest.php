<?php

namespace Tests\Unit;

use App\Support\Format;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class FormatTest extends TestCase
{
    #[DataProvider('amounts')]
    public function test_money_uses_indian_digit_grouping(mixed $amount, string $expected): void
    {
        $this->assertSame($expected, Format::money($amount));
    }

    public static function amounts(): array
    {
        return [
            [0, '₹0'], [999, '₹999'], [1000, '₹1,000'], [100000, '₹1,00,000'],
            ['1250000.00', '₹12,50,000'], [123456789, '₹12,34,56,789'],
            ['1234.5', '₹1,234.50'], [-250000, '-₹2,50,000'], [null, '₹0'],
        ];
    }

    public function test_times_are_stored_in_utc_and_shown_in_indian_time(): void
    {
        $utc = Format::parseLocal('2026-12-25 01:30');

        $this->assertSame('2026-12-24 20:00', $utc->format('Y-m-d H:i'));
        $this->assertSame('25/12/2026, 1:30 AM', Format::dateTime($utc));
        $this->assertSame('25/12/2026', Format::localDate($utc));
    }

    #[DataProvider('sheetDates')]
    public function test_dates_from_spreadsheets(string $text, ?string $expected): void
    {
        $this->assertSame($expected, Format::parseSheetDate($text)?->format('Y-m-d'));
    }

    public static function sheetDates(): array
    {
        return [
            'day first' => ['03/04/2026', '2026-04-03'],
            'one digit' => ['3/4/2026', '2026-04-03'],
            'dashes' => ['25-12-2026', '2026-12-25'],
            'short year' => ['25/12/26', '2026-12-25'],
            'Excel serial number' => ['46381', '2026-12-25'],
            'serial with time' => ['46381.5', '2026-12-25'],
            'ISO' => ['2026-12-25', '2026-12-25'],
            'month first is not accepted' => ['12/25/2026', null],
            'impossible day' => ['31/02/2026', null],
            'text' => ['next week', null],
        ];
    }

    public function test_calendar_dates_do_not_shift(): void
    {
        $this->assertSame('01/01/2027', Format::date(CarbonImmutable::parse('2027-01-01')));
    }
}
