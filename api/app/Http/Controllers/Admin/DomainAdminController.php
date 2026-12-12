<?php

namespace App\Http\Controllers\Admin;

use App\Enums\DomainStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\Admin\AdminDomainResource;
use App\Models\Domain;
use App\Services\DomainVerifier;
use App\Support\AdminAudit;
use Illuminate\Http\Request;

class DomainAdminController extends Controller
{
    public const FAILING = ['dns_mismatch', 'proxied_detected', 'caa_blocked', 'acme_failed', 'expired_unverified'];

    public function index(Request $request)
    {
        $domains = Domain::query()
            ->with('container.workspace')
            ->when($request->string('q')->trim()->value(), fn ($q, $host) => $q->where('host', 'like', "%{$host}%"))
            ->when($request->string('status')->value(), fn ($q, $status) => $q->where('status', $status))
            ->when($request->boolean('failing'), fn ($q) => $q->whereIn('status', self::FAILING))
            ->latest('updated_at')
            ->paginate(25);

        return AdminDomainResource::collection($domains);
    }

    public function check(Domain $domain, DomainVerifier $verifier)
    {
        abort_if($domain->isBuiltin(), 422, 'Built-in domains need no verification.');

        if (! $domain->status->isChecking() && $domain->status !== DomainStatus::Active) {
            $domain->restartChecks();
        }
        $domain = $verifier->verify($domain->load('container.region'));
        AdminAudit::record('domain.checked', $domain, $domain->container?->workspace, ['host' => $domain->host]);

        return new AdminDomainResource($domain->load('container.workspace'));
    }
}
