<?php

declare(strict_types=1);

/** Diagnostic reason codes never include the configured or deployed hash. */
final class Uc001ReadGateFailure extends RuntimeException
{
    public function __construct(public readonly string $reason,string $message)
    {
        parent::__construct($message,503);
    }
}

/** Release pins remain explicit decisions. Presence and local tests do not approve them. */
final class Uc001ReadChannelGate
{
    public static function assertReady(string $flag): void
    {
        $environment = getenv('SIF_ENV');
        if (getenv($flag) !== '1' || !in_array($environment, ['development', 'test', 'preproduction', 'production'], true)) {
            throw new Uc001ReadGateFailure('READ_GATE_ENVIRONMENT','Canal de consulta pendent de validacio');
        }
        if (in_array($environment, ['preproduction', 'production'], true)) {
            require_once __DIR__ . '/IntranetIdentityEnvironment.php';
            IntranetIdentityEnvironment::assertPrepared();
        }
        foreach ([
            'app/inc/comprovarSessio.php' => ['SIF_UC001_APPROVED_SESSION_BOOTSTRAP_BLOB','BOOTSTRAP'],
            'app/SifInvoiceReadContext.php' => ['SIF_UC001_APPROVED_SIF_READ_CONTEXT_BLOB','CONTEXT'],
        ] as $relative => [$variable,$scope]) {
            $approved = getenv($variable);
            $file = dirname(__DIR__) . '/' . $relative;
            if (!is_string($approved) || preg_match('/^[a-f0-9]{40}$/D', $approved) !== 1) {
                throw new Uc001ReadGateFailure('READ_GATE_'.$scope.'_PIN','Frontera de sessio pendent d aprovacio');
            }
            if (!is_file($file) || !is_readable($file) || !is_string($bytes=@file_get_contents($file))) {
                throw new Uc001ReadGateFailure('READ_GATE_'.$scope.'_FILE','Frontera de sessio pendent d aprovacio');
            }
            if (!hash_equals($approved, self::blobHash($bytes))) {
                // Check normalization only for diagnostics, NEVER admission.
                // Keep the failure exact even when the approved bytes would
                // match an FTP text-mode transfer or a UTF-8 BOM.
                error_log('INTRA_READ_PIN_MISMATCH scope='.$scope.' reason='.self::mismatchKind($approved,$bytes));
                throw new Uc001ReadGateFailure('READ_GATE_'.$scope.'_MISMATCH','Versio de sessio no aprovada');
            }
        }
    }

    private static function blobHash(string $bytes): string
    {
        return sha1('blob ' . strlen($bytes) . "\0" . $bytes);
    }

    private static function mismatchKind(string $approved,string $bytes): string
    {
        $withoutBom=str_starts_with($bytes,"\xEF\xBB\xBF")?substr($bytes,3):$bytes;
        $lf=str_replace("\r\n","\n",$withoutBom);
        foreach (array_unique([$withoutBom,$lf,str_replace("\n","\r\n",$lf)]) as $candidate) {
            if ($candidate!==$bytes && hash_equals($approved,self::blobHash($candidate))) return 'FTP_TEXT_TRANSFORM';
        }
        return 'DIFFERENT_BYTES_OR_PIN';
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
            require_once __DIR__ . '/IntranetIdentityEnvironment.php';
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
