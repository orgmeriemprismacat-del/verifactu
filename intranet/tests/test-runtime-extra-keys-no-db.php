<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/app/IntranetRuntimeEnvironment.php';
require_once dirname(__DIR__) . '/app/IntranetDevAccess.php';
require_once dirname(__DIR__) . '/app/InvoiceReadDatabaseConnection.php';

$keys = ['SIF_ENV','SIF_AEAT_ENABLED','SIF_FISCAL_QR_ENABLED','SIF_LEGACY_DB_USER','SIF_LEGACY_DB_DSN','SIF_LEGACY_DB_PASSWORD',
    'INTRA_UNRECOGNIZED_FEATURE_ENABLED','UC107_RECOVERY_PORTAL_HMAC_SECRET','PATH'];
$old = [];
foreach ($keys as $name) {
    $old[$name] = getenv($name);
    if ($name !== 'PATH') putenv($name);
}
$doc = $_SERVER['DOCUMENT_ROOT'] ?? null;
unset($_SERVER['DOCUMENT_ROOT']);
$file = tempnam(sys_get_temp_dir(), 'intra-runtime-');
$log = tempnam(sys_get_temp_dir(), 'intra-runtime-log-');
if ($file === false || $log === false) throw new RuntimeException('fixture unavailable');
$oldLog = ini_get('error_log');
ini_set('error_log', $log);
$count = 0;
$check = static function (bool $ok, string $label) use (&$count): void {
    if (!$ok) throw new LogicException($label);
    ++$count;
};
$reject = static function (string $contents, string $expected) use ($file, $check): void {
    file_put_contents($file, $contents);
    try {
        IntranetRuntimeEnvironment::load($file);
        throw new LogicException('invalid fixture accepted');
    } catch (RuntimeException $error) {
        $check($error->getMessage() === $expected, 'wrong diagnostic: ' . $expected);
        $check(getenv('SIF_ENV') === false, 'no partial environment export');
    }
};
try {
    $reject("SIF_ENV=development\nINTRA_UNKNOWN=1\nINTRA_UNKNOWN=0\n", 'INTRA_RUNTIME_KEYS_DUPLICATED');
    $reject("SIF_ENV=development\nSIF_ENV=test\n", 'INTRA_RUNTIME_KEYS_DUPLICATED');
    $reject("SIF_ENV=development\nINTRA_UNKNOWN=\"unterminated\n", 'INTRA_RUNTIME_INI_INVALID');
    $reject("[section]\nSIF_ENV=development\n", 'INTRA_RUNTIME_INI_INVALID');
    $reject("INTRA_UNKNOWN=1\n", 'INTRA_RUNTIME_REQUIRED_KEY_MISSING');
    $reject("SIF_ENV=production\n", 'INTRA_RUNTIME_DEV_FILE_REQUIRED');
    putenv('SIF_AEAT_ENABLED=0');
    file_put_contents($file, "SIF_ENV=development\nSIF_AEAT_ENABLED=1\n"
        . "SIF_FISCAL_QR_ENABLED=0\nSIF_LEGACY_DB_USER=\"synthetic-reader\"\n"
        . "INTRA_UNRECOGNIZED_FEATURE_ENABLED=1\n"
        . "UC107_RECOVERY_PORTAL_HMAC_SECRET=\"test-secret-must-not-log\"\nPATH=\"not-a-real-path\"\n");
    $check(IntranetRuntimeEnvironment::load($file), 'extra valid keys must not block');
    $check(getenv('SIF_ENV') === 'development', 'environment loaded');
    $check(getenv('SIF_AEAT_ENABLED') === '0', 'existing process setting wins');
    $check(getenv('SIF_FISCAL_QR_ENABLED') === '0', 'QR stays off');
    $check(getenv('SIF_LEGACY_DB_USER') === 'synthetic-reader', 'recognized key imported');
    $check(getenv('INTRA_UNRECOGNIZED_FEATURE_ENABLED') === false, 'unknown flag not imported');
    $check(getenv('UC107_RECOVERY_PORTAL_HMAC_SECRET') === false, 'foreign secret not imported');
    $check(getenv('PATH') === $old['PATH'], 'system variable not overwritten');
    $diagnose = new ReflectionMethod(IntranetDevAccess::class, 'accessErrorCode');
    $check($diagnose->invoke(null, new RuntimeException('INTRA_RUNTIME_KEYS_DUPLICATED'), 'scope')
        === 'DEV_ACCESS_RUNTIME_KEYS_DUPLICATED', 'specific public code');
    $check($diagnose->invoke(null, new RuntimeException('raw-secret-error'), 'login')
        === 'DEV_ACCESS_CONFIGURATION_OR_CONNECTION_FAILED', 'unknown throwable redacted');
    $reader = new class extends InvoiceReadDatabaseConnection {
        public bool $attempted = false;
        protected function configurationPrefix(): string { return 'SIF_LEGACY_DB'; }
        protected function developmentDatabase(): string { return 'web_dev'; }
        protected function testDatabase(): string { return 'test'; }
        public function connectarBD(): void {
            $this->attempted = true;
            throw new RuntimeException('raw-secret-error');
        }
    };
    $connect = new ReflectionMethod(IntranetDevAccess::class, 'connectLoginReader');
    try {
        $connect->invoke(null, $reader, 'SIF_LEGACY_DB');
        throw new LogicException('missing credentials accepted');
    } catch (RuntimeException $error) {
        $check($error->getMessage() === 'DEV_ACCESS_DATABASE_CONFIGURATION_INCOMPLETE', 'missing DB key code');
        $check(!$reader->attempted, 'no connection with missing keys');
    }
    putenv('SIF_LEGACY_DB_DSN=mysql:host=synthetic-host;dbname=web_dev');
    putenv('SIF_LEGACY_DB_PASSWORD=test-secret-must-not-log');
    try {
        $connect->invoke(null, $reader, 'SIF_LEGACY_DB');
        throw new LogicException('mock failed connection accepted');
    } catch (RuntimeException $error) {
        $check($error->getMessage() === 'DEV_ACCESS_DATABASE_CONNECTION_FAILED', 'DB failure code');
        $check($reader->attempted, 'connection was attempted on mock without DB');
    }
    $logged = file_get_contents($log);
    $check(str_contains($logged, 'SIF_LEGACY_DB_DSN,SIF_LEGACY_DB_PASSWORD'), 'missing key names logged');
    $check(str_contains($logged, 'INTRA_DEV_DATABASE_CONNECTION_FAILED prefix=SIF_LEGACY_DB'), 'connection family logged');
    $check(is_string($logged) && str_contains($logged, 'INTRA_RUNTIME_UNKNOWN_KEY_IGNORED name=INTRA_UNRECOGNIZED_FEATURE_ENABLED'), 'private warning');
    foreach (['test-secret-must-not-log','raw-secret-error','synthetic-reader','not-a-real-path'] as $value) {
        $check(!str_contains($logged, $value), 'no values in log');
    }
} finally {
    foreach ($old as $name => $value) putenv($name . ($value === false ? '' : '=' . $value));
    if ($doc !== null) $_SERVER['DOCUMENT_ROOT'] = $doc;
    ini_set('error_log', (string) $oldLog);
    @unlink($file);
    @unlink($log);
}
echo "INTRA private runtime: {$count} PASS (offline)\n";
