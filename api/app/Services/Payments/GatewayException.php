<?php

namespace App\Services\Payments;

/** A gateway refused or failed a call. The message is safe to show: it never holds a key. */
class GatewayException extends \RuntimeException {}
