<?php

declare(strict_types=1);

/** Native DEV policy regression: no network, SMTP or real DB. */
if (PHP_SAPI !== 'cli') exit(2);
$root = dirname(__DIR__);
$temporary = sys_get_temp_dir() . '/prisma-dev-mail-' . bin2hex(random_bytes(6));
foreach (['config', 'scripts', 'src'] as $directory) {
    if (!mkdir($temporary . '/' . $directory, 0700, true)) {
        throw new RuntimeException('Cannot create isolated fixture');
    }
}
$pass = 0;
$fail = 0;
$assert = static function (bool $ok, string $name) use (&$pass, &$fail): void {
    if ($ok) { ++$pass; echo "PASS {$name}\n"; }
    else { ++$fail; fwrite(STDERR, "FAIL {$name}\n"); }
};
$execute = static function (array $command, array $environment): array {
    $process = proc_open($command, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, $environment);
    if (!is_resource($process)) throw new RuntimeException('Cannot create isolated subprocess');
    fclose($pipes[0]);
    $out = stream_get_contents($pipes[1]); fclose($pipes[1]);
    $err = stream_get_contents($pipes[2]); fclose($pipes[2]);
    return [proc_close($process), json_decode((string) $out, true), $err];
};
$baseEnv = ['SIF_RUNTIME_SECRETS_FILE' => $temporary . '/not-installed.ini'];
try {
    $loaderCode = <<<'CODE'
require $argv[1];
echo json_encode([
    'env' => getenv('SIF_ENV'),
    'smtp' => getenv('SIF_NOTIFICATION_SMTP_ENABLED'),
    'recipient' => getenv('SIF_DEV_SMTP_TEST_RECIPIENT'),
    'production' => getenv('SIF_NOTIFICATION_ALLOW_PRODUCTION'),
]);
CODE;
    foreach ([
        ['DEV ignores old OFF flag with valid test inbox', 'development', 'qa@example.test', '0', '1'],
        ['DEV enables with unset SMTP flag', 'development', 'qa@example.test', null, '1'],
        ['DEV without inbox cannot fall back to student', 'development', '', '1', '0'],
        ['DEV invalid inbox rejected', 'development', 'invalid', '1', '0'],
        ['DEV multiple inboxes rejected', 'development', 'qa@example.test,student@example.test', '1', '0'],
        ['DEV header injection rejected', 'development', "qa@example.test\r\nBcc:student@example.test", '1', '0'],
        ['PROD OFF unchanged', 'production', 'qa@example.test', '0', '0'],
        ['PROD ON unchanged', 'production', 'qa@example.test', '1', '1'],
        ['PRE OFF unchanged', 'preproduction', 'qa@example.test', '0', '0'],
        ['TEST OFF unchanged', 'test', 'qa@example.test', '0', '0'],
        ['unknown environment unchanged', 'unknown', 'qa@example.test', '0', '0'],
    ] as [$name, $env, $recipient, $before, $after]) {
        $variables = $baseEnv + ['SIF_ENV' => $env, 'SIF_DEV_SMTP_TEST_RECIPIENT' => $recipient, 'SIF_NOTIFICATION_ALLOW_PRODUCTION' => '0'];
        if ($before !== null) $variables['SIF_NOTIFICATION_SMTP_ENABLED'] = $before;
        [$exit, $data, $error] = $execute([PHP_BINARY, '-r', $loaderCode, $root . '/config/load-runtime-secrets.php'], $variables);
        $assert($exit === 0 && $error === '' && ($data['smtp'] ?? null) === $after && ($data['production'] ?? null) === '0', $name);
    }
    $ini = $temporary . '/runtime.ini';
    file_put_contents($ini, "SIF_ENV=development\nSIF_DEV_SMTP_TEST_RECIPIENT=qa@example.test\nSIF_NOTIFICATION_SMTP_ENABLED=0\n");
    [$exit, $data, $error] = $execute([PHP_BINARY, '-r', $loaderCode, $root . '/config/load-runtime-secrets.php'], ['SIF_RUNTIME_SECRETS_FILE' => $ini]);
    $assert($exit === 0 && $error === '' && ($data['smtp'] ?? null) === '1' && ($data['recipient'] ?? null) === 'qa@example.test', 'private INI applies DEV redirect without a second activation');

    // The real endpoint uses GET so it must return before DB/auth/PDF access.
    $previewCode = <<<'CODE'
$_SERVER['REQUEST_METHOD'] = 'GET';
ob_start(); require $argv[1]; $body = ob_get_clean();
echo json_encode(['http' => http_response_code(), 'body' => json_decode($body, true)]);
CODE;
    foreach ([
        ['DEV old OFF flag does not block preview', 'development', '0', 405],
        ['DEV absent flag does not block preview', 'development', null, 405],
        ['TEST remains explicit opt-in', 'test', '0', 503],
        ['TEST explicit opt-in preserved', 'test', '1', 405],
        ['PRE remains protected', 'preproduction', '1', 503],
        ['PROD remains protected', 'production', '1', 503],
        ['unknown environment unavailable', 'unknown', '1', 503],
    ] as [$name, $env, $flag, $status]) {
        $variables = $baseEnv + ['SIF_ENV' => $env];
        if ($flag !== null) $variables['SIF_UC049_PREVIEW_ENABLED'] = $flag;
        [$exit, $data, $error] = $execute([PHP_BINARY, '-r', $previewCode, $root . '/public/api/notifications/uc049-preview.php'], $variables);
        $assert($exit === 0 && $error === '' && ($data['http'] ?? null) === $status, $name);
    }
    [$exit, $data, $error] = $execute([PHP_BINARY, '-r', $previewCode, $root . '/public/api/notifications/uc049-preview.php'], ['SIF_RUNTIME_SECRETS_FILE' => $ini]);
    $assert($exit === 0 && $error === '' && ($data['http'] ?? null) === 405, 'preview reads DEV from private INI before gating');

    // Execute the unmodified runner bytes under synthetic dependencies. These
    // sentinels capture its chosen mode, never talk to SQL/SMTP or send email.
    copy($root . '/scripts/run-payment-notifications.php', $temporary . '/scripts/run-payment-notifications.php');
    copy($root . '/config/load-runtime-secrets.php', $temporary . '/config/load-runtime-secrets.php');
    file_put_contents($temporary . '/config/sif.php', '<?php return ["env" => getenv("SIF_ENV"), "documents" => ["root" => "/synthetic"]];');
    file_put_contents($temporary . '/src/autoload.php', <<<'STUB'
<?php
namespace Prisma\Sif\Database { final class ConnectionFactory { public static function make($c) { return new \stdClass; } public static function makeLegacy($c) { return new \stdClass; } } }
namespace Prisma\Sif\Domain { final class UuidGenerator {} }
namespace Prisma\Sif\Service {
 final class NotificationOutboxDeliveryService { public function __construct($x) {} }
 final class NotificationMailComposer {}
 final class NotificationPhpMailerTransport {
  public function __construct($c) { if ($c['env'] === 'development' && $c['dev_test_recipient'] !== 'qa@example.test') throw new \RuntimeException('Wrong private test inbox'); }
 }
 final class PrivatePaymentNotificationWorker {
  public function __construct($d, $c, private $transport) {}
  public function runBatch($s, $l, $r, $limit, $real) { if ($real !== ($this->transport !== null)) throw new \RuntimeException('Mode/transport mismatch'); return [['status' => 'CAPTURED', 'smtp_requested' => $real]]; }
 }
}
STUB);
    foreach ([
        ['DEV default uses real redirected transport', 'development', [], '0', '0', 'SMTP'],
        ['DEV explicit dry-run preserved', 'development', ['--dry-run'], '0', '0', 'DRY_RUN'],
        ['PROD default still dry-run', 'production', [], '0', '0', 'DRY_RUN'],
        ['PROD explicit send still requires permission', 'production', ['--send-real'], '1', '0', null],
        ['PROD existing explicit permissions preserved', 'production', ['--send-real'], '1', '1', 'SMTP'],
    ] as [$name, $env, $args, $smtp, $production, $mode]) {
        $variables = $baseEnv + ['SIF_ENV' => $env, 'SIF_DEV_SMTP_TEST_RECIPIENT' => 'qa@example.test', 'SIF_NOTIFICATION_SMTP_ENABLED' => $smtp, 'SIF_NOTIFICATION_ALLOW_PRODUCTION' => $production];
        [$exit, $data, $error] = $execute([PHP_BINARY, $temporary . '/scripts/run-payment-notifications.php', ...$args], $variables);
        $assert($mode === null ? $exit === 1 && $data === null : $exit === 0 && $error === '' && ($data['mode'] ?? null) === $mode, $name);
    }
} finally {
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($temporary, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($iterator as $entry) { $entry->isDir() ? rmdir($entry->getPathname()) : unlink($entry->getPathname()); }
    rmdir($temporary);
}
echo "DEV mail policy: {$pass} PASS / {$fail} FAIL (native PHP, no network)\n";
exit($fail === 0 ? 0 : 1);
