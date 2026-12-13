<?php

namespace Tests\Unit;

use App\Support\Phone\BangladeshPhone;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class BangladeshPhoneTest extends TestCase
{
    /**
     * @return array<string, array{string, string}>
     */
    public static function validNumbers(): array
    {
        return [
            'local' => ['01712345678', '+8801712345678'],
            'with country code' => ['8801812345678', '+8801812345678'],
            'e164' => ['+8801912345678', '+8801912345678'],
            'spaces and dashes' => ['017-1234 5678', '+8801712345678'],
            'teletalk 013' => ['01312345678', '+8801312345678'],
        ];
    }

    #[DataProvider('validNumbers')]
    public function test_it_normalises_valid_mobile_numbers(string $input, string $expected): void
    {
        $this->assertSame($expected, BangladeshPhone::normalize($input));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function invalidNumbers(): array
    {
        return [
            'too short' => ['0171234567'],
            'too long' => ['017123456789'],
            'bad operator digit' => ['01212345678'],
            'landline' => ['029876543'],
            'letters' => ['01712abc678'],
            'other country' => ['+14155552671'],
            'empty' => [''],
        ];
    }

    #[DataProvider('invalidNumbers')]
    public function test_it_rejects_invalid_numbers(string $input): void
    {
        $this->assertNull(BangladeshPhone::normalize($input));
    }
}
