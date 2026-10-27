<?php
declare(strict_types=1);

/** UC-015: exercise the real PAY consumer with a synthetic, read-only WEB DB stub. */
$root = dirname(__DIR__, 2);
$testRoot = sys_get_temp_dir() . '/uc015-gp2-denial-' . bin2hex(random_bytes(8));
$src = static function(string $relative) use ($root): string {
    $data = file_get_contents($root . '/' . $relative);
    if (!is_string($data)) throw new RuntimeException('Missing UC-015 test source: ' . $relative);
    return $data;
};
$write = static function(string $relative,string $data) use ($testRoot): void {
    $target = $testRoot . '/' . $relative;
    if (!is_dir(dirname($target)) && !mkdir(dirname($target), 0700, true) && !is_dir(dirname($target))) {
        throw new RuntimeException('Cannot create synthetic test directory');
    }
    file_put_contents($target,$data);
};
$cleanup = static function() use ($testRoot): void {
    if (!is_dir($testRoot)) return;
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($testRoot,FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($iterator as $file) { $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname()); }
    rmdir($testRoot);
};
$pass = 0;
$assert = static function(bool $ok,string $name) use (&$pass): void {
    if (!$ok) throw new RuntimeException('FAIL: ' . $name);
    ++$pass;
};
try {
    foreach ([
        'web/ajax/mostrar_pagina_pagament_grup_automatic.php',
        'web/inc/PayBrowserAccess.php',
        'web/inc/LegacyPaymentToken.php',
        'web/inc/GroupedPaymentAccessToken.php',
        'web/inc/GroupedPaymentTokenPolicy.php',
        'web/inc/GroupedPaymentLegacyCompatibility.php',
    ] as $file) $write($file,$src($file));
    $write('web/ConnexioBBDD_PreparedStatment.php', <<<'STUB'
<?php
class SyntheticStatement {
    public function bind_param(string $types,&...$params): void {}
    public function execute(): bool {
        if (getenv('UC015_SYNTHETIC_READ_FAIL') === '1') {
            throw new RuntimeException('SYNTHETIC_DB_UNAVAILABLE');
        }
        return true;
    }
    public function bind_result(&...$values): void { $values[0] = (string) getenv('UC015_SYNTHETIC_KEY'); }
    private int $fetches = 0;
    public function fetch(): ?bool {
        ++$this->fetches;
        $mode = getenv('UC015_SYNTHETIC_NO_PARAM_ROW');
        if ($this->fetches === 1) {
            return $mode === '1' ? false : ($mode === 'null' ? null : true);
        }
        if ($mode === 'duplicate') return true;
        if ($mode === 'second_error') return false;
        return null;
    }
}
class ConnexioBBDDSTMT {
    public function connectarBD(): void {}
    public function prepare(string $sql): SyntheticStatement {
        if (!str_starts_with(ltrim($sql),'SELECT ')) throw new RuntimeException('Unexpected DB write in token read');
        if (!str_contains($sql, 'LIMIT 2')) throw new RuntimeException('Encryption key read must be bounded');
        return new SyntheticStatement();
    }
    public function closeStmt(): void {}
    public function desconectarBD(): void {}
}
STUB);
    $write('web/inc/missatgesError.php', '<?php function missatgeError($code): string { return "PAY_DENIED"; } function mostrarPagina404(): string { return "NOT_FOUND"; }');
    $write('web/PagamentGrupAutomatic.php', '<?php class PagamentGrupAutomatic { public function __construct(private int $id) {} public function mostrar(): string { return "PAY_VIEW:" . $this->id; } }');
    foreach (['web/inc/buscarPaginaStmt.php','web/Numero.php','web/Edicio.php'] as $stub) $write($stub,'<?php // no DB or business behavior in synthetic token test');
    // Historical WEB includes may emit a newline after closing the PHP block.
    // prevent http_response_code(400) even with PHP output_buffering=0.
    $write('web/Text.php', '<?php // synthetic include' . PHP_EOL . '?' . '>' . PHP_EOL . ' ');
    $write('web/ajax/runner.php', <<<'RUNNER'
<?php
http_response_code(200);
$_GET = ['view' => '0123456789abcdef'];
$_COOKIE = [];
$endpoint = 'mostrar_pagina_pagament_grup_automatic.php';
$_COOKIE['pay_access_'.substr(hash('sha256',$endpoint),0,16).'_0123456789abcdef'] = (string) getenv('UC015_SYNTHETIC_TOKEN');
include __DIR__ . '/mostrar_pagina_pagament_grup_automatic.php';
echo "\nHTTP_STATUS=" . http_response_code() . "\n";
RUNNER);

    require_once $root . '/web/inc/GroupedPaymentAccessToken.php';
    $key = str_repeat('UC015-synthetic-only-',3);
    $now = new DateTimeImmutable('now');
    $valid = GroupedPaymentAccessToken::encode(8321,$key,$now->modify('+10 minutes'),$now);
    $old = $now->modify('-2 hours');
    $expired = GroupedPaymentAccessToken::encode(8321,$key,$old->modify('+10 minutes'),$old);
    $changed = $valid;
    $changed[16] = $changed[16] === 'A' ? 'B' : 'A';
    $iv = str_repeat(chr(1), 16);
    $ciphertext = openssl_encrypt('8321','AES-128-CBC',$key,OPENSSL_RAW_DATA,$iv);
    if (!is_string($ciphertext)) throw new RuntimeException('Synthetic legacy encryption failed');
    $legacy = base64_encode($iv . hash_hmac('sha256',$ciphertext,$key,true) . $ciphertext);
    $run = static function(string $token, array $override = []) use ($key,$testRoot): array {
        $env = array_merge([
            'PATH' => (string) getenv('PATH'),
            'UC015_SYNTHETIC_KEY' => $key,
            'UC015_SYNTHETIC_TOKEN' => $token,
            'UC015_SYNTHETIC_READ_FAIL' => '0',
            'UC015_SYNTHETIC_NO_PARAM_ROW' => '0',
            'SIF_GROUPED_PAYMENT_TOKEN_CUTOVER_ENABLED' => '0',
            'GROUPED_PAYMENT_LEGACY_TOKEN_COMPAT' => '0',
            'GROUPED_PAYMENT_LEGACY_TOKEN_COMPAT_UNTIL' => '',
            'GROUPED_PAYMENT_LEGACY_TOKEN_SHA256_ALLOWLIST' => '',
        ],$override);
        $p = proc_open([PHP_BINARY,'-d','output_buffering=0',$testRoot.'/web/ajax/runner.php'],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,$testRoot.'/web/ajax',$env);
        if (!is_resource($p)) throw new RuntimeException('Cannot execute synthetic PAY consumer');
        fclose($pipes[0]);
        $stdout = stream_get_contents($pipes[1]); fclose($pipes[1]);
        $stderr = stream_get_contents($pipes[2]); fclose($pipes[2]);
        $status = proc_close($p);
        return [$status,$stdout,$stderr];
    };
    $ok = static fn(array $result): bool => $result[0] === 0 && str_contains($result[1], 'PAY_VIEW:8321') && str_contains($result[1], 'HTTP_STATUS=200') && $result[2] === '';
    $denied = static fn(array $result): bool => $result[0] === 0 && str_contains($result[1], 'PAY_DENIED') && str_contains($result[1], 'HTTP_STATUS=400') && !str_contains($result[1], 'PAY_VIEW:') && $result[2] === '';
    $unavailable = static fn(array $result): bool => $result[0] === 0
        && str_contains($result[1], 'PAY_DENIED')
        && str_contains($result[1], 'HTTP_STATUS=503')
        && !str_contains($result[1], 'PAY_VIEW:')
        && !str_contains($result[1], 'SYNTHETIC_DB_UNAVAILABLE')
        && $result[2] === '';
    $assert($ok($run($valid)), 'valid gp2 only grants read-only checkout');
    $assert($unavailable($run($valid,['UC015_SYNTHETIC_READ_FAIL'=>'1'])),
        'WEB reader unavailable returns HTTP 503 without exposing DB exception');
    $assert($unavailable($run($valid,['UC015_SYNTHETIC_KEY'=>''])),
        'gp2 missing encryption key returns 503, not an invalid-link 400');
    $assert($unavailable($run($valid,['UC015_SYNTHETIC_NO_PARAM_ROW'=>'1'])),
        'gp2 no active key row returns 503');
    $assert($unavailable($run($legacy,['UC015_SYNTHETIC_KEY'=>''])),
        'legacy V1 missing encryption key returns 503, not invalid-link 400');
    $assert($unavailable($run($legacy,['UC015_SYNTHETIC_NO_PARAM_ROW'=>'1'])),
        'legacy V1 no active key row returns 503');
    $assert($unavailable($run($valid,['UC015_SYNTHETIC_NO_PARAM_ROW'=>'duplicate'])),
        'gp2 duplicated active key rows deny as temporary service failure');
    $assert($unavailable($run($legacy,['UC015_SYNTHETIC_NO_PARAM_ROW'=>'duplicate'])),
        'V1 duplicated active key rows deny before legacy token verification');
    $assert($unavailable($run($valid,['UC015_SYNTHETIC_NO_PARAM_ROW'=>'second_error'])),
        'gp2 second fetch error is not accepted as unique active key');
    $assert($unavailable($run($legacy,['UC015_SYNTHETIC_NO_PARAM_ROW'=>'second_error'])),
        'V1 second fetch error fails closed');

    $assert($unavailable($run($valid,['UC015_SYNTHETIC_NO_PARAM_ROW'=>'null'])),
        'gp2 nullable fetch returns 503 without leaking state');
    $assert($unavailable($run($legacy,['UC015_SYNTHETIC_NO_PARAM_ROW'=>'null'])),
        'legacy V1 nullable fetch returns 503');
    $assert($unavailable($run($valid,['UC015_SYNTHETIC_KEY'=>'  ' ])),
        'gp2 whitespace-only active key returns 503');
    $assert($unavailable($run($legacy,['UC015_SYNTHETIC_KEY'=>'  ' ])),
        'legacy V1 whitespace-only active key returns 503');
    $assert($denied($run($expired)), 'expired gp2 HTTP 400');
    $assert($denied($run($changed)), 'tampered gp2 HTTP 400');
    $assert($denied($run('gp2.not-valid')), 'malformed gp2 HTTP 400');
    $assert($ok($run($legacy)), 'V1 compatible while gp2 flag is OFF');
    $assert($denied($run($legacy,['SIF_GROUPED_PAYMENT_TOKEN_CUTOVER_ENABLED'=>'1'])), 'V1 denied without allowlist after opt-in');
    $assert($ok($run($legacy,[
        'SIF_GROUPED_PAYMENT_TOKEN_CUTOVER_ENABLED'=>'1',
        'GROUPED_PAYMENT_LEGACY_TOKEN_COMPAT'=>'1',
        'GROUPED_PAYMENT_LEGACY_TOKEN_COMPAT_UNTIL'=>(new DateTimeImmutable('tomorrow',new DateTimeZone('Europe/Madrid')))->format('Y-m-d'),
        'GROUPED_PAYMENT_LEGACY_TOKEN_SHA256_ALLOWLIST'=>hash('sha256',$legacy),
    ])), 'V1 exact-hash temporary allowlist');
    $assert($denied($run($legacy,[
        'SIF_GROUPED_PAYMENT_TOKEN_CUTOVER_ENABLED'=>'1',
        'GROUPED_PAYMENT_LEGACY_TOKEN_COMPAT'=>'1',
        'GROUPED_PAYMENT_LEGACY_TOKEN_COMPAT_UNTIL'=>'2000-01-01',
        'GROUPED_PAYMENT_LEGACY_TOKEN_SHA256_ALLOWLIST'=>hash('sha256',$legacy),
    ])), 'expired V1 cutoff HTTP 400');
    echo "UC-015 synthetic PAY read boundary: {$pass} PASS, 0 FAIL; no real DB, network or checkout\n";
} finally {
    $cleanup();
}
