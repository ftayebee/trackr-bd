<?php

namespace App\Support;

final class HostName
{
    /** Normalise user input: strip scheme, path, port, trailing dot; lowercase; IDN to ASCII. */
    public static function normalize(string $input): string
    {
        $host = strtolower(trim($input));
        $host = preg_replace('#^[a-z][a-z0-9+.-]*://#', '', $host);
        $host = preg_replace('#[/?\#].*$#', '', $host);
        $host = preg_replace('#:\d+$#', '', $host);
        $host = rtrim($host, '.');

        if ($host !== '' && preg_match('/[^\x20-\x7e]/', $host) && function_exists('idn_to_ascii')) {
            $host = idn_to_ascii($host, IDNA_DEFAULT, INTL_IDNA_VARIANT_UTS46) ?: $host;
        }

        return $host;
    }

    public static function isValid(string $host): bool
    {
        if (strlen($host) > 253) {
            return false;
        }

        $labels = explode('.', $host);
        foreach ($labels as $label) {
            if (! preg_match('/^(?!-)[a-z0-9-]{1,63}(?<!-)$/', $label)) {
                return false;
            }
        }

        return count($labels) >= 2 && ! ctype_digit(end($labels));
    }

    /** Ancestors from the host itself up to its last two labels (used for CAA tree climbing). */
    public static function lineage(string $host): array
    {
        $labels = explode('.', $host);
        $names = [];
        while (count($labels) >= 2) {
            $names[] = implode('.', $labels);
            array_shift($labels);
        }

        return $names;
    }

    public static function ipInCidrs(string $ip, array $cidrs): bool
    {
        if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            return false;
        }
        $long = ip2long($ip);
        foreach ($cidrs as $cidr) {
            [$subnet, $bits] = explode('/', $cidr);
            $mask = -1 << (32 - (int) $bits);
            if (($long & $mask) === (ip2long($subnet) & $mask)) {
                return true;
            }
        }

        return false;
    }
}
