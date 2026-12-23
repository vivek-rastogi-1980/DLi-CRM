<?php

namespace Tests\Unit;

use App\Support\PhoneNumber;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PhoneNumberTest extends TestCase
{
    #[DataProvider('numbers')]
    public function test_numbers_are_normalized(?string $input, ?string $expected): void
    {
        $this->assertSame($expected, PhoneNumber::normalize($input));
    }

    public static function numbers(): array
    {
        $same = '+919876543210';

        return [
            'plain' => ['9876543210', $same],
            'country code' => ['+91 98765 43210', $same],
            'country code without plus' => ['919876543210', $same],
            'leading zero' => ['09876543210', $same],
            'country code and zero' => ['+91 (0) 98765-43210', $same],
            'double zero prefix' => ['0091 98765 43210', $same],
            'dashes and dots' => ['98765-432.10', $same],
            'non-breaking spaces' => ["98765\u{00A0}43210", $same],
            'scientific notation' => ['9.876543210E+09', $same],
            'scientific, trailing zero dropped' => ['9.87654321E+9', $same],
            'two numbers' => ['9876543210 / 9123456780', $same],
            'Devanagari digits' => ['९८७६५४३२१०', $same],
            'landline' => ['022-2345 6789', '+912223456789'],
            'another country' => ['+971 50 123 4567', '+971501234567'],
            'digits lost by Excel' => ['9.87654E+09', null],
            'too short' => ['12345', null],
            'too long for India' => ['+91 98765 432101', null],
            'letters' => ['call me', null],
            'empty' => ['  ', null],
            'null' => [null, null],
        ];
    }

    public function test_it_knows_when_excel_dropped_digits(): void
    {
        $this->assertTrue(PhoneNumber::lostDigits('9.87654E+09'));
        $this->assertFalse(PhoneNumber::lostDigits('9.876543210E+09'));
        $this->assertFalse(PhoneNumber::lostDigits('9876543210'));
    }
}
