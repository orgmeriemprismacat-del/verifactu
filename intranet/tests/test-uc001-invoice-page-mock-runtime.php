<?php

declare(strict_types=1);

/**
 * CLI integration with a COPY of the real staged page and fake dependencies.
 * No database, session, SIF, server, user data or repo writes are used.
 * Passing this cannot certify an end-to-end production deployment.
 */
$repo = dirname(__DIR__, 2);
$root = sys_get_temp_dir() . '/uc001-page-mode-' . bin2hex(random_bytes(8));
if (!mkdir($root, 0700)) {
    throw new RuntimeException('Cannot create integration fixture');
}

$write = static function (string $name, string $text) use ($root): void {
    if (file_put_contents($root . '/' . $name, $text) === false) {
        throw new RuntimeException('Cannot write fixture ' . $name);
    }
};

$stubs = [
    'Uc001InvoicePageCutoverGate.php' => <<<'PHP'
<?php
final class Uc001InvoicePageCutoverGate {
    public static function environment(): array { return []; }
    public static function inspect(string $root, array $settings): array {
        return [
            'ready_for_authenticated_runtime' => getenv('UC001_READY') === '1',
            'rectification_enabled' => getenv('UC005_ENABLED') === '1',
        ];
    }
}
PHP,
    'LegacyInvoiceReadContext.php' => <<<'PHP'
<?php
final class LegacyInvoiceReadContext {
    public static function open(string $page): array {
        if (getenv('UC001_READ') === 'denied') throw new RuntimeException('Denied', 403);
        return [(object) ['id' => 'fixture'], (object) []];
    }
    public static function persist($user, $intranet): void {}
}
PHP,
    'LegacyInvoiceReadAuthorization.php' => <<<'PHP'
<?php
final class LegacyInvoiceReadAuthorization {
    public static function assertCanView($user, string $page): void {
        if (getenv('UC001_REVOKED_READ') === '1') {
            throw new RuntimeException('Read role revoked', 403);
        }
    }
}
PHP,
    'SifRectificationAccess.php' => <<<'PHP'
<?php
final class SifRectificationAccess {
    public static function resolve(object $user, object $intranet): array {
        $state = getenv('UC001_EDIT');
        if ($state === 'denied') throw new RuntimeException('No edit right', 403);
        if ($state === 'missing_actor') throw new RuntimeException('Missing actor', 401);
        if ($state === 'error') throw new RuntimeException('DB error', 500);
        return ['actor_id' => 'fixture', 'roles' => ['TEST']];
    }
    public static function csrfToken(): string {
        return getenv('UC001_BAD_CSRF') === '1' ? 'invalid' : str_repeat('a', 64);
    }
}
PHP,
    'LegacyInvoiceMutationAuthorization.php' => "<?php\n",
    'SifAuthenticatedActor.php' => "<?php\n",
];

$runner = <<<'PHP'
<?php
$_SERVER['REQUEST_METHOD'] = getenv('UC001_METHOD') ?: 'GET';
ob_start();
require __DIR__ . '/alumnes-factura.php';
$body = ob_get_clean();
echo json_encode([
    'status' => http_response_code() ?: 200,
    'body' => $body,
], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
PHP;

$passed = 0;
$failed = [];
$check = static function (string $label, bool $good) use (&$passed, &$failed): void {
    if ($good) ++$passed;
    else $failed[] = $label;
};

$invoke = static function (array $settings = []) use ($root): array {
    $env = array_merge([
        'UC001_READY' => '1',
        'UC005_ENABLED' => '1',
        'UC001_READ' => 'allowed',
        'UC001_EDIT' => 'allowed',
        'UC001_METHOD' => 'GET',
        'UC001_REVOKED_READ' => '0',
        'UC001_BAD_CSRF' => '0',
    ], $settings);
    $process = proc_open(
        [PHP_BINARY, $root . '/runner.php'],
        [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
        $pipes,
        $root,
        $env
    );
    if (!is_resource($process)) throw new RuntimeException('Cannot start PHP CLI');
    fclose($pipes[0]);
    $output = stream_get_contents($pipes[1]);
    $errors = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $exit = proc_close($process);
    if ($exit !== 0) {
        throw new RuntimeException('Integration child failed: ' . $errors);
    }
    $decoded = json_decode((string) $output, true, 512, JSON_THROW_ON_ERROR);
    if (!is_array($decoded)) throw new RuntimeException('Invalid child response');
    return $decoded;
};

$cleanup = static function () use ($root): void {
    foreach (glob($root . '/*') ?: [] as $path) {
        if (is_file($path)) unlink($path);
    }
    rmdir($root);
};

try {
    foreach ([
        'alumnes-factura.php' => $repo . '/intranet/alumnes-factura.php',
        'Uc001InvoicePageActorMode.php' => $repo . '/intranet/Uc001InvoicePageActorMode.php',
    ] as $name => $source) {
        $body = file_get_contents($source);
        if (!is_string($body)) throw new RuntimeException('Missing actual fixture ' . $source);
        $write($name, $body);
    }
    foreach ($stubs as $name => $body) $write($name, $body);
    $write('runner.php', $runner);

    $disabled = $invoke(['UC001_READY' => '0']);
    $check('disabled gate returns 503', $disabled['status'] === 503);
    $check('disabled gate no token', !str_contains($disabled['body'], 'sifUc005RectificationConfig'));
    $check('disabled gate not HTML', !str_contains($disabled['body'], '<html'));

    $viewer = $invoke(['UC001_EDIT' => 'denied']);
    $check('viewer sees HTML', $viewer['status'] === 200
        && str_contains($viewer['body'], '<html'));
    $check('viewer gets enabled false', str_contains($viewer['body'], '"enabled":false'));
    $check('viewer has no token', !str_contains($viewer['body'], str_repeat('a', 64)));

    // With the UC-005 flag OFF the page stays readable, regardless of whether
    // this user could edit. No resolve() or csrfToken() is allowed to run.
    foreach (['allowed', 'denied', 'missing_actor', 'error'] as $editState) {
        $readOnly = $invoke(['UC005_ENABLED' => '0', 'UC001_EDIT' => $editState,
            'UC001_BAD_CSRF' => '1']);
        $check('readable with UC005 OFF ' . $editState,
            $readOnly['status'] === 200 && str_contains($readOnly['body'], '<html'));
        $check('UC005 OFF never emits editor config ' . $editState,
            str_contains($readOnly['body'], '"enabled":false')
            && !str_contains($readOnly['body'], str_repeat('a', 64)));
    }

    $editor = $invoke();
    $check('editor sees HTML', $editor['status'] === 200
        && str_contains($editor['body'], '<html'));
    $check('editor gets enabled true', str_contains($editor['body'], '"enabled":true'));
    $check('editor gets token', str_contains($editor['body'], str_repeat('a', 64)));

    foreach (['POST', 'PUT', 'HEAD'] as $method) {
        $blocked = $invoke(['UC001_METHOD' => $method]);
        $check($method . ' rejected with 405', $blocked['status'] === 405);
        $check($method . ' has no HTML/token', !str_contains($blocked['body'], '<html')
            && !str_contains($blocked['body'], str_repeat('a', 64)));
    }

    $deniedRead = $invoke(['UC001_READ' => 'denied']);
    $check('denied read stays 403', $deniedRead['status'] === 403);
    $check('denied read has no token', !str_contains($deniedRead['body'], str_repeat('a', 64)));

    $revokedRead = $invoke(['UC001_EDIT' => 'denied', 'UC001_REVOKED_READ' => '1']);
    $check('revoked read after refresh stays 403', $revokedRead['status'] === 403);
    $check('revoked read cannot render', !str_contains($revokedRead['body'], '<html'));

    foreach (['missing_actor' => 401, 'error' => 503] as $edit => $expected) {
        $result = $invoke(['UC001_EDIT' => $edit]);
        $check('unexpected UC005 failure ' . $edit, $result['status'] === $expected);
        $check('unexpected UC005 failure no token ' . $edit,
            !str_contains($result['body'], str_repeat('a', 64)));
    }

    $badToken = $invoke(['UC001_BAD_CSRF' => '1']);
    $check('bad CSRF returns 503', $badToken['status'] === 503);
    $check('bad CSRF not HTML', !str_contains($badToken['body'], '<html'));

    // Removing UC-005 runtime entirely must not stop read-only consultation.
    if (!unlink($root . '/SifRectificationAccess.php')) {
        throw new RuntimeException('Cannot remove UC005 runtime stub');
    }
    $withoutService = $invoke(['UC005_ENABLED' => '0']);
    $check('reader loads without UC005 class', $withoutService['status'] === 200
        && str_contains($withoutService['body'], '"enabled":false'));
    $withoutServiceEditor = $invoke(['UC005_ENABLED' => '1']);
    $check('editor fails when UC005 class unavailable', $withoutServiceEditor['status'] === 503
        && !str_contains($withoutServiceEditor['body'], '<html'));
} finally {
    $cleanup();
}

foreach ($failed as $name) fwrite(STDERR, 'FAIL: ' . $name . "\n");
echo sprintf("UC-001 invoice page mock integration: %d passed, %d failed\n", $passed, count($failed));
exit($failed === [] ? 0 : 1);
