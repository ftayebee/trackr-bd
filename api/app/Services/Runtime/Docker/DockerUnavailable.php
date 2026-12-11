<?php

namespace App\Services\Runtime\Docker;

use RuntimeException;

/** The Docker daemon cannot be reached (Docker Desktop stopped, socket missing). */
class DockerUnavailable extends RuntimeException {}
