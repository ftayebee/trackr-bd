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

    // Whether this installation's gateway has a country database (GW_GEOIP_DB). Off: customers cannot turn GEO headers on.
    'geo_headers' => (bool) env('PLATFORM_GEO_HEADERS', false),

    /*
    | Real certificates (cert_issuer=acme): the API warms each new host up with an HTTPS
    | request to the gateway, which obtains the certificate on demand.
    */
    'tls' => [
        'gateway_address' => env('GATEWAY_TLS_ADDRESS', '127.0.0.1'),
        'gateway_port' => (int) env('GATEWAY_TLS_PORT', 8743),
        // CA bundle that signs gateway certificates (Pebble's root locally; empty = system roots).
        'ca_file' => env('GATEWAY_TLS_CA_FILE') ?: storage_path('pebble-root.pem'),
    ],

    /*
    | Gateway (Go data plane). The bus is the Redis connection the gateway reads;
    | "memory" keeps routes in-process (tests, or no gateway running).
    | Public scheme/port only shape the URLs shown to users: locally the gateway is
    | plain HTTP on 8780; in production it is https with no port.
    */
    'gateway' => [
        'bus' => env('GATEWAY_BUS', 'memory'),
        'connection' => 'gateway',
        'public_scheme' => env('GATEWAY_PUBLIC_SCHEME', 'https'),
        'public_port' => env('GATEWAY_PUBLIC_PORT') ?: null,
    ],

    /*
    | Docker runtime (PLATFORM_PROVISIONER=docker): one gtm-cloud-image container
    | per customer container on this machine. Stand-in for Nomad (docs/05 §3.4).
    */
    'docker' => [
        'binary' => env('DOCKER_BINARY', 'docker'),
        // Pinned by digest (docs/05 §3.3); bump through a controlled rollout.
        'image' => env('SGTM_IMAGE', 'gcr.io/cloud-tagging-10302018/gtm-cloud-image@sha256:59ef3fa649e2aebf831e354d42454cf80700a445bd9199acc3fcdd0a30fa3749'),
        'network' => env('DOCKER_NETWORK', 'trackr'),
        'bind_host' => env('DOCKER_BIND_HOST', '127.0.0.1'),
        // How the API and the gateway reach a tagging server: 'published' = bind_host and
        // the published port (API outside Docker, e.g. local dev); 'network' = the
        // container's name on the runtime network, port 8080 (API and gateway in Docker;
        // also works where a host firewall drops bridge-to-host traffic).
        'reach' => env('DOCKER_REACH', 'published'),
        'ready_timeout' => (int) env('SGTM_READY_TIMEOUT', 120),
        // Each container gets a fixed host port from this range (127.0.0.1 only).
        'port_range' => [(int) env('SGTM_PORT_MIN', 20000), (int) env('SGTM_PORT_MAX', 29999)],
        // Each preview server is published on its tagging server's port plus this offset (keep it
        // above the width of port_range so the two ranges never overlap).
        'preview_port_offset' => (int) env('SGTM_PREVIEW_PORT_OFFSET', 10000),
        // Secret env files live here for the length of one `docker run`; stale ones are swept.
        'env_dir' => storage_path('app/private/sgtm-env'),
        // Memory / CPU per plan (docs/05 §3.3).
        'limits' => [
            'free' => ['memory' => '256m', 'cpus' => '0.25'],
            'pro' => ['memory' => '512m', 'cpus' => '1'],
            'business' => ['memory' => '1g', 'cpus' => '2'],
        ],
        // Local relaxation, e.g. SGTM_MEMORY_OVERRIDE=512m, if the image will not boot at plan limits.
        'resource_overrides' => array_filter([
            'memory' => env('SGTM_MEMORY_OVERRIDE'),
            'cpus' => env('SGTM_CPUS_OVERRIDE'),
        ]),
    ],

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
