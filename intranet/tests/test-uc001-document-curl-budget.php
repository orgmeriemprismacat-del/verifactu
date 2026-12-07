<?php
declare(strict_types=1);

// Offline cURL-double; run with "php -n" to avoid the real cURL extension.
// No HTTP request, live credential, database or disk PDF is used.
if (PHP_SAPI !== 'cli' || extension_loaded('curl') || function_exists('curl_init') || ini_get('allow_url_fopen') !== '0') {
    fwrite(STDERR, "Run with php -n -d allow_url_fopen=0 (no live HTTP/cURL)\n"); exit(2);
}
foreach (['CURLOPT_POST','CURLOPT_HTTPHEADER','CURLOPT_POSTFIELDS','CURLOPT_RETURNTRANSFER',
          'CURLOPT_WRITEFUNCTION','CURLOPT_TIMEOUT','CURLOPT_FOLLOWLOCATION',
          'CURLOPT_HEADERFUNCTION','CURLINFO_HTTP_CODE'] as $i => $name) {
    define($name, 20100 + $i);
}
// Declare the fake functions only after the guard: php -l also works on curl-enabled PHP.
if (!function_exists('curl_init')) {
function curl_init(string $url): object { return (object) ['url'=>$url, 'options'=>[]]; }
function curl_setopt_array(object $handle, array $options): bool {
    $handle->options = $options;
    $GLOBALS['lastCurlOptions'] = $options;
    return true;
}
function curl_exec(object $handle): bool {
    $GLOBALS['stubCalls']++;
    foreach ($GLOBALS['stubChunks'] as $chunk) {
        $accepted = ($handle->options[CURLOPT_WRITEFUNCTION])($handle, $chunk);
        if ($accepted !== strlen($chunk)) { $GLOBALS['stubAbort'] = true; return false; }
        $GLOBALS['stubAccepted'] += $accepted;
    }
    return true;
}
function curl_getinfo(object $handle, int $type): int { return 200; }
function curl_error(object $handle): string { return 'write callback abort'; }
function curl_close(object $handle): void {}
}

require dirname(__DIR__) . '/SifInternalDocumentClient.php';
$path = '/api/documents/download.php';
putenv('SIF_ENV=test');
putenv('SIF_INTERNAL_API_ALLOW_HTTP=1');
putenv('SIF_INTERNAL_API_KEY_ID=uc001-test');
putenv('SIF_INTERNAL_API_SECRET=' . str_repeat('k', 40));
$client = new SifInternalDocumentClient('http://127.0.0.1:18080' . $path, $path, 'uc001-test', str_repeat('k', 40));
$limit = 20 * 1024 * 1024;
$cases = [
    ['small response', ['abc', 'def'], false, 6],
    ['exactly 20 MiB', [str_repeat('x', $limit)], false, $limit],
    ['one byte over limit', [str_repeat('x', $limit), 'y'], true, $limit],
    ['oversize in first chunk', [str_repeat('x', $limit + 1)], true, 0],
];
$pass = 0; $fail = 0;
foreach ($cases as [$name, $chunks, $shouldReject, $expectedAccepted]) {
    $GLOBALS['stubChunks'] = $chunks;
    $GLOBALS['stubCalls'] = 0;
    $GLOBALS['stubAbort'] = false;
    $GLOBALS['stubAccepted'] = 0;
    $rejected = false;
    $bytes = null;
    try {
        $result = $client->download('actor', ['INVOICE_READER'], 7);
        $bytes = $result['bytes'];
    } catch (RuntimeException $e) {
        $rejected = str_contains($e->getMessage(), 'exceeds the reader limit');
    }
    $options = $GLOBALS['lastCurlOptions'] ?? [];
    $ok = $rejected === $shouldReject
        && $GLOBALS['stubCalls'] === 1
        && $GLOBALS['stubAccepted'] === $expectedAccepted
        && ($options[CURLOPT_FOLLOWLOCATION] ?? null) === false
        && ($options[CURLOPT_RETURNTRANSFER] ?? null) === false
        && is_callable($options[CURLOPT_WRITEFUNCTION] ?? null)
        && ($shouldReject ? $bytes === null : strlen((string) $bytes) === $expectedAccepted);
    if ($ok) { ++$pass; echo "PASS $name\n"; }
    else { ++$fail; fwrite(STDERR, "FAIL $name\n"); }
}
echo "UC-001 document cURL budget: $pass PASS, $fail FAIL\n";
exit($fail === 0 ? 0 : 1);
