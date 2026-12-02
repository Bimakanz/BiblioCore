<?php

namespace App\Services\Security;

/**
 * Centralized SSRF / outbound URL guard.
 *
 * Validates schemes (http/https only) and resolves hostnames to verify they
 * do not point to private, loopback, or reserved IP ranges before any server
 * side HTTP request is performed.
 */
class SafeUrlGuard
{
    /**
     * Check whether a URL is safe to fetch from the server.
     */
    public static function isSafe(string $url): bool
    {
        $url = trim($url);
        if ($url === '' || ! filter_var($url, FILTER_VALIDATE_URL)) {
            return false;
        }

        $parts = parse_url($url);
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host = strtolower((string) ($parts['host'] ?? ''));

        if (! in_array($scheme, ['http', 'https'], true) || $host === '') {
            return false;
        }

        // Strip brackets from IPv6 literals like [::1]
        $cleanHost = trim($host, '[]');

        if (filter_var($cleanHost, FILTER_VALIDATE_IP)) {
            return self::isPublicIp($cleanHost);
        }

        if ($cleanHost === 'localhost' || str_ends_with($cleanHost, '.local') || str_ends_with($cleanHost, '.internal')) {
            return false;
        }

        // Resolve IPv4 addresses via gethostbynamel (returns false on failure)
        $ips = @gethostbynamel($cleanHost);
        if ($ips === false || empty($ips)) {
            return false;
        }

        foreach ($ips as $ip) {
            if (! self::isPublicIp($ip)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Returns true only for publicly routable IPv4/IPv6 addresses.
     */
    public static function isPublicIp(string $ip): bool
    {
        return filter_var(
            $ip,
            FILTER_VALIDATE_IP,
            FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE
        ) !== false;
    }

    /**
     * Apply safe protocol restrictions to a cURL handle.
     */
    public static function applySafeCurlOptions(\CurlHandle $ch): void
    {
        if (defined('CURLOPT_PROTOCOLS_STR')) {
            curl_setopt($ch, CURLOPT_PROTOCOLS_STR, 'http,https');
            curl_setopt($ch, CURLOPT_REDIR_PROTOCOLS_STR, 'http,https');
        } elseif (defined('CURLOPT_PROTOCOLS')) {
            curl_setopt($ch, CURLOPT_PROTOCOLS, CURLPROTO_HTTP | CURLPROTO_HTTPS);
            curl_setopt($ch, CURLOPT_REDIR_PROTOCOLS, CURLPROTO_HTTP | CURLPROTO_HTTPS);
        }
    }

    /**
     * Check if a URL's host matches an allowlist of suffixes (e.g. 'komikindo.ch').
     *
     * @param  array<int, string>  $allowedHosts
     */
    public static function matchesAllowedHost(string $url, array $allowedHosts): bool
    {
        if (! self::isSafe($url)) {
            return false;
        }

        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        if ($host === '') {
            return false;
        }

        foreach ($allowedHosts as $allowed) {
            $allowed = strtolower(ltrim(trim($allowed), '.'));
            if ($allowed === '') {
                continue;
            }
            if ($host === $allowed || str_ends_with($host, '.' . $allowed)) {
                return true;
            }
        }

        return false;
    }
}
