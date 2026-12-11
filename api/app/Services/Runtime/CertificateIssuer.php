<?php

namespace App\Services\Runtime;

use App\Models\Domain;

interface CertificateIssuer
{
    /** Called once DNS is verified. Moves the domain to issuing / active / acme_failed. */
    public function issue(Domain $domain): void;

    public function isSimulated(): bool;
}
