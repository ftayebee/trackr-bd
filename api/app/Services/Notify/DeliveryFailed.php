<?php

namespace App\Services\Notify;

class DeliveryFailed extends \RuntimeException
{
    public function __construct(string $message, public readonly ?int $responseCode = null)
    {
        parent::__construct($message);
    }
}
