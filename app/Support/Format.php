<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Throwable;

/** Shows and reads dates, times and money using the settings in config/crm.php. */
class Format
{
    /** Formats an amount with Indian digit grouping, such as ₹12,50,000. */
    public static function money(int|float|string|null $amount): string
    {
        $rounded = number_format((float) $amount, 2, '.', '');
        $negative = str_starts_with($rounded, '-');
        [$whole, $paise] = explode('.', ltrim($rounded, '-'));

        $last = substr($whole, -3);
        $rest = substr($whole, 0, -3);
        if ($rest !== '') {
            $last = preg_replace('/\B(?=(\d{2})+$)/', ',', $rest).','.$last;
        }

        return ($negative ? '-' : '').config('crm.currency_symbol').$last.($paise === '00' ? '' : '.'.$paise);
    }

    /** A calendar date with no time of day. It is never shifted between time zones. */
    public static function date(?CarbonInterface $date): string
    {
        return $date?->format(config('crm.date_format')) ?? '';
    }

    /** The local calendar date of a moment stored in UTC. */
    public static function localDate(?CarbonInterface $moment, ?string $format = null): string
    {
        return $moment ? self::local($moment)->format($format ?? config('crm.date_format')) : '';
    }

    public static function dateTime(?CarbonInterface $moment): string
    {
        return $moment ? self::local($moment)->format(config('crm.datetime_format')) : '';
    }

    /** Value for a date and time field in a form. */
    public static function inputDateTime(?CarbonInterface $moment): string
    {
        return $moment ? self::local($moment)->format('Y-m-d H:i') : '';
    }

    public static function local(CarbonInterface $moment): CarbonImmutable
    {
        return $moment->toImmutable()->setTimezone(config('crm.timezone'));
    }

    /** The current local time. */
    public static function now(): CarbonImmutable
    {
        return CarbonImmutable::now(config('crm.timezone'));
    }

    /** Converts local date and time text from a form to UTC. */
    public static function parseLocal(?string $value): ?CarbonImmutable
    {
        if ($value === null || trim($value) === '') {
            return null;
        }

        return CarbonImmutable::parse($value, config('crm.timezone'))->utc();
    }

    /**
     * Reads a calendar date typed as DD/MM/YYYY, or as an Excel serial number.
     * Returns null when the text is not a real date.
     */
    public static function parseSheetDate(string $value): ?CarbonImmutable
    {
        $value = trim($value);

        // 1 January 1950 to 31 December 2099 as Excel day numbers.
        if (is_numeric($value) && $value >= 18264 && $value <= 73050) {
            return CarbonImmutable::create(1899, 12, 30)->addDays((int) $value);
        }

        if (preg_match('#^(\d{1,2})[/.\-](\d{1,2})[/.\-](\d{4}|\d{2})(?:\s+\d.*)?$#', $value, $m)) {
            [$day, $month, $year] = [(int) $m[1], (int) $m[2], (int) $m[3]];
            $year += $year < 100 ? 2000 : 0;
        } elseif (preg_match('#^(\d{4})-(\d{1,2})-(\d{1,2})(?:[T\s].*)?$#', $value, $m)) {
            [$year, $month, $day] = [(int) $m[1], (int) $m[2], (int) $m[3]];
        } else {
            return null;
        }

        try {
            return checkdate($month, $day, $year) ? CarbonImmutable::create($year, $month, $day) : null;
        } catch (Throwable) {
            return null;
        }
    }
}
