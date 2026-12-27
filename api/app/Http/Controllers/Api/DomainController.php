<?php

namespace App\Http\Controllers\Api;

use App\Enums\DomainStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\DomainCheckResource;
use App\Http\Resources\DomainResource;
use App\Models\AuditLog;
use App\Models\Container;
use App\Models\Domain;
use App\Services\Dns\DnsSimulator;
use App\Services\DomainVerifier;
use App\Support\HostName;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class DomainController extends Controller
{
    public function index(Container $container)
    {
        $this->authorize('view', $container);

        return DomainResource::collection(
            $container->domains()->with('container.region')->orderBy('kind')->orderBy('created_at')->get()
        );
    }

    public function store(Request $request, Container $container, DomainVerifier $verifier)
    {
        $this->authorize('update', $container);
        $request->merge(['host' => HostName::normalize((string) $request->input('host'))]);
        $data = $request->validate([
            'host' => ['required', 'string', 'max:253'],
            'record_type' => ['nullable', Rule::in(['cname', 'a'])],
        ]);
        $host = $data['host'];
        $base = config('platform.tracking_base_domain');

        $errors = match (true) {
            ! HostName::isValid($host) => 'Enter a valid hostname, like track.example.com.',
            count(explode('.', $host)) < 3 => 'Use a subdomain (like track.example.com), not the root domain. The root needs to keep serving your website.',
            $host === $base || str_ends_with($host, '.'.$base) => 'That hostname belongs to the platform.',
            str_ends_with($host, '.localhost') && ! DnsSimulator::enabled() => 'Hostnames under .localhost only work on a local development setup.',
            Domain::where('host', $host)->exists() => 'This hostname is already connected to a container.',
            default => null,
        };
        if ($errors) {
            throw ValidationException::withMessages(['host' => $errors]);
        }

        $customCount = $container->domains()->where('kind', 'custom')->count();
        $limit = $container->domainLimit();
        if ($customCount >= $limit) {
            $allows = $container->domain_limit_override !== null ? 'This container allows' : "Your {$container->plan->name} plan allows";
            throw ValidationException::withMessages([
                'host' => "{$allows} {$limit} custom domain".($limit === 1 ? '' : 's').' per container.',
            ]);
        }

        $domain = $container->domains()->create([
            'host' => $host,
            'kind' => 'custom',
            'record_type' => $data['record_type'] ?? 'cname',
            'expected_target' => $container->ingressRegion()->ingress_host,
            'status' => DomainStatus::PendingDns,
            'checks_started_at' => now(),
            'next_check_at' => now(),
        ]);
        AuditLog::record('domain.added', $domain, $container->workspace, ['host' => $host]);

        // First check right away: the record often already exists.
        $domain = $verifier->verify($domain->load('container.region'));
        $domain->warnings = $this->warningsFor($host);

        return (new DomainResource($domain))->response()->setStatusCode(201);
    }

    public function show(Domain $domain)
    {
        $this->authorize('view', $domain);
        $domain->load('container.region');
        $domain->warnings = $domain->isBuiltin() ? [] : $this->warningsFor($domain->host);

        return new DomainResource($domain);
    }

    public function records(Domain $domain)
    {
        $this->authorize('view', $domain);

        return response()->json(['data' => $domain->load('container.region')->requiredRecords()]);
    }

    public function verify(Domain $domain, DomainVerifier $verifier)
    {
        $this->authorize('update', $domain);
        abort_if($domain->isBuiltin(), 422, 'Built-in domains need no verification.');

        if (! $domain->status->isChecking() && $domain->status !== DomainStatus::Active) {
            $domain->restartChecks();
        }

        return new DomainResource($verifier->verify($domain->load('container.region')));
    }

    /** Local dev only: play the customer's DNS provider, then check the domain again. */
    public function simulateDns(Request $request, Domain $domain, DnsSimulator $simulator, DomainVerifier $verifier)
    {
        abort_unless(DnsSimulator::enabled(), 404);
        $this->authorize('update', $domain);
        abort_if($domain->isBuiltin(), 422, 'Built-in domains have no DNS to simulate.');
        $data = $request->validate(['action' => ['required', Rule::in(DnsSimulator::ACTIONS)]]);

        $simulator->apply($domain, $data['action']);
        $domain->restartChecks();

        return new DomainResource($verifier->verify($domain->load('container.region')));
    }

    public function checks(Domain $domain)
    {
        $this->authorize('view', $domain);

        return DomainCheckResource::collection($domain->checks()->latest('checked_at')->latest('id')->limit(50)->get());
    }

    public function destroy(Domain $domain)
    {
        $this->authorize('delete', $domain);
        AuditLog::record('domain.removed', $domain, $domain->container->workspace, ['host' => $domain->host]);
        $domain->delete();

        return response()->noContent();
    }

    private function warningsFor(string $host): array
    {
        $label = explode('.', $host)[0];
        if (in_array($label, config('platform.discouraged_subdomain_labels'), true)) {
            return ["Ad blockers often block subdomains named \"{$label}\". A neutral name (for example \"data\" or \"sst\") recovers more traffic."];
        }

        return [];
    }
}
