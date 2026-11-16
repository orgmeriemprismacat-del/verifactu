<?php

declare(strict_types=1);

/**
 * Exercises the real AEAT incident CLI under synthetic local dependencies.
 * No MySQL, SMTP, AEAT SOAP or user data. Runs the unchanged source bytes
 * of the worker and the DEV redirect policy in a temporary private fixture.
 */
if (PHP_SAPI !== 'cli') exit(2);

$root = dirname(__DIR__);
$tmp = sys_get_temp_dir() . '/aeat-incident-web-qa-' . bin2hex(random_bytes(6));
foreach (['scripts', 'src/Service', 'config', 'private'] as $dir) {
    if (!mkdir($tmp . '/' . $dir, 0700, true)) {
        throw new RuntimeException('Cannot prepare AEAT test fixture');
    }
}
$passes = 0;
$check = static function (bool $condition, string $name) use (&$passes): void {
    if (!$condition) throw new RuntimeException('AEAT incident test failed: ' . $name);
    ++$passes;
};
try {
    copy($root . '/scripts/comvive-aeat-incident-mail.php',
        $tmp . '/scripts/comvive-aeat-incident-mail.php');
    copy($root . '/src/Service/AeatIncidentDevMailPolicy.php',
        $tmp . '/src/Service/AeatIncidentDevMailPolicy.php');
    copy($root . '/src/Service/PostPaymentCronResultRecorder.php',
        $tmp . '/src/Service/PostPaymentCronResultRecorder.php');
    file_put_contents($tmp . '/config/sif.php',
        '<?php return ["env" => getenv("SIF_ENV") ?: "development"];');
    file_put_contents($tmp . '/src/autoload.php', <<<'PHP'
<?php
require __DIR__ . '/Service/AeatIncidentDevMailPolicy.php';
require __DIR__ . '/Service/stubs.php';
PHP
);
    file_put_contents($tmp . '/src/Service/stubs.php', <<<'PHP'
<?php
namespace Prisma\Sif\Database {
    final class ConnectionFactory {
        public static function make(array $config): string { return 'fake-sif'; }
        public static function makeLegacy(array $config): string { return 'fake-web'; }
    }
}
namespace Prisma\Sif\Domain {
    final class UuidGenerator {}
}
namespace Prisma\Sif\Repository {
    final class NotificationOutboxRepository { public function __construct($uuid) {} }
}
namespace Prisma\Sif\Service {
    final class DiscountSecretaryLegacySmtpProfile {
        public function resolve($db, string $env): array {
            if ($db !== 'fake-web' || $env !== 'development') {
                throw new \RuntimeException('Wrong test database');
            }
            return [
                'host'=>'prisma.cat', 'port'=>587, 'security'=>'tls',
                'username'=>'secretaria@example.test', 'password'=>'synthetic',
                'from_email'=>'secretaria@example.test', 'from_name'=>'PrisMa',
                'reply_to'=>'secretaria@example.test',
            ];
        }
    }
    final class NotificationPhpMailerTransport {
        public function __construct(array $settings) {
            if (($settings['env'] ?? '') === 'development') {
                if (($settings['dev_test_recipient'] ?? '') !== getenv('AEAT_QA_EXPECTED')
                    || getenv('AEAT_QA_EXPECTED') === '') {
                    throw new \RuntimeException('Wrong QA destination');
                }
            }
            if (($settings['username'] ?? '') === ''
                || ($settings['password'] ?? '') === '') {
                throw new \RuntimeException('Missing SMTP source');
            }
        }
    }
    final class NotificationOutboxDeliveryService { public function __construct($uuid) {} }
    final class AeatIncidentMailNotifier {
        public function __construct($db, $outbox, $delivery, $transport, $env) {}
        public function planBatch(int $limit, bool $dry): array {
            $scenario = getenv('AEAT_STUB_SCENARIO');
            if ($scenario === 'idle') return ['ok'=>true, 'results'=>[]];
            if ($scenario === 'review') return ['ok'=>false, 'results'=>[['status'=>'REVIEW_REQUIRED']]];
            return ['ok'=>true, 'results'=>[['status'=>$dry?'READY':'QUEUED']]];
        }
        public function planResolvedBatch(int $limit, bool $dry): array {
            return ['ok'=>true, 'results'=>[]];
        }
        public function deliverBatch(int $limit, bool $real): array {
            if (getenv('AEAT_STUB_SCENARIO') === 'idle') return ['ok'=>true, 'results'=>[]];
            if (getenv('AEAT_STUB_SCENARIO') === 'ambiguous') {
                return ['ok'=>false, 'results'=>[['status'=>'AMBIGUOUS_REVIEW']]];
            }
            return ['ok'=>true, 'results'=>[['status'=>$real?'SENT':'SIMULATED_READY']]];
        }
    }
}
PHP
);

    $run = static function (array $override, array $args = []) use ($tmp): array {
        $env = array_replace($_ENV, [
            'SIF_ENV' => 'development',
            'SIF_AEAT_INCIDENT_MAIL_ENABLED' => '1',
            'SIF_NOTIFICATION_SMTP_ENABLED' => '0',
            'SIF_NOTIFICATION_ALLOW_PRODUCTION' => '0',
            'SIF_DEV_SMTP_TEST_RECIPIENT' => '',
            'WEB_DEV_SMTP_MODE' => 'redirect',
            'WEB_DEV_SMTP_TEST_RECIPIENT' => 'qa@example.test',
            'AEAT_QA_EXPECTED' => 'qa@example.test',
            'AEAT_STUB_SCENARIO' => 'normal',
        ], $override);
        $process = proc_open([PHP_BINARY, $tmp . '/scripts/comvive-aeat-incident-mail.php', ...$args],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $tmp, $env);
        if (!is_resource($process)) throw new RuntimeException('Cannot launch synthetic cron');
        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]); fclose($pipes[2]);
        $exit = proc_close($process);
        $file = $tmp . '/private/logs/aeat-incident-mail-last.json';
        $report = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
        return [$exit, $report, $stderr, json_decode($stdout, true)];
    };

    [$exit, $result, $error] = $run([]);
    $check($exit === 0 && $error === ''
        && ($result['status'] ?? null) === 'SUCCEEDED'
        && ($result['mode'] ?? null) === 'SMTP'
        && ($result['smtp_sent'] ?? null) === 1
        && ($result['worker_result']['mail']['incidents_checked'] ?? null) === 1
        && ($result['worker_result']['mail']['notification_deliveries_checked'] ?? null) === 1,
        'DEV WEB redirect delivers and records exact SMTP acceptance with SIF QA blank');

    foreach ([
        ['WEB_DEV_SMTP_MODE' => 'mock'],
        ['WEB_DEV_SMTP_MODE' => 'sink'],
        ['WEB_DEV_SMTP_MODE' => ''],
        ['WEB_DEV_SMTP_TEST_RECIPIENT' => ''],
        ['WEB_DEV_SMTP_TEST_RECIPIENT' => 'not-an-email'],
        ['WEB_DEV_SMTP_TEST_RECIPIENT' => "qa@example.test\n"],
        ['WEB_DEV_SMTP_MODE' => 'mock', 'SIF_DEV_SMTP_TEST_RECIPIENT' => 'other@example.test'],
    ] as $override) {
        [$exit, $result, $error] = $run($override);
        $check($exit === 1 && is_array($result)
            && ($result['status'] ?? null) === 'BLOCKED_OR_FAILED'
            && ($result['smtp_sent'] ?? null) === 0
            && ($result['worker_result']['stage'] ?? null) === 'SMTP_SOURCE'
            && str_contains($error, 'phase=SMTP_SOURCE'),
            'invalid WEB QA records a redacted failure before DB or SMTP');
    }

    [$exit, $result, $error] = $run(['SIF_AEAT_INCIDENT_MAIL_ENABLED' => '0']);
    $check($exit === 0 && ($result['status'] ?? null) === 'DISABLED'
        && ($result['smtp_sent'] ?? null) === 0,
        'worker-specific opt-in is recorded as disabled, not a success');
    [$exit, $result, $error] = $run([
        'WEB_DEV_SMTP_MODE'=>'', 'WEB_DEV_SMTP_TEST_RECIPIENT'=>'',
        'SIF_AEAT_INCIDENT_MAIL_ENABLED'=>'0',
    ], ['--dry-run']);
    $check($exit === 0 && ($result['mode'] ?? null) === 'DRY_RUN'
        && ($result['status'] ?? null) === 'DRY_RUN'
        && ($result['smtp_sent'] ?? null) === 0,
        'dry-run journal is explicit and does not claim an email was sent');

    [$exit, $result, $error] = $run(['SIF_ENV' => 'preproduction']);
    $check($exit === 1 && ($result['status'] ?? null) === 'BLOCKED_OR_FAILED'
        && ($result['smtp_sent'] ?? null) === 0
        && str_contains($error, 'phase=CONFIG_BOOTSTRAP'),
        'PRE retains generic SMTP release gate and records block');

    $json = (string) file_get_contents($tmp . '/private/logs/aeat-incident-mail-last.json');
    $check(!str_contains($json, 'qa@example.test')
        && !str_contains($json, 'secretaria@example.test')
        && !str_contains($json, 'synthetic')
        && !str_contains($json, 'fake-web'),
        'the private JSON never stores SMTP accounts, secrets or raw DB details');

    // Fail before even creating SIF/SMTP clients; the reporter is already armed.
    $configFile = $tmp . '/config/sif.php';
    $normalConfig = (string) file_get_contents($configFile);
    file_put_contents($configFile, '<?php throw new \RuntimeException("SECRET_CONFIG_FAILURE");');
    [$exit, $result] = $run([]);
    $check($exit === 1
        && ($result['worker_result']['stage'] ?? null) === 'CONFIG_BOOTSTRAP'
        && ($result['error_code'] ?? null) === 'CONFIG_BOOTSTRAP_FAILED'
        && ($result['smtp_sent'] ?? null) === 0
        && !str_contains((string) file_get_contents($tmp . '/private/logs/aeat-incident-mail-last.json'),
            'SECRET_CONFIG_FAILURE'),
        'configuration bootstrap errors are reported privately without leaking exceptions');
    file_put_contents($configFile, $normalConfig);

    [$exit, $result] = $run(['AEAT_STUB_SCENARIO' => 'idle']);
    $check($exit === 0 && ($result['status'] ?? null) === 'IDLE_NO_EMAIL'
        && ($result['smtp_sent'] ?? null) === 0
        && ($result['worker_result']['mail']['incidents_checked'] ?? null) === 0,
        'clean but empty incident batch never reports SMTP success');

    [$exit, $result] = $run(['AEAT_STUB_SCENARIO' => 'review']);
    $check($exit === 1 && ($result['status'] ?? null) === 'REVIEW_REQUIRED'
        && ($result['smtp_sent'] ?? null) === 0
        && ($result['worker_result']['mail']['review_required'] ?? null) === 1,
        'incident integrity failure is visible without generating any email');

    [$exit, $result] = $run(['AEAT_STUB_SCENARIO' => 'ambiguous']);
    $check($exit === 1 && ($result['status'] ?? null) === 'REVIEW_REQUIRED'
        && ($result['smtp_sent'] ?? null) === 0
        && ($result['worker_result']['mail']['smtp_ambiguous'] ?? null) === 1,
        'uncertain SMTP acceptance is never reported as delivered');

    echo "AEAT incident WEB QA synthetic CLI: {$passes} PASS / 0 FAIL (no network)\n";
} finally {
    $files = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($tmp, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($files as $file) {
        $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
    }
    rmdir($tmp);
}
