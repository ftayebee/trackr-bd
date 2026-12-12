<?php

namespace App\Services\Billing;

class PaddleException extends \RuntimeException
{
    public function __construct(string $message, public readonly int $status = 0, public readonly ?string $errorCode = null)
    {
        parent::__construct($message);
    }
}
