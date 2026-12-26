<?php

namespace Tests\Support;

use Closure;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Process;

/**
 * Stands in for the docker CLI. Records every command as an argument array and
 * answers like Docker would for the subset the provisioner and reconciler use.
 */
class FakeDocker
{
    /** @var list<list<string>> */
    public array $commands = [];

    /** Env-file contents captured at the moment `docker run` was called. */
    public ?string $envFileContents = null;

    public ?string $envFilePath = null;

    /** name => ['running' => bool, 'port' => ?int, 'restarts' => int, 'container' => string, 'oom' => bool] */
    public array $containers = [];

    /** Host ports some other program holds: `docker run` on them fails like Docker does. */
    public array $takenPorts = [];

    /** Called inside `docker port` (e.g. to change the container's status mid-reconcile). */
    public ?Closure $onPort = null;

    public bool $daemonDown = false;

    public string $logs = '';

    /** Called inside `docker run` (e.g. to change the config mid-provision). */
    public ?Closure $onRun = null;

    /** Container names whose `docker run` fails (e.g. a preview server that won't start). */
    public array $failRunFor = [];

    /** State the container reports after `docker run`: running, or crash-looping. */
    public bool $crashAfterRun = false;

    public static function install(): self
    {
        $fake = new self;
        Process::fake(['*' => fn (PendingProcess $p) => $fake->handle($p->command)]);

        return $fake;
    }

    public function handle(array $cmd)
    {
        $this->commands[] = $cmd;
        $args = array_slice($cmd, 1);

        if ($this->daemonDown) {
            return Process::result(errorOutput: 'failed to connect to the docker API at npipe:////./pipe/dockerDesktopLinuxEngine; check if the daemon is running', exitCode: 1);
        }

        return match ($args[0]) {
            'network' => Process::result(output: '[]'),
            'rm' => $this->rm($args[2]),
            'run' => $this->run($args),
            'port' => $this->port($args[1]),
            'inspect' => $this->inspect($args[array_key_last($args)]),
            'logs' => Process::result(errorOutput: $this->logs),
            'ps' => Process::result(output: $this->ps()),
            'start' => Process::result(output: $args[1]),
            default => Process::result(errorOutput: 'unknown command', exitCode: 1),
        };
    }

    /** Commands whose first argument is $sub (e.g. 'run'). */
    public function commandsFor(string $sub): array
    {
        return array_values(array_filter($this->commands, fn ($c) => ($c[1] ?? null) === $sub));
    }

    public function allCommandText(): string
    {
        return implode("\n", array_map(fn ($c) => implode(' ', $c), $this->commands));
    }

    private function port(string $name)
    {
        if ($this->onPort) {
            ($this->onPort)($name);
        }

        return isset($this->containers[$name]['port'])
            ? Process::result(output: "127.0.0.1:{$this->containers[$name]['port']}\n")
            : Process::result(errorOutput: 'Error: No public port', exitCode: 1);
    }

    private function rm(string $name)
    {
        if (! isset($this->containers[$name])) {
            return Process::result(errorOutput: "Error response from daemon: No such container: {$name}", exitCode: 1);
        }
        unset($this->containers[$name]);

        return Process::result(output: $name);
    }

    private function run(array $args)
    {
        $i = array_search('--env-file', $args, true);
        if ($i !== false) {
            $this->envFilePath = $args[$i + 1];
            $this->envFileContents = is_file($this->envFilePath) ? file_get_contents($this->envFilePath) : null;
        }
        $name = $args[array_search('--name', $args, true) + 1];
        if (in_array($name, $this->failRunFor, true)) {
            return Process::result(errorOutput: "docker: Error response from daemon: failed to start {$name}: CONTAINER_CONFIG=".($this->envFileContents ?? ''), exitCode: 125);
        }
        $p = array_search('-p', $args, true); // 127.0.0.1:20000:8080, or nothing published
        $port = $p === false ? null : ((int) explode(':', $args[$p + 1])[1] ?: 49999); // "127.0.0.1::8080": Docker picks a free port
        if (in_array($port, $this->takenPorts, true)) {
            return Process::result(errorOutput: "docker: Error response from daemon: driver failed programming external connectivity on endpoint {$name}: Bind for 127.0.0.1:{$port} failed: port is already allocated.", exitCode: 125);
        }
        $label = collect($args)->first(fn ($a) => str_starts_with($a, 'trackr.container='));
        $this->containers[$name] = [
            'running' => ! $this->crashAfterRun,
            'port' => $port,
            'restarts' => $this->crashAfterRun ? 2 : 0,
            'container' => substr((string) $label, strlen('trackr.container=')),
            'role' => substr((string) collect($args)->first(fn ($a) => str_starts_with($a, 'trackr.role=')), strlen('trackr.role=')) ?: 'tagging',
            'oom' => false,
        ];
        if ($this->onRun) {
            ($this->onRun)($name);
        }

        return Process::result(output: str_repeat('a', 64));
    }

    private function inspect(string $name)
    {
        if (! isset($this->containers[$name])) {
            return Process::result(errorOutput: "Error: No such object: {$name}", exitCode: 1);
        }
        $c = $this->containers[$name];

        return Process::result(output: json_encode([
            'status' => $c['running'] ? 'running' : 'exited',
            'restarts' => $c['restarts'],
            'oom' => $c['oom'],
        ]));
    }

    private function ps(): string
    {
        return collect($this->containers)->map(fn ($c, $name) => json_encode([
            'Names' => $name,
            'State' => $c['running'] ? 'running' : 'exited',
            'Labels' => "trackr.container={$c['container']},trackr.role=".($c['role'] ?? 'tagging'),
        ]))->implode("\n");
    }
}
