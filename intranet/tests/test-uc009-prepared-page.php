<?php

declare(strict_types=1);

// BODY-ONLY fixture: the real production entry remains unconditionally 503.
// Copy the exact prepared body after that barrier into an isolated directory;
// use a doubled access adapter and execute separate PHP CLI subprocesses.
$root = dirname(__DIR__);
$source = file_get_contents($root . '/sif-registres-aeat.php');
if (!is_string($source) || !str_contains($source, "'UC009_PANEL_PENDING_CUTOVER'")) {
    throw new RuntimeException('Expected disabled canonical page');
}
$boundary = strpos($source, "return;\n");
if ($boundary === false) throw new RuntimeException('Missing page cutover barrier');
$dir = sys_get_temp_dir() . '/uc009-page-' . bin2hex(random_bytes(8));
if (!mkdir($dir, 0700)) throw new RuntimeException('Cannot create page fixture');
$passed = 0;
try {
    file_put_contents($dir . '/page.php', "<?php\n" . substr($source, $boundary + strlen("return;\n")));
    file_put_contents($dir . '/SifAeatAccess.php', <<<'PHP'
<?php
final class SifAeatAccess {
    public static function open(): array {
        $GLOBALS['access_called'] = true;
        if ((int) $GLOBALS['fixture_status'] !== 0) throw new RuntimeException('PRIVATE_SYNTHETIC_ACCESS_DETAIL', (int) $GLOBALS['fixture_status']);
        return [];
    }
    public static function persist(array $context): void {}
}
PHP
    );
    file_put_contents($dir . '/invoke.php', <<<'PHP'
<?php
$_SERVER['REQUEST_METHOD'] = $argv[1];
$GLOBALS['fixture_status'] = (int) $argv[2];
$GLOBALS['access_called'] = false;
$_SESSION = [];
http_response_code(200);
ob_start();
require __DIR__ . '/page.php';
$body = ob_get_clean();
echo json_encode(['status' => http_response_code(), 'body' => $body,
    'access_called' => $GLOBALS['access_called'], 'token' => $_SESSION['sif_aeat_csrf'] ?? null], JSON_THROW_ON_ERROR);
PHP
    );
    $check = static function (bool $condition, string $label) use (&$passed): void {
        if (!$condition) throw new RuntimeException($label);
        ++$passed;
    };
    foreach ([['GET', 0, 200], ['GET', 401, 401], ['GET', 403, 403],
        ['GET', 503, 503], ['GET', 500, 503], ['POST', 0, 405], ['PUT', 0, 405]] as [$method, $denial, $expected]) {
        $process = proc_open([PHP_BINARY, $dir . '/invoke.php', $method, (string) $denial],
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        if (!is_resource($process)) throw new RuntimeException('Cannot invoke prepared-page fixture');
        fclose($pipes[0]);
        $out = stream_get_contents($pipes[1]); fclose($pipes[1]);
        $err = stream_get_contents($pipes[2]); fclose($pipes[2]);
        $exit = proc_close($process);
        $result = json_decode($out, true, 512, JSON_THROW_ON_ERROR);
        $check($exit === 0 && $err === '', 'Prepared body emitted a warning/error');
        $check($result['status'] === $expected, 'Unexpected prepared body response');
        $check(!str_contains($result['body'], 'PRIVATE_SYNTHETIC_ACCESS_DETAIL'), 'Leaked access detail');
        if ($expected === 200) {
            $check(preg_match('/^[a-f0-9]{64}$/D', $result['token'] ?? '') === 1, 'Missing CSRF token');
            preg_match_all('~(?:src|href)="(/[^"?]+\.(?:js|css))(?:\?[^" ]*)?"~', $result['body'], $assets);
            $check(count($assets[1]) === 2, 'Unexpected local browser dependencies');
            foreach ($assets[1] as $asset) $check(is_file($root . $asset), 'Missing canonical local asset');
            $check(!str_contains($result['body'], 'general_v5'), 'Legacy shell dependency restored');
        } else {
            $check($result['token'] === null && !str_contains($result['body'], 'data-csrf'), 'Denied request exposed HTML/token');
        }
        if ($expected === 405) $check($result['access_called'] === false, 'Invalid method loaded access context');
    }
    echo "UC-009 prepared page BODY ONLY: {$passed} PASS / 0 FAIL; 7 CLI subprocesses, access doubled, no HTTP/SQL\n";
} finally {
    foreach (['page.php', 'SifAeatAccess.php', 'invoke.php'] as $file) {
        if (is_file($dir . '/' . $file)) unlink($dir . '/' . $file);
    }
    rmdir($dir);
}
