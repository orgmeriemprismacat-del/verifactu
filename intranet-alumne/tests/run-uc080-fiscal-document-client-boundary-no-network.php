<?php
declare(strict_types=1);

/**
 * UC-080: exercise the real campus client and canonical PAY URL helper.
 *
 * Run with PHP CLI. The runner restarts itself without php.ini, disables
 * curl_init and URL fopen, then replaces curl_init with a throwing spy.
 * Accepted requests stop at that spy; no HTTP request can be transmitted.
 * This is boundary coverage, not an interhost/Moodle integration test.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

if (($argv[1] ?? null) !== '--isolated-no-network') {
    if (!function_exists('proc_open')) {
        fwrite(STDERR, "UC080 runner needs proc_open to isolate the transport.\n");
        exit(2);
    }
    $process = proc_open([
        PHP_BINARY,
        '-n',
        '-d', 'allow_url_fopen=0',
        '-d', 'disable_functions=curl_init',
        __FILE__,
        '--isolated-no-network',
    ], [0 => STDIN, 1 => STDOUT, 2 => STDERR], $pipes);
    if (!is_resource($process)) {
        fwrite(STDERR, "UC080 transport isolation could not start.\n");
        exit(2);
    }
    exit(proc_close($process));
}

// Refuse to run if a native transport survived isolation. Do not quietly
// fall back to real curl when a CI PHP binary has a different extension set.
if (function_exists('curl_init') || filter_var(ini_get('allow_url_fopen'), FILTER_VALIDATE_BOOLEAN)) {
    fwrite(STDERR, "UC080 transport isolation is unavailable.\n");
    exit(2);
}

final class Uc080ClientTransportReached extends RuntimeException {}

final class Uc080ClientTransportSpy
{
    /** @var list<?string> */
    public static array $urls = [];
}

if (!function_exists('curl_init')) {
    function curl_init(?string $url = null): never
    {
        Uc080ClientTransportSpy::$urls[] = $url;
        throw new Uc080ClientTransportReached('UC080 test stopped before transport');
    }
}

require_once dirname(__DIR__) . '/inc/CampusFiscalDocumentClient.php';

$passed = 0;
$failed = 0;
$defaults = [
    'SIF_ENV' => 'test',
    'SIF_UC080_EXTERNAL_ENABLED' => '1',
    'PRISMA_CAMPUS_EXPECTED_ORIGIN' => 'https://campus-test.prisma.cat',
    'PRISMA_UC080_SIF_URL' => 'https://pay-test.prisma.cat/api/documents/external-download.php',
    'PRISMA_UC080_SIF_HMAC_KEY_ID' => 'campus.test:uc080-v1',
    'PRISMA_UC080_SIF_HMAC_SECRET' => str_repeat('uc080-test-secret-', 3),
];
$arguments = ['42', 'https://campus-test.prisma.cat', 17, str_repeat('a7', 32)];
$client = new CampusFiscalDocumentClient();

$reset = static function (array $overrides = []) use ($defaults): array {
    Uc080ClientTransportSpy::$urls = [];
    $values = array_replace($defaults, $overrides);
    foreach ($values as $key => $value) {
        if ($value === null) {
            putenv($key);
        } else {
            putenv($key . '=' . $value);
        }
    }
    return $values;
};

$record = static function (bool $ok, string $label) use (&$passed, &$failed): void {
    if ($ok) {
        ++$passed;
        echo 'PASS ' . $label . "\n";
    } else {
        ++$failed;
        fwrite(STDERR, 'FAIL ' . $label . "\n");
    }
};

$reject = static function (
    string $label,
    array $environment = [],
    ?array $request = null
) use ($client, $arguments, $reset, $record): void {
    $values = $reset($environment);
    $request ??= $arguments;
    $denied = false;
    try {
        $client->download(...$request);
    } catch (Uc080ClientTransportReached $unexpectedTransport) {
        // A rejection only counts if it happened before a transport existed.
    } catch (RuntimeException $error) {
        $denied = $error->getCode() === 503;
        foreach ([$values['PRISMA_UC080_SIF_URL'], $values['PRISMA_UC080_SIF_HMAC_SECRET'], $request[3]] as $privateValue) {
            if (is_string($privateValue) && $privateValue !== ''
                && str_contains($error->getMessage(), $privateValue)) {
                $denied = false;
            }
        }
    } catch (Throwable $unexpectedError) {
        // Type errors or uncaught helper errors do not satisfy the contract.
    }
    $record($denied && Uc080ClientTransportSpy::$urls === [], $label);
};

// Exercise the missing-dependency guard before the helper is ever loaded.
$reject('missing canonical PAY helper returns 503 before transport');
require_once dirname(__DIR__, 2) . '/web/inc/PrismaPayUrls.php';

foreach ([
    'development' => 'https://pay-dev.prisma.cat',
    'test' => 'https://pay-test.prisma.cat',
    'preproduction' => 'https://pay-pre.prisma.cat',
    'production' => 'https://pay.prisma.cat',
] as $environment => $base) {
    $url = $base . '/api/documents/external-download.php';
    $origin = $environment === 'production'
        ? 'https://campus.prisma.cat' : 'https://campus-' . $environment . '.prisma.cat';
    $reset([
        'SIF_ENV' => $environment,
        'PRISMA_CAMPUS_EXPECTED_ORIGIN' => $origin,
        'PRISMA_UC080_SIF_URL' => $url,
    ]);
    $reached = false;
    try {
        $client->download('42', $origin, 17, $arguments[3]);
    } catch (Uc080ClientTransportReached $expectedStop) {
        $reached = Uc080ClientTransportSpy::$urls === [$url];
    } catch (Throwable $unexpectedError) {
        // Valid same-environment requests must reach the inert spy.
    }
    $record($reached, $environment . ' accepts only its canonical PAY URL up to the inert transport');
}

foreach ([
    'another PAY environment' => 'https://pay.prisma.cat/api/documents/external-download.php',
    'external HTTPS host' => 'https://external.invalid/api/documents/external-download.php',
    'port even when HTTPS default' => 'https://pay-test.prisma.cat:443/api/documents/external-download.php',
    'query string' => 'https://pay-test.prisma.cat/api/documents/external-download.php?debug=1',
    'fragment' => 'https://pay-test.prisma.cat/api/documents/external-download.php#document',
    'URL username' => 'https://operator@pay-test.prisma.cat/api/documents/external-download.php',
    'URL password' => 'https://operator:secret@pay-test.prisma.cat/api/documents/external-download.php',
    'wrong endpoint path' => 'https://pay-test.prisma.cat/api/documents/external-admin.php',
    'trailing slash' => 'https://pay-test.prisma.cat/api/documents/external-download.php/',
    'HTTP transport' => 'http://pay-test.prisma.cat/api/documents/external-download.php',
] as $label => $url) {
    $reject('rejects ' . $label . ' before transport', ['PRISMA_UC080_SIF_URL' => $url]);
}

$reject('unknown environment returns 503 before transport', ['SIF_ENV' => 'unknown']);
$reject('missing environment returns 503 before transport', ['SIF_ENV' => null]);
$reject('disabled channel returns 503 before transport', ['SIF_UC080_EXTERNAL_ENABLED' => '0']);
$reject('missing channel flag returns 503 before transport', ['SIF_UC080_EXTERNAL_ENABLED' => null]);
$reject('short HMAC secret returns 503 before transport', ['PRISMA_UC080_SIF_HMAC_SECRET' => 'short']);

foreach ([
    'CRLF header injection' => "campus-key\r\nX-Injected: marker",
    'LF header injection' => "campus-key\nX-Injected: marker",
    'empty key ID' => '',
    'oversized key ID' => str_repeat('k', 65),
    'whitespace key ID' => 'campus key',
] as $label => $keyId) {
    $reject('rejects ' . $label . ' before transport', ['PRISMA_UC080_SIF_HMAC_KEY_ID' => $keyId]);
}

foreach (['0', '-1', '042', 'student@example.invalid', str_repeat('9', 20), "42\r\nX-Injected: marker"] as $userId) {
    $request = $arguments;
    $request[0] = $userId;
    $reject('invalid Moodle subject rejected before transport', [], $request);
}

foreach ([0, -1, 2147483648] as $documentId) {
    $request = $arguments;
    $request[2] = $documentId;
    $reject('invalid document ID rejected before transport', [], $request);
}

foreach ([str_repeat('a', 63), str_repeat('A', 64), str_repeat('g', 64), str_repeat('a', 63) . "\n"] as $token) {
    $request = $arguments;
    $request[3] = $token;
    $reject('invalid token rejected before transport', [], $request);
}

$request = $arguments;
$request[1] = 'https://campus.prisma.cat';
$reject('campus origin mismatch rejected before transport', [], $request);

echo 'UC080 client boundary: ' . $passed . ' passed, ' . $failed . " failed; no network used.\n";
exit($failed === 0 ? 0 : 1);
