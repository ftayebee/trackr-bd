<?php

namespace App\Services\Runtime\Docker;

use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Thin wrapper over the `docker` CLI (no TCP daemon exposure needed).
 * Arguments are passed as an array, so nothing goes through a shell.
 */
class DockerCli
{
    public function __construct(private readonly string $binary = 'docker') {}

    /**
     * @param  list<string>  $args
     *
     * @throws DockerUnavailable when the daemon is not reachable
     * @throws RuntimeException on any other non-zero exit
     */
    public function run(array $args, int $timeout = 60): string
    {
        $result = Process::timeout($timeout)->run([$this->binary, ...$args]);

        if ($result->failed()) {
            $error = trim($result->errorOutput()) ?: trim($result->output());
            if (self::daemonDown($error)) {
                throw new DockerUnavailable('Docker is not reachable: '.Str::limit($error, 200));
            }
            throw new RuntimeException("docker {$args[0]} failed: ".Str::limit($error, 300));
        }

        return trim($result->output());
    }

    public function removeIfExists(string $name): void
    {
        try {
            $this->run(['rm', '-f', $name]);
        } catch (DockerUnavailable $e) {
            throw $e;
        } catch (RuntimeException $e) {
            if (! str_contains($e->getMessage(), 'No such container')) {
                throw $e;
            }
        }
    }

    public function ensureNetwork(string $name): void
    {
        try {
            $this->run(['network', 'inspect', $name]);
        } catch (DockerUnavailable $e) {
            throw $e;
        } catch (RuntimeException) {
            $this->run(['network', 'create', $name]);
        }
    }

    /** Host port that container port 8080 is published on, or null. */
    public function publishedPort(string $name): ?int
    {
        try {
            $out = $this->run(['port', $name, '8080/tcp']);
        } catch (DockerUnavailable $e) {
            throw $e;
        } catch (RuntimeException) {
            return null;
        }

        // "127.0.0.1:49153" (one line per binding; IPv6 lines look like "[::1]:49153")
        foreach (preg_split('/\R/', $out) as $line) {
            if (preg_match('/:(\d+)\s*$/', $line, $m)) {
                return (int) $m[1];
            }
        }

        return null;
    }

    /** @return array{status: string, restarts: int, oom: bool}|null  null when the container does not exist */
    public function state(string $name): ?array
    {
        try {
            $out = $this->run(['inspect', '--format', '{"status":"{{.State.Status}}","restarts":{{.RestartCount}},"oom":{{.State.OOMKilled}}}', $name]);
        } catch (DockerUnavailable $e) {
            throw $e;
        } catch (RuntimeException) {
            return null;
        }
        $state = json_decode($out, true);

        return is_array($state) ? $state : null;
    }

    /** Last lines of the container's output (stdout and stderr). Never throws. */
    public function logs(string $name, int $tail = 20): string
    {
        $result = Process::timeout(15)->run([$this->binary, 'logs', '--tail', (string) $tail, $name]);

        return trim($result->output()."\n".$result->errorOutput());
    }

    /**
     * Every container labelled by the platform.
     *
     * @return array<string, array{running: bool, container: string, role: string}> keyed by container name
     */
    public function list(): array
    {
        $out = $this->run(['ps', '-a', '--filter', 'label=trackr.role', '--format', '{{json .}}']);
        $list = [];
        foreach (preg_split('/\R/', $out) as $line) {
            $row = json_decode($line, true);
            if (! is_array($row)) {
                continue;
            }
            parse_str(str_replace(',', '&', $row['Labels'] ?? ''), $labels);
            $list[$row['Names']] = [
                'running' => ($row['State'] ?? '') === 'running',
                'container' => (string) ($labels['trackr_container'] ?? ''),
                'role' => (string) ($labels['trackr_role'] ?? ''),
            ];
        }

        return $list;
    }

    private static function daemonDown(string $error): bool
    {
        return Str::contains($error, [
            'failed to connect to the docker API',
            'Cannot connect to the Docker daemon',
            'error during connect',
            'The system cannot find the file specified',
        ], ignoreCase: true);
    }
}
