<?php

namespace App\Services\Payments;

/** What a gateway confirmed about a payment. status is paid, failed, canceled or pending. */
final readonly class VerifiedPayment
{
    public function __construct(
        public string $status,
        public ?int $amountMinor,
        public ?string $currency,
        public ?string $reference,
        public array $raw,
        public ?string $reason = null,
    ) {}

    public static function failed(string $reason, array $raw = []): self
    {
        return new self('failed', null, null, null, $raw, $reason);
    }

    public static function canceled(array $raw = []): self
    {
        return new self('canceled', null, null, null, $raw, 'canceled');
    }

    /** Major units as a gateway reports them ("500.00", 500.5) to minor units. */
    public static function minor(mixed $major): ?int
    {
        return is_numeric($major) ? (int) round(((float) $major) * 100) : null;
    }
}
