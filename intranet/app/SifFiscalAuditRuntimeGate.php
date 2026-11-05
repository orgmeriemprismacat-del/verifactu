<?php

declare(strict_types=1);

/** UC-035 is an inactive, read-only subview of the existing AEAT menu grant. */
final class SifFiscalAuditRuntimeGate
{
    public const CSRF_SCOPE = 'uc035_fiscal_audit';
    public const GRANT_CSRF_SCOPE = 'uc035_fiscal_audit_grants';

    public static function isEnabled(): bool
    {
        return getenv('SIF_UC035_READ_ENABLED') === '1'
            && in_array(getenv('SIF_ENV'), ['dev', 'development', 'test'], true);
    }

    public static function assertEnabled(): void
    {
        if (!self::isEnabled()) {
            throw new RuntimeException('Fiscal audit read channel unavailable', 503);
        }
    }

    public static function grantsEnabled(): bool
    {
        return self::isEnabled() && getenv('SIF_UC035_GRANTS_ENABLED') === '1';
    }

    public static function assertGrantsEnabled(): void
    {
        if (!self::grantsEnabled()) {
            throw new RuntimeException('Fiscal auditor grants unavailable', 503);
        }
    }

    /** Compare the browser Origin to the effective request, without trusting forwarded headers. */
    public static function assertSameOrigin(array $server): void
    {
        $origin = $server['HTTP_ORIGIN'] ?? null;
        $host = $server['HTTP_HOST'] ?? null;
        if (!is_string($origin) || !is_string($host)
            || preg_match('/^(?:[a-z0-9.-]+|\[[a-f0-9:]+\])(?::[0-9]{1,5})?$/Di', $host) !== 1) {
            throw new RuntimeException('Request origin unavailable', 403);
        }
        $secure = isset($server['HTTPS']) && in_array(strtolower((string) $server['HTTPS']), ['on', '1'], true);
        $expected = parse_url(($secure ? 'https://' : 'http://') . $host);
        $actual = parse_url($origin);
        if (!is_array($expected) || !is_array($actual)
            || isset($actual['user']) || isset($actual['pass'])
            || isset($actual['path']) || isset($actual['query']) || isset($actual['fragment'])
            || !in_array(strtolower((string) ($actual['scheme'] ?? '')), ['https', 'http'], true)) {
            throw new RuntimeException('Request origin rejected', 403);
        }
        $actualScheme = strtolower((string) $actual['scheme']);
        $expectedScheme = strtolower((string) $expected['scheme']);
        if ($actualScheme !== $expectedScheme
            || strtolower((string) ($actual['host'] ?? '')) !== strtolower((string) ($expected['host'] ?? ''))
            || (int) ($actual['port'] ?? ($actualScheme === 'https' ? 443 : 80))
                !== (int) ($expected['port'] ?? ($expectedScheme === 'https' ? 443 : 80))) {
            throw new RuntimeException('Request origin rejected', 403);
        }
    }

    public static function error(Throwable $error): array
    {
        $status = (int) $error->getCode();
        if (!in_array($status, [401, 403, 404, 405, 409, 413, 415, 422, 502, 503], true)) $status = 503;
        $message = match ($status) {
            401 => 'Cal iniciar sessió per consultar el registre fiscal.',
            403 => 'No tens permís o la sessió de consulta ha caducat. Torna a obrir la pàgina.',
            404 => 'No s’ha trobat la factura dins l’àmbit de consulta autoritzat.',
            409 => 'La consulta ha canviat o ha caducat. Torna a començar la cerca.',
            405, 413, 415, 422 => 'La petició de consulta no és vàlida. Revisa l’UUID de la factura.',
            default => 'La consulta fiscal no està disponible. Torna a consultar quan el servei s’hagi recuperat.',
        };
        return [$status, ['ok' => false, 'error_code' => 'UC035_READ_UNAVAILABLE', 'error' => $message]];
    }
}
