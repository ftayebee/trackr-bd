<?php

namespace App\Enums;

enum ContainerStatus: string
{
    case AwaitingConfig = 'awaiting_config';
    case Provisioning = 'provisioning';
    case Running = 'running';
    case Paused = 'paused';
    case Disabled = 'disabled';
    case Error = 'error';

    /** Taken down on purpose: only a resume may start it again. */
    public function isStopped(): bool
    {
        return in_array($this, [self::Paused, self::Disabled], true);
    }
}
