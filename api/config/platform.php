<?php

return [

    /*
    | Base domain for built-in container URLs and regional ingress hosts.
    | Built-in URL: https://{public_id}.{region}.{base}
    | Customers point a CNAME at the region ingress host: {region}.{base}
    */
    'tracking_base_domain' => env('TRACKING_BASE_DOMAIN', 'trk.example.io'),

    'frontend_url' => env('FRONTEND_URL', 'http://localhost:3710'),

    /*
    | Runtime drivers. "simulated" marks containers running / certificates
    | issued without a data plane. Swap for "nomad" / "gateway" once the Go
    | gateway and Nomad cluster exist (roadmap phases 2-3).
    */
    'provisioner' => env('PLATFORM_PROVISIONER', 'simulated'),
    'cert_issuer' => env('PLATFORM_CERT_ISSUER', 'simulated'),

    'dns' => [
        // Resolvers queried for each check (DNS-over-HTTPS JSON APIs).
        'resolvers' => array_filter(explode(',', env('DNS_RESOLVERS', 'cloudflare,google'))),
        'endpoints' => [
            'cloudflare' => 'https://cloudflare-dns.com/dns-query',
            'google' => 'https://dns.google/resolve',
        ],
        'timeout' => 5,
        // Schedule: every minute for the first 30 checks, then every 15 minutes, give up after 72h.
        'fast_checks' => 30,
        'fast_interval_seconds' => 60,
        'slow_interval_seconds' => 900,
        'give_up_after_hours' => 72,
        // CAAs that let our ACME CA issue.
        'allowed_caa_issuers' => ['letsencrypt.org', 'sectigo.com', 'zerossl.com'],
    ],

    // Subdomain labels ad blockers commonly target (Stape shows the same advice).
    'discouraged_subdomain_labels' => [
        'ad', 'ads', 'gtm', 'sgtm', 'stgm', 'tracking', 'track', 'tracker', 'analytics',
        'metrics', 'stats', 'pixel', 'tag', 'tags', 'gtag', 'collect', 'stape',
    ],

    // Cloudflare published IPv4 ranges, used to detect orange-cloud proxied records.
    'cloudflare_ipv4_ranges' => [
        '173.245.48.0/20', '103.21.244.0/22', '103.22.200.0/22', '103.31.4.0/22',
        '141.101.64.0/18', '108.162.192.0/18', '190.93.240.0/20', '188.114.96.0/20',
        '197.234.240.0/22', '198.41.128.0/17', '162.158.0.0/15', '104.16.0.0/13',
        '104.24.0.0/14', '172.64.0.0/13', '131.0.72.0/22',
    ],

    'max_api_keys_per_workspace' => 10,
    'invitation_ttl_days' => 7,
];
