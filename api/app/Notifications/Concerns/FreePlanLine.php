<?php

namespace App\Notifications\Concerns;

use App\Models\Plan;

trait FreePlanLine
{
    /** "N requests a month and N custom domain(s)", from the default (Free) plan. */
    protected function freeLimits(): string
    {
        $free = Plan::default();
        $domains = (int) $free->domain_limit;

        return number_format((int) $free->request_limit).' requests a month and '.$domains.' custom '.($domains === 1 ? 'domain' : 'domains');
    }
}
