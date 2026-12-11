<?php

namespace App\Support;

use InvalidArgumentException;

/**
 * A GTM server container "config string", as shown in GTM > Admin > Container settings.
 * It is base64 of a query string: id=GTM-XXXX&env=1&auth=...
 */
final class GtmConfig
{
    private function __construct(
        public readonly string $raw,
        public readonly string $containerId,
        public readonly string $environment,
        public readonly string $auth,
    ) {}

    public static function parse(string $config): self
    {
        $raw = trim($config);
        // One line of base64 only. base64_decode() skips embedded whitespace, so without this
        // a pasted value could smuggle extra lines into the runtime's env file.
        if (! preg_match('/^[A-Za-z0-9+\/_=-]+$/', $raw)) {
            throw new InvalidArgumentException('The config string must be a single line with no spaces. Copy it again from GTM: Admin > Container settings.');
        }
        $decoded = base64_decode(strtr($raw, '-_', '+/'), true);

        if ($decoded === false || $decoded === '') {
            throw new InvalidArgumentException('The config string is not valid base64. Copy it from GTM: Admin > Container settings.');
        }

        parse_str($decoded, $params);

        $id = $params['id'] ?? null;
        if (! is_string($id) || ! preg_match('/^GTM-[A-Z0-9]{4,12}$/', $id)) {
            throw new InvalidArgumentException('The config string does not contain a GTM container id (GTM-XXXXXXX).');
        }
        if (empty($params['env']) || empty($params['auth']) || ! is_string($params['auth'])) {
            throw new InvalidArgumentException('The config string is missing the "env" or "auth" value. Is this a server container config?');
        }

        return new self($raw, $id, (string) $params['env'], $params['auth']);
    }

    public static function isValid(string $config): bool
    {
        try {
            self::parse($config);

            return true;
        } catch (InvalidArgumentException) {
            return false;
        }
    }
}
