<?php

declare(strict_types=1);

// Execute the *actual* UC049 HTTP file as isolated CLI subprocesses.
// Fake php://input proves environment/input errors before application config or DB.
// Never sends SMTP, opens MySQL or mutates outbox; no DB is configured.
if (PHP_SAPI !== 'cli') {
    exit(2);
}
$endpoint = realpath(__DIR__ . '/../public/api/notifications/uc049-preview.php');
if ($endpoint === false || !function_exists('proc_open')) {
    fwrite(STDERR, "INFRASTRUCTURE_FAIL: UC049 preview subprocess unavailable\n");
    exit(2);
}
$driver = <<<'DRIVER'
$_SERVER['REQUEST_METHOD'] = getenv('UC049_REQUEST_METHOD');
$_SERVER['CONTENT_TYPE'] = getenv('UC049_CONTENT_TYPE');
class Uc049SyntheticInput {
    public $context;
    public static string $data = '';
    private int $offset = 0;
    public function stream_open(string $path, string $mode, int $options, ?string &$openedPath): bool {
        return $path === 'php://input';
    }
    public function stream_read(int $count): string {
        $chunk = substr(self::$data, $this->offset, $count);
        $this->offset += strlen($chunk);
        return $chunk;
    }
    public function stream_eof(): bool { return $this->offset >= strlen(self::$data); }
    public function stream_seek(int $offset, int $whence = SEEK_SET): bool {
        if ($whence !== SEEK_SET || $offset < 0) return false;
        $this->offset = $offset;
        return true;
    }
    public function stream_tell(): int { return $this->offset; }
    public function stream_stat(): array { return []; }
}
Uc049SyntheticInput::$data = base64_decode((string) getenv('UC049_INPUT_B64'), true) ?: '';
if (!stream_wrapper_unregister('php') || !stream_wrapper_register('php', Uc049SyntheticInput::class)) {
    exit(3);
}
ob_start();
require getenv('UC049_ENDPOINT_PATH');
$payload = ob_get_clean();
echo json_encode([
    'http_status' => http_response_code(),
    'body' => $payload,
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
DRIVER;
$cases = [
    ['DEV default-on validates body despite old OFF flag', 'development', '0', 'POST', 'application/json', '{}', 422, 'REVIEW_UNAVAILABLE'],
    ['TEST feature disabled', 'test', '0', 'POST', 'application/json', '{}', 503, 'UNAVAILABLE'],
    ['PROD feature always blocked', 'production', '1', 'POST', 'application/json', '{}', 503, 'UNAVAILABLE'],
    ['PRE feature always blocked', 'preproduction', '1', 'POST', 'application/json', '{}', 503, 'UNAVAILABLE'],
    ['missing environment blocked', '', '1', 'POST', 'application/json', '{}', 503, 'UNAVAILABLE'],
    ['DEV wrong HTTP method', 'development', '1', 'GET', 'application/json', '{}', 405, 'METHOD_NOT_ALLOWED'],
    ['DEV text/plain refused', 'development', '1', 'POST', 'text/plain', '{}', 415, 'INVALID_MEDIA_TYPE'],
    ['DEV missing media type', 'development', '1', 'POST', '', '{}', 415, 'INVALID_MEDIA_TYPE'],
    ['DEV empty body', 'development', '1', 'POST', 'application/json', '', 422, 'REVIEW_UNAVAILABLE'],
    ['DEV malformed JSON', 'development', '1', 'POST', 'application/json', '{', 422, 'REVIEW_UNAVAILABLE'],
    ['DEV JSON list forbidden', 'development', '1', 'POST', 'application/json', '[7]', 422, 'REVIEW_UNAVAILABLE'],
    ['DEV JSON null forbidden', 'development', '1', 'POST', 'application/json', 'null', 422, 'REVIEW_UNAVAILABLE'],
    ['DEV recipient override forbidden', 'development', '1', 'POST', 'application/json', '{"document_id":7,"recipient":"external@example.org"}', 422, 'REVIEW_UNAVAILABLE'],
    ['DEV send toggle forbidden', 'development', '1', 'POST', 'application/json', '{"document_id":7,"send":true}', 422, 'REVIEW_UNAVAILABLE'],
    ['DEV template override forbidden', 'development', '1', 'POST', 'application/json', '{"document_id":7,"template_code":"ANY"}', 422, 'REVIEW_UNAVAILABLE'],
    ['DEV leading-zero ID refused', 'development', '1', 'POST', 'application/json', '{"document_id":"007"}', 422, 'REVIEW_UNAVAILABLE'],
    ['DEV malformed numeric ID', 'development', '1', 'POST', 'application/json', '{"document_id":7.1}', 422, 'REVIEW_UNAVAILABLE'],
];
$passed = 0;
$failed = 0;
foreach ($cases as [$label, $env, $enabled, $method, $type, $body, $expectedStatus, $expectedReason]) {
    $variables = [
        'SIF_ENV' => $env,
        'SIF_UC049_PREVIEW_ENABLED' => $enabled,
        'SIF_RUNTIME_SECRETS_FILE' => sys_get_temp_dir() . '/uc049-no-private-config-' . bin2hex(random_bytes(16)),
        'UC049_ENDPOINT_PATH' => $endpoint,
        'UC049_REQUEST_METHOD' => $method,
        'UC049_CONTENT_TYPE' => $type,
        'UC049_INPUT_B64' => base64_encode($body),
    ];
    $pipes = [];
    $process = proc_open(
        [PHP_BINARY, '-r', $driver],
        [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
        $pipes, null, $variables
    );
    if (!is_resource($process)) {
        fwrite(STDERR, "INFRASTRUCTURE_FAIL: subprocess could not start\n");
        exit(2);
    }
    fclose($pipes[0]);
    $stdout = stream_get_contents($pipes[1]);
    fclose($pipes[1]);
    $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[2]);
    $exit = proc_close($process);
    $result = is_string($stdout) ? json_decode($stdout, true) : null;
    $decoded = is_array($result) && is_string($result['body'] ?? null)
        ? json_decode($result['body'], true) : null;
    $valid = $exit === 0 && $stderr === '' && is_array($decoded)
        && ($result['http_status'] ?? 0) === $expectedStatus
        && ($decoded['status'] ?? '') === $expectedReason
        && ($decoded['ok'] ?? null) === false
        && !array_key_exists('to', $decoded)
        && !array_key_exists('document', $decoded);
    if ($valid) {
        ++$passed;
        echo "PASS {$label}\n";
    } else {
        ++$failed;
        fwrite(STDERR, "FAIL {$label}: exit={$exit} output/status differs\n");
    }
}
echo "UC049 HTTP fail-closed: {$passed} PASS / {$failed} FAIL (subprocess PHP, no DB)\n";
exit($failed === 0 ? 0 : 1);
