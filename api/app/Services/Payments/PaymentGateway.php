<?php

namespace App\Services\Payments;

interface PaymentGateway
{
    public function key(): string;

    public function label(): string;

    /** ISO currency the gateway charges in: USD or BDT. */
    public function currency(): string;

    /** 'auto' when the gateway renews by itself, 'invoice' when each period is paid by invoice. */
    public function renews(): string;

    /** @return list<string> .env names that still need a value */
    public function missingKeys(): array;

    public function sandbox(): bool;

    /** @return array{ok: bool, message: string} */
    public function testConnection(): array;
}
