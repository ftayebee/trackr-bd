<?php

namespace App\Services\Payments;

final readonly class Payer
{
    public function __construct(
        public string $name,
        public string $email,
        public ?string $phone,
        public string $country,
    ) {}
}
