<?php

declare(strict_types=1);

/** Release pins remain explicit decisions. Presence and local tests do not approve them. */
final class Uc001ReadChannelGate
{
    public static function assertReady(string $flag): void
    {
        $environment = getenv('SIF_ENV');
        if (getenv($flag) !== '1' || !in_array($environment, ['development', 'test', 'preproduction', 'production'], true)) {
            throw new RuntimeException('Canal de consulta pendent de validacio', 503);
        }
        if (in_array($environment, ['preproduction', 'production'], true)) {
            require_once dirname(__DIR__) . '/IntranetIdentityEnvironment.php';
            IntranetIdentityEnvironment::assertPrepared();
        }
        foreach ([
            'inc/comprovarSessio.php' => 'SIF_UC001_APPROVED_SESSION_BOOTSTRAP_BLOB',
            'SifInvoiceReadContext.php' => 'SIF_UC001_APPROVED_SIF_READ_CONTEXT_BLOB',
        ] as $relative => $variable) {
            $approved = getenv($variable);
            $file = dirname(__DIR__) . '/' . $relative;
            if (!is_string($approved) || preg_match('/^[a-f0-9]{40}$/D', $approved) !== 1 || !is_file($file)) {
                throw new RuntimeException('Frontera de sessio pendent d aprovacio', 503);
            }
            $bytes = file_get_contents($file);
            if (!is_string($bytes) || !hash_equals($approved, sha1('blob ' . strlen($bytes) . "\0" . $bytes))) {
                throw new RuntimeException('Versio de sessio no aprovada', 503);
            }
        }
    }

    public static function assertSifTarget(string $url, string $signedPath): void
    {
        $parts = parse_url($url);
        $environment = getenv('SIF_ENV');
        if (!is_array($parts) || isset($parts['pass']) || isset($parts['user'])
            || isset($parts['query']) || isset($parts['fragment']) || ($parts['path'] ?? '') !== $signedPath
            || !in_array($signedPath, ['/api/factures/query.php', '/api/documents/download.php'], true)) {
            throw new RuntimeException('Endpoint SIF de lectura no autoritzat', 503);
        }
        $scheme = strtolower($parts['scheme'] ?? '');
        $host = strtolower($parts['host'] ?? '');
        $local = $environment === 'test' && getenv('SIF_INTERNAL_API_ALLOW_HTTP') === '1'
            && $scheme === 'http' && in_array($host, ['127.0.0.1', 'localhost', '[::1]'], true);
        $development = $environment === 'development' && $scheme === 'https'
            && $host === 'pay-dev.prisma.cat' && (!isset($parts['port']) || $parts['port'] === 443);
        $prepared = false;
        if (in_array($environment, ['preproduction', 'production'], true)) {
            require_once dirname(__DIR__) . '/IntranetIdentityEnvironment.php';
            IntranetIdentityEnvironment::assertPrepared();
            $expected = $environment === 'preproduction' ? 'pay-pre.prisma.cat' : 'pay.prisma.cat';
            $prepared = $scheme === 'https' && $host === $expected
                && (!isset($parts['port']) || $parts['port'] === 443);
        }
        if (!$local && !$development && !$prepared) throw new RuntimeException('Endpoint SIF fora de l entorn de consulta', 503);
        $secret = getenv('SIF_INTERNAL_API_SECRET');
        $keyId = getenv('SIF_INTERNAL_API_KEY_ID');
        if (!is_string($secret) || strlen($secret) < 32 || !is_string($keyId)
            || preg_match('/^[A-Za-z0-9._-]{1,64}$/D', $keyId) !== 1) {
            throw new RuntimeException('Identitat interna SIF no preparada', 503);
        }
    }
}
