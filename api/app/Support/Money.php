<?php

namespace App\Support;

class Money
{
    /** 250000, 'BDT' => "BDT 2,500.00"; 2500, 'USD' => "$25.00". */
    public static function format(int $minor, string $currency): string
    {
        $amount = number_format($minor / 100, 2);

        return $currency === 'USD' ? "\${$amount}" : "{$currency} {$amount}";
    }
}
