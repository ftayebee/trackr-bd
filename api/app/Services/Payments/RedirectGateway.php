<?php

namespace App\Services\Payments;

use App\Models\GatewayPaymentAttempt;

/** A gateway that takes the customer to its own page for each payment and sends them back. */
interface RedirectGateway extends PaymentGateway
{
    /** Start a payment for the attempt's invoice; stores the gateway's id on the attempt and returns where to send the customer. */
    public function start(GatewayPaymentAttempt $attempt, Payer $payer, string $returnUrl): string;

    /** Ask the gateway, server to server, what happened to the attempt. $params are what came back with the customer. */
    public function verify(GatewayPaymentAttempt $attempt, array $params): VerifiedPayment;
}
