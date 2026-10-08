<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "This script can only run from CLI.\n");
    exit(1);
}

$checks = [
    'uc004_url_configured' => false,
    'uc004_url_secure' => false,
    'uc004_url_matches_signed_path' => false,
    'uc004_signed_path_exact' => false,
    'uc004_document_signed_path_exact' => false,
    'uc004_document_url_resolvable' => false,
    'uc004_document_url_secure' => false,
    'uc004_document_url_matches_signed_path' => false,
    'internal_api_key_id_configured' => false,
    'internal_api_secret_strong' => false,
];

$url = trim((string) (getenv('SIF_INTERNAL_UC004_URL') ?: ''));
$signedPath = canonicalPath(
    (string) (getenv('SIF_INTERNAL_UC004_SIGNED_PATH') ?: '/api/factures/before-payment.php')
);
$documentSignedPath = canonicalPath(
    (string) (
        getenv('SIF_INTERNAL_UC004_DOCUMENT_SIGNED_PATH')
        ?: '/api/factures/before-payment-document.php'
    )
);
$documentUrl = trim((string) (getenv('SIF_INTERNAL_UC004_DOCUMENT_API_URL') ?: ''));
$keyId = trim((string) (getenv('SIF_INTERNAL_API_KEY_ID') ?: ''));
$secret = (string) (getenv('SIF_INTERNAL_API_SECRET') ?: '');

$checks['uc004_url_configured'] = $url !== '';
$checks['uc004_signed_path_exact'] =
    $signedPath === '/api/factures/before-payment.php';
$checks['uc004_document_signed_path_exact'] =
    $documentSignedPath === '/api/factures/before-payment-document.php';
$checks['internal_api_key_id_configured'] =
    $keyId !== '' && strlen($keyId) <= 128;
$checks['internal_api_secret_strong'] = strlen($secret) >= 32;

if ($url !== '') {
    $checks['uc004_url_secure'] = isSecureInternalUrl($url);
    $checks['uc004_url_matches_signed_path'] = urlEndsWithPath($url, $signedPath);

    if ($documentUrl === '') {
        $documentUrl = siblingUrl($url, $signedPath, $documentSignedPath) ?? '';
    }
}

$checks['uc004_document_url_resolvable'] = $documentUrl !== '';
if ($documentUrl !== '') {
    $checks['uc004_document_url_secure'] = isSecureInternalUrl($documentUrl);
    $checks['uc004_document_url_matches_signed_path'] =
        urlEndsWithPath($documentUrl, $documentSignedPath);
}

$failed = array_keys(array_filter($checks, static fn (bool $ok): bool => !$ok));

echo json_encode([
    'ok' => $failed === [],
    'scope' => 'UC004_INTRANET_SIF_BRIDGE_PREFLIGHT',
    'checks' => $checks,
    'failed' => $failed,
    'network_request_performed' => false,
    'secrets_exposed' => false,
], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;

exit($failed === [] ? 0 : 1);

function canonicalPath(string $path): string
{
    $path = trim($path);
    if ($path === '') {
        return '';
    }

    return '/' . ltrim($path, '/');
}

function urlEndsWithPath(string $url, string $signedPath): bool
{
    $parts = parse_url($url);
    if (!is_array($parts) || $signedPath === '') {
        return false;
    }

    $path = (string) ($parts['path'] ?? '');

    return $path !== '' && str_ends_with($path, $signedPath);
}

function siblingUrl(
    string $sourceUrl,
    string $sourceSignedPath,
    string $targetSignedPath
): ?string {
    $parts = parse_url($sourceUrl);
    if (!is_array($parts)
        || !isset($parts['scheme'], $parts['host'])
        || !urlEndsWithPath($sourceUrl, $sourceSignedPath)
    ) {
        return null;
    }

    $authority = $parts['scheme'] . '://' . $parts['host'];
    if (isset($parts['port'])) {
        $authority .= ':' . $parts['port'];
    }

    $sourcePath = (string) ($parts['path'] ?? '');
    $prefix = substr($sourcePath, 0, -strlen($sourceSignedPath));

    return rtrim($authority . $prefix, '/') . '/' . ltrim($targetSignedPath, '/');
}

function isSecureInternalUrl(string $url): bool
{
    $parts = parse_url($url);
    if (!is_array($parts)) {
        return false;
    }

    $scheme = strtolower((string) ($parts['scheme'] ?? ''));
    $host = strtolower((string) ($parts['host'] ?? ''));

    if ($scheme === 'https' && $host !== '') {
        return true;
    }

    $allowLocalHttp = filter_var(
        getenv('SIF_INTERNAL_API_ALLOW_HTTP') ?: '0',
        FILTER_VALIDATE_BOOLEAN
    );

    return $allowLocalHttp
        && $scheme === 'http'
        && in_array($host, ['127.0.0.1', 'localhost', '::1'], true);
}
