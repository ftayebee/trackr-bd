<?php

namespace Tests\Unit;

use App\Support\PhoneNumber;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class PhoneNumberTest extends TestCase
{
    /** @return array<string, array{0: string}> */
    public static function writtenForms(): array
    {
        return [
            'local' => ['01712345678'],
            'local with dash' => ['01712-345678'],
            'country code' => ['8801712345678'],
            'plus and spaces' => ['+880 1712 345678'],
            'brackets' => ['(+880) 1712-345678'],
        ];
    }

    #[DataProvider('writtenForms')]
    public function test_every_way_of_writing_a_bangladeshi_mobile_becomes_one_form(string $input): void
    {
        $this->assertSame('+8801712345678', PhoneNumber::normalize($input));
    }

    /** @return array<string, array{0: string}> */
    public static function notMobiles(): array
    {
        return [
            'too short' => ['017123'],
            'too long' => ['017123456789'],
            'another country' => ['+14155550100'],
            'not a mobile prefix' => ['01212345678'],
            'letters' => ['0171234567a'],
            'empty' => [''],
        ];
    }

    #[DataProvider('notMobiles')]
    public function test_anything_else_is_refused(string $input): void
    {
        $this->assertNull(PhoneNumber::normalize($input));
    }
}
