<?php

namespace App\Enums;

enum ContainerMoveStatus: string
{
    case Queued = 'queued';
    case Checking = 'checking';
    case Switching = 'switching';
    /** The container is in its new region; at least one custom domain still needs its new DNS record. */
    case AwaitingDns = 'awaiting_dns';
    case Completed = 'completed';
    case Failed = 'failed';

    /** The job is still working on it, so nothing else may change the container. */
    public function isWorking(): bool
    {
        return in_array($this, self::working(), true);
    }

    /** @return list<self> */
    public static function working(): array
    {
        return [self::Queued, self::Checking, self::Switching];
    }
}
