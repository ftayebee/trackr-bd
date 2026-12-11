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
}
