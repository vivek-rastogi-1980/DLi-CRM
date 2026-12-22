<?php

namespace App\Support;

/** Turns phone numbers typed in different ways into one form, such as +919876543210. */
class PhoneNumber
{
    /** Returns the number with its country code, or null when it is not a usable phone number. */
    public static function normalize(?string $input): ?string
    {
        $value = trim(self::latinDigits((string) $input));
        if ($value === '') {
            return null;
        }

        // Keep the first number when a cell holds several.
        $value = trim(preg_split('#[,;/|\r\n]#', $value)[0]);

        $value = self::expandScientific($value);
        if ($value === null || preg_match('/[^\d+\s().\-\x{00A0}\x{2010}-\x{2015}\x{200B}-\x{200E}\x{202A}-\x{202E}]/u', $value)) {
            return null;
        }

        $digits = preg_replace('/\D/', '', $value);
        $international = str_starts_with(preg_replace('/^[^\d+]+/u', '', $value), '+');
        if (! $international && str_starts_with($digits, '00')) {
            $international = true;
            $digits = substr($digits, 2);
        }

        $country = config('crm.phone_country_code');
        $length = config('crm.phone_national_length');

        if (! $international) {
            $national = ltrim($digits, '0');
            if (strlen($national) === $length) {
                return '+'.$country.$national;
            }
            $digits = $national;
        }

        if (str_starts_with($digits, $country)) {
            // Numbers are sometimes written with both the country code and the leading 0.
            $national = ltrim(substr($digits, strlen($country)), '0');
            if (strlen($national) === $length) {
                return '+'.$country.$national;
            }
            if ($international) {
                return null;
            }
        }

        $shortest = $international ? 8 : $length + 1;

        return strlen($digits) >= $shortest && strlen($digits) <= 15 && $digits[0] !== '0'
            ? '+'.$digits
            : null;
    }

    /** True for text such as 9.87E+09, where Excel has already dropped some of the digits. */
    public static function lostDigits(?string $input): bool
    {
        $value = trim((string) $input);

        return preg_match('/^\d(\.\d+)?E\+?\d+$/i', $value) === 1 && self::expandScientific($value) === null;
    }

    /** Converts 9.876543210E+09 to 9876543210. Returns null if digits are missing. */
    private static function expandScientific(string $value): ?string
    {
        if (! preg_match('/^(\d)(?:\.(\d+))?E\+?(\d{1,2})$/i', $value, $m)) {
            return $value;
        }

        $decimals = $m[2] ?? '';
        $exponent = (int) $m[3];

        // A trailing 0 is not shown in scientific notation, so allow one missing digit.
        if (strlen($decimals) < $exponent - 1 || strlen(rtrim($decimals, '0')) > $exponent) {
            return null;
        }

        return $m[1].substr(str_pad($decimals, $exponent, '0'), 0, $exponent);
    }

    private static function latinDigits(string $value): string
    {
        return strtr($value, array_combine(
            ['०', '१', '२', '३', '४', '५', '६', '७', '८', '९'],
            ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9'],
        ));
    }
}
