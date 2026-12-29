<?php

namespace App\Services\FollowUps;

use Carbon\CarbonInterface;

/** One follow-up message: who qualifies for it at this moment. Asked every hour; it never sends anything. */
interface FollowUpRule
{
    /** @return iterable<Due> */
    public function due(CarbonInterface $now): iterable;
}
