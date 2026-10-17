<?php
declare(strict_types=1);
/**
 * Real UC106 CampusPaymentSession::principal() on a synthetic Moodle config.
 * Verifies the runtime SIF_ENV/Moodle origin boundary before bootstrap.
 * No real Moodle, databases, HTTP, email or secrets. php -n supported.
 */
$repo = dirname(__DIR__, 2);
$tmp = sys_get_temp_dir() . '/uc106-campus-boundary-' . bin2hex(random_bytes(8));
if (!mkdir($tmp, 0700)) throw new RuntimeException('FIXTURE_UNAVAILABLE');
$write = static function (string $path, string $content): void {
    if (file_put_contents($path, $content) !== strlen($content)) {
        throw new RuntimeException('FIXTURE_UNAVAILABLE');
    }
};
$write($tmp . '/config.php', <<<'BOOT'
<?php
$GLOBALS['fixture_loaded'] = true;
$CFG = (object)['wwwroot' => getenv('FIXTURE_MOODLE_ORIGIN')];
$USER = (object)[
    'id' => getenv('FIXTURE_MOODLE_ID'),
    'username' => getenv('FIXTURE_USERNAME') ?: 'moodle.student',
    'suspended' => getenv('FIXTURE_SUSPENDED') === '1' ? 1 : 0,
];
function isloggedin(): bool { return getenv('FIXTURE_LOGGED_IN') === '1'; }
function isguestuser(): bool { return getenv('FIXTURE_GUEST') === '1'; }
if (getenv('FIXTURE_MUTATE_ENV') === '1') putenv('SIF_ENV=production');
if (getenv('FIXTURE_MUTATE_ORIGIN') === '1') {
    putenv('PRISMA_CAMPUS_EXPECTED_ORIGIN=https://campus.prisma.cat');
}
BOOT
);
$write($tmp . '/run.php', <<<'RUN'
<?php
require getenv('FIXTURE_ROOT') . '/web/inc/PrismaPayUrls.php';
require getenv('FIXTURE_ROOT') . '/intranet-alumne/inc/CampusPaymentSession.php';
$_SERVER['HTTP_HOST'] = getenv('FIXTURE_HTTP_HOST');
try {
    $principal = CampusPaymentSession::principal();
    echo json_encode(['ok' => true, 'principal' => $principal,
        'bootstrap' => !empty($GLOBALS['fixture_loaded'])], JSON_THROW_ON_ERROR);
} catch (Throwable $error) {
    echo json_encode(['ok' => false, 'status' => $error->getCode(),
        'bootstrap' => !empty($GLOBALS['fixture_loaded'])], JSON_THROW_ON_ERROR);
}
RUN
);
$environment = [
    'FIXTURE_ROOT' => $repo,
    'PRISMA_CAMPUS_CONFIG_FILE' => $tmp . '/config.php',
    'SIF_ENV' => 'development',
    'PRISMA_CAMPUS_EXPECTED_ORIGIN' => 'https://campus-dev.example.test',
    'FIXTURE_MOODLE_ORIGIN' => 'https://campus-dev.example.test',
    'FIXTURE_HTTP_HOST' => 'campus-dev.example.test',
    'FIXTURE_LOGGED_IN' => '1', 'FIXTURE_GUEST' => '0',
    'FIXTURE_SUSPENDED' => '0', 'FIXTURE_MOODLE_ID' => '19',
    'FIXTURE_USERNAME' => 'student.one',
    'FIXTURE_MUTATE_ENV' => '0', 'FIXTURE_MUTATE_ORIGIN' => '0',
];
$pass = 0;
$assert = static function (bool $valid, string $label) use (&$pass): void {
    if (!$valid) throw new RuntimeException('UC106 boundary FAIL: ' . $label);
    ++$pass;
};
$run = static function (array $overrides = []) use ($tmp, $environment): array {
    $env = array_replace(getenv(), $environment, $overrides);
    $process = proc_open([PHP_BINARY, '-n', $tmp . '/run.php'],
        [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, $env);
    if (!is_resource($process)) throw new RuntimeException('FIXTURE_UNAVAILABLE');
    $stdout = stream_get_contents($pipes[1]);
    $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[1]); fclose($pipes[2]);
    $status = proc_close($process);
    if ($status !== 0 || $stderr !== '') {
        throw new RuntimeException('UC106 fixture process failed: ' . $stderr);
    }
    return json_decode($stdout, true, 8, JSON_THROW_ON_ERROR);
};
$denied = static function (array $changes, bool $shouldLoad, string $label)
    use ($run, $assert): void {
    $result = $run($changes);
    $assert($result['ok'] === false && $result['bootstrap'] === $shouldLoad, $label);
    $assert(!isset($result['principal']), $label . ' has no student details');
};
try {
    $normal = $run();
    $assert($normal['ok'] === true && $normal['bootstrap'] === true,
        'DEV valid Moodle principal');
    $assert($normal['principal'] === ['origin' => 'https://campus-dev.example.test',
        'user_id' => '19', 'username' => 'student.one'],
        'Stable Moodle ID is not a WEB document-derived owner');
    foreach (['preproduction' => 'campus-pre.example.test',
              'test' => 'campus-test.example.test'] as $env => $host) {
        $result = $run(['SIF_ENV' => $env,
            'PRISMA_CAMPUS_EXPECTED_ORIGIN' => 'https://' . $host,
            'FIXTURE_MOODLE_ORIGIN' => 'https://' . $host,
            'FIXTURE_HTTP_HOST' => $host]);
        $assert($result['ok'] === true && $result['bootstrap'] === true,
            strtoupper($env) . ' isolated Moodle authorized');
    }
    $production = $run(['SIF_ENV' => 'production',
        'PRISMA_CAMPUS_EXPECTED_ORIGIN' => 'https://campus.prisma.cat',
        'FIXTURE_MOODLE_ORIGIN' => 'https://campus.prisma.cat',
        'FIXTURE_HTTP_HOST' => 'campus.prisma.cat']);
    $assert($production['ok'] === true && $production['bootstrap'] === true,
        'Canonical production Moodle and production channel retained');
    foreach (['development', 'test', 'preproduction'] as $env) {
        $denied(['SIF_ENV' => $env,
            'PRISMA_CAMPUS_EXPECTED_ORIGIN' => 'https://campus.prisma.cat'], false,
            'Cannot boot production campus from ' . $env . ' PAY channel');
    }
    foreach (['https://campus-dev.example.test',
              'https://campus-pre.example.test',
              'https://campus-test.example.test',
              'HTTPS://campus.prisma.cat'] as $origin) {
        $denied(['SIF_ENV' => 'production',
            'PRISMA_CAMPUS_EXPECTED_ORIGIN' => $origin], false,
            'Cannot boot noncanonical campus on production PAY');
    }
    $denied(['SIF_ENV' => 'production ',
        'PRISMA_CAMPUS_EXPECTED_ORIGIN' => 'https://campus-dev.example.test'], false,
        'Trimmed production SIF_ENV must not reach a nonproduction campus');
    $denied(['SIF_ENV' => ' development'], false,
        'Leading whitespace in environment rejected rather than normalized');
    $denied(['SIF_ENV' => 'preproduction '], false,
        'Trailing whitespace in environment rejected rather than normalized');
    $denied(['SIF_ENV' => 'local'], false, 'unknown environment rejected before bootstrap');
    $denied(['PRISMA_CAMPUS_EXPECTED_ORIGIN' => 'https://campus-dev.example.test',
        'FIXTURE_MOODLE_ORIGIN' => 'https://another.example.test'], true,
        'CFG->wwwroot must match configured HTTPS origin');
    $denied(['FIXTURE_HTTP_HOST' => 'campus-pre.example.test'], true,
        'Request host mismatch fails closed');
    $denied(['PRISMA_CAMPUS_EXPECTED_ORIGIN' => 'http://campus-dev.example.test',
        'FIXTURE_MOODLE_ORIGIN' => 'http://campus-dev.example.test'], false,
        'HTTP origin rejected');
    $denied(['PRISMA_CAMPUS_EXPECTED_ORIGIN' => 'https://campus-dev.example.test:443',
        'FIXTURE_MOODLE_ORIGIN' => 'https://campus-dev.example.test:443'], false,
        'Unexpected port rejected');
    $denied(['PRISMA_CAMPUS_EXPECTED_ORIGIN' => 'https://user@campus-dev.example.test',
        'FIXTURE_MOODLE_ORIGIN' => 'https://user@campus-dev.example.test'], false,
        'Credential-bearing origin rejected');
    $denied(['PRISMA_CAMPUS_EXPECTED_ORIGIN' => 'https://campus-dev.example.test/path',
        'FIXTURE_MOODLE_ORIGIN' => 'https://campus-dev.example.test/path'], false,
        'URL path rejected');
    foreach (['https://campus-dev.example.test/',
              'https://campus-dev.example.test?preview=1',
              'https://campus-dev.example.test#fragment',
              'https://campus..dev.example.test',
              'https://Campus-dev.example.test'] as $invalidOrigin) {
        $denied(['PRISMA_CAMPUS_EXPECTED_ORIGIN' => $invalidOrigin,
            'FIXTURE_MOODLE_ORIGIN' => $invalidOrigin], false,
            'Invalid campus origin is rejected before Moodle bootstrap');
    }
    $denied(['FIXTURE_MUTATE_ENV' => '1'], true,
        'Moodle config cannot change selected fiscal environment after bootstrap');
    $denied(['FIXTURE_MUTATE_ORIGIN' => '1'], true,
        'Moodle config cannot change selected campus origin after bootstrap');
    $denied(['FIXTURE_LOGGED_IN' => '0'], true, 'Unauthenticated Moodle denied');
    $denied(['FIXTURE_GUEST' => '1'], true, 'Guest Moodle denied');
    $denied(['FIXTURE_SUSPENDED' => '1'], true, 'Suspended Moodle account denied');
    $denied(['FIXTURE_MOODLE_ID' => '019'], true, 'Noncanonical stable Moodle ID denied');
    $denied(['FIXTURE_MOODLE_ID' => '0'], true, 'Nonpositive stable Moodle ID denied');
    $denied(['PRISMA_CAMPUS_CONFIG_FILE' => $tmp . '/absent.php'], false,
        'Absent Moodle config denied');
    // The production path policy must also reject a real PHP file inside
    // the portal before require_once; no untrusted public PHP may bootstrap.
    $publicPhp = $repo . '/intranet-alumne/meus-cursos.php';
    $denied(['PRISMA_CAMPUS_CONFIG_FILE' => $publicPhp], false,
        'Direct public portal PHP config rejected before bootstrap');
    $publicAlias = $tmp . '/public-config-alias.php';
    if (!symlink($publicPhp, $publicAlias)) {
        throw new RuntimeException('Symlink fixture unavailable');
    }
    $denied(['PRISMA_CAMPUS_CONFIG_FILE' => $publicAlias], false,
        'Symlink resolving into public portal rejected before bootstrap');
    echo "UC106 live campus boundary: $pass PASS / 0 FAIL (PHP CLI, synthetic Moodle)\n";
} finally {
    if (is_link($tmp . '/public-config-alias.php')) unlink($tmp . '/public-config-alias.php');
    unlink($tmp . '/config.php'); unlink($tmp . '/run.php'); rmdir($tmp);
}
