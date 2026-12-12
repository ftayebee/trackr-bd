<?php

namespace Tests\Support;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

/**
 * A stand-in for the Paddle Billing API (sandbox host). Creates return ids like pro_1 / pri_2,
 * every request is recorded, and handlers can be added per "METHOD /path" (path may hold * wildcards).
 */
class FakePaddle
{
    /** @var list<Request> */
    public array $requests = [];

    /** @var array<string, \Closure(Request): array|int> */
    private array $handlers = [];

    private int $seq = 0;

    private ?array $failNext = null;

    public static function install(): self
    {
        $fake = new self;
        Http::fake(['sandbox-api.paddle.com/*' => fn (Request $r) => $fake->handle($r)]);

        return $fake;
    }

    public function on(string $route, \Closure $handler): self
    {
        $this->handlers[$route] = $handler;

        return $this;
    }

    public function failNext(int $status, string $detail): self
    {
        $this->failNext = [$status, $detail];

        return $this;
    }

    /** @return list<Request> requests matching "METHOD /path" (path may end in *) */
    public function sent(string $route): array
    {
        return array_values(array_filter($this->requests, fn (Request $r) => $this->matches($route, $r)));
    }

    private function handle(Request $request)
    {
        $this->requests[] = $request;
        if ($this->failNext) {
            [$status, $detail] = $this->failNext;
            $this->failNext = null;

            return Http::response(['error' => ['type' => 'request_error', 'code' => 'bad_request', 'detail' => $detail]], $status);
        }
        foreach ($this->handlers as $route => $handler) {
            if ($this->matches($route, $request)) {
                $out = $handler($request);

                return is_int($out) ? Http::response('', $out) : Http::response($out);
            }
        }

        return Http::response($this->default($request));
    }

    private function default(Request $request): array
    {
        $path = parse_url($request->url(), PHP_URL_PATH);
        $body = $request->data();

        return match (true) {
            $request->method() === 'POST' && $path === '/products' => ['data' => ['id' => 'pro_'.(++$this->seq)] + $body],
            $request->method() === 'POST' && $path === '/prices' => ['data' => ['id' => 'pri_'.(++$this->seq), 'status' => 'active'] + $body],
            $request->method() === 'POST' && $path === '/customers' => ['data' => ['id' => 'ctm_'.(++$this->seq)] + $body],
            $request->method() === 'POST' && preg_match('#^/customers/[^/]+/addresses$#', $path) => ['data' => ['id' => 'add_'.(++$this->seq)] + $body],
            $request->method() === 'PATCH' => ['data' => ['id' => basename($path)] + $body],
            default => ['data' => [], 'meta' => ['pagination' => ['has_more' => false, 'next' => null]]],
        };
    }

    private function matches(string $route, Request $request): bool
    {
        [$method, $path] = explode(' ', $route, 2);
        $actual = parse_url($request->url(), PHP_URL_PATH);

        return $request->method() === $method
            && (str_contains($path, '*') ? fnmatch($path, $actual, FNM_PATHNAME) || (str_ends_with($path, '*') && str_starts_with($actual, rtrim($path, '*'))) : $actual === $path);
    }
}
