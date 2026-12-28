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
        '<?php return ["env" => getenv("SIF_ENV") ?: "development", "aeat"=>["send_enabled"=>getenv("SIF_AEAT_ENABLED")==="1"]];');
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
            // Synthetic constructor exceptions, never actual SMTP.
            if (getenv('AEAT_FAKE_SMTP_CONSTRUCTOR_FAILURE') === 'PHPMAILER') {
                throw new \RuntimeException('Private PHPMailer source is unavailable');
            }
            if (getenv('AEAT_FAKE_SMTP_CONSTRUCTOR_FAILURE') === 'FROM') {
                throw new \RuntimeException('Notification SMTP sender is invalid');
            }
            if (getenv('AEAT_FAKE_SMTP_CONSTRUCTOR_FAILURE') === 'UNCLASSIFIED') {
                throw new \RuntimeException('untrusted smtp credentials test fixture must not leak');
            }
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
    if (getenv('AEAT_FAKE_NOTIFIER_MISSING') !== '1'
        && getenv('AEAT_FAKE_NOTIFIER_LOAD_ERROR') === '') {
    final class AeatIncidentMailNotifier {
        public function __construct($db, $outbox, $delivery, $transport, $env) {
            if (getenv('AEAT_FAKE_NOTIFIER_CONSTRUCTOR_FAILURE') === '1') {
                throw new \RuntimeException('secret fixture must never be recorded');
            }
        }
        public function planBatch(int $limit, bool $dry): array {
            return ['ok'=>true, 'results'=>[['status'=>$dry?'READY':'QUEUED']]];
        }
        public function planResolvedBatch(int $limit, bool $dry): array {
            return ['ok'=>true, 'results'=>[]];
        }
        public function deliverBatch(int $limit, bool $real): array {
            return ['ok'=>true, 'results'=>[['status'=>$real?'SENT':'SIMULATED_READY']]];
        }
    }
    }
    if (getenv('AEAT_FAKE_NOTIFIER_LOAD_ERROR') !== '') {
        // Simulate a real autoloader failing *inside* class_exists().
        \spl_autoload_register(static function (string $requested): void {
            if ($requested !== AeatIncidentMailNotifier::class) {
                return;
            }
            $kind = getenv('AEAT_FAKE_NOTIFIER_LOAD_ERROR');
            if ($kind === 'PARSE') throw new \ParseError('secret parser fixture details');
            if ($kind === 'TYPE') throw new \TypeError('secret type fixture details');
            if ($kind === 'LINK') throw new \Error('secret link fixture details');
            throw new \RuntimeException('secret autoload fixture details');
        });
    }
}
PHP
);

    $run = static function (array $override, array $args = []) use ($tmp): array {
        $env = array_replace($_ENV, [
            'SIF_ENV' => 'development',
            'SIF_AEAT_INCIDENT_MAIL_ENABLED' => '1',
            'SIF_AEAT_ENABLED' => '1',
            'SIF_NOTIFICATION_SMTP_ENABLED' => '0',
            'SIF_NOTIFICATION_ALLOW_PRODUCTION' => '0',
            'SIF_DEV_SMTP_TEST_RECIPIENT' => '',
            'WEB_DEV_SMTP_MODE' => 'redirect',
            'WEB_DEV_SMTP_TEST_RECIPIENT' => 'qa@example.test',
            'AEAT_QA_EXPECTED' => 'qa@example.test',
            'AEAT_FAKE_SMTP_CONSTRUCTOR_FAILURE' => '',
            'AEAT_FAKE_NOTIFIER_MISSING' => '',
            'AEAT_FAKE_NOTIFIER_CONSTRUCTOR_FAILURE' => '',
            'AEAT_FAKE_NOTIFIER_LOAD_ERROR' => '',
        ], $override);
        $process = proc_open([PHP_BINARY, $tmp . '/scripts/comvive-aeat-incident-mail.php', ...$args],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $tmp, $env);
        if (!is_resource($process)) throw new RuntimeException('Cannot launch synthetic cron');
        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]); fclose($pipes[2]);
        return [proc_close($process), json_decode($stdout, true), $stderr];
    };

    $readReport = static function () use ($tmp): array {
        $path = $tmp . '/private/logs/aeat-incident-mail-last.json';
        if (!is_file($path)) throw new RuntimeException('Missing private AEAT mail report');
        $report = json_decode((string) file_get_contents($path), true);
        if (!is_array($report)) throw new RuntimeException('Invalid private AEAT mail report');
        return $report;
    };
    [$exit, $result, $error] = $run([]);
    $successReport = $readReport();
    $check(($successReport['status'] ?? null) === 'SUCCEEDED'
        && ($successReport['worker_result']['mail']['planned_events'] ?? null) === 1
        && ($successReport['worker_result']['mail']['notifications_queued'] ?? null) === 1
        && ($successReport['worker_result']['mail']['smtp_sent'] ?? null) === 1
        && !str_contains(json_encode($successReport, JSON_THROW_ON_ERROR), 'qa@example.test')
        && !str_contains(json_encode($successReport, JSON_THROW_ON_ERROR), 'synthetic'),
        'no-argument cron stores aggregate SMTP result without recipient or credentials');
    $check($exit === 0 && $error === '' && ($result['mode'] ?? null) === 'SMTP'
        && ($result['planned'] ?? null) === 1
        && ($result['delivery_checked'] ?? null) === 1,
        'DEV WEB redirect works with no SIF QA inbox and global SMTP=0');

    foreach ([
        ['PHPMAILER', 'AEAT_INCIDENT_MAIL_PHPMAILER_FILES_MISSING'],
        ['FROM', 'AEAT_INCIDENT_MAIL_SMTP_FROM_INVALID'],
        ['UNCLASSIFIED', 'AEAT_INCIDENT_MAIL_SMTP_TRANSPORT_FAILED'],
    ] as [$fixture, $expected]) {
        [$exit, $result, $error] = $run([
            'AEAT_FAKE_SMTP_CONSTRUCTOR_FAILURE' => $fixture,
        ]);
        $report = $readReport();
        $encoded = json_encode($report, JSON_THROW_ON_ERROR);
        $check($exit === 1 && $result === null
            && str_contains($error, 'phase=SMTP_TRANSPORT')
            && ($report['status'] ?? null) === 'BLOCKED'
            && ($report['error_code'] ?? null) === $expected
            && !str_contains($encoded, 'untrusted smtp credentials')
            && !str_contains($encoded, 'secretaria@example.test')
            && !str_contains($encoded, 'qa@example.test'),
            'constructor failure safely classified: ' . $fixture);
    }

    [$exit, $result, $error] = $run(['AEAT_FAKE_NOTIFIER_MISSING' => '1']);
    $missingReport = $readReport();
    $check($exit === 1 && $result === null
        && str_contains($error, 'phase=INCIDENT_NOTIFIER_FILE_MISSING')
        && ($missingReport['status'] ?? null) === 'BLOCKED'
        && ($missingReport['error_code'] ?? null) === 'AEAT_INCIDENT_MAIL_INCIDENT_NOTIFIER_FILE_MISSING_FAILED',
        'missing notifier PHP is identified without SMTP or fiscal operations');

    foreach ([
        ['PARSE', 'INCIDENT_NOTIFIER_PARSE_FAILED'],
        ['TYPE', 'INCIDENT_NOTIFIER_TYPE_FAILED'],
        ['LINK', 'INCIDENT_NOTIFIER_LINK_FAILED'],
        ['UNCLASSIFIED', 'INCIDENT_NOTIFIER_AUTOLOAD_EXCEPTION_FAILED'],
    ] as [$fakeError, $reasonSuffix]) {
        [$exit, $result, $error] = $run(['AEAT_FAKE_NOTIFIER_LOAD_ERROR' => $fakeError]);
        $report = $readReport();
        $json = json_encode($report, JSON_THROW_ON_ERROR);
        $check($exit === 1 && $result === null
            && ($report['status'] ?? null) === 'BLOCKED'
            && ($report['error_code'] ?? null) === 'AEAT_INCIDENT_MAIL_' . $reasonSuffix
            && !str_contains($json, 'secret ')
            && !str_contains($json, 'qa@example.test'),
            'notifier autoload failure has safe type-only reason: ' . $fakeError);
    }

    [$exit, $result, $error] = $run(['AEAT_FAKE_NOTIFIER_CONSTRUCTOR_FAILURE' => '1']);
    $constructorReport = $readReport();
    $check($exit === 1 && $result === null
        && str_contains($error, 'phase=INCIDENT_NOTIFIER_SETUP')
        && ($constructorReport['error_code'] ?? null) === 'AEAT_INCIDENT_MAIL_INCIDENT_NOTIFIER_SETUP_FAILED'
        && !str_contains(json_encode($constructorReport, JSON_THROW_ON_ERROR), 'secret fixture'),
        'notifier constructor failure remains private and separate from missing file');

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
        $blockedReport = $readReport();
        $check(($blockedReport['status'] ?? null) === 'BLOCKED'
            && ($blockedReport['error_code'] ?? null) === 'AEAT_INCIDENT_MAIL_SMTP_SOURCE_FAILED',
            'invalid DEV QA leaves an explicit private blocked reason');
        $check($exit === 1 && $result === null
            && str_contains($error, 'phase=SMTP_SOURCE'),
            'invalid or disabled WEB QA fails before DB or SMTP');
    }

    foreach (['0', ''] as $fiscalGate) {
        [$exit, $result, $error] = $run(['SIF_AEAT_ENABLED'=>$fiscalGate,
            'AEAT_FAKE_SMTP_CONSTRUCTOR_FAILURE'=>'UNCLASSIFIED']);
        $check($exit===0 && ($result['status']??null)==='DISABLED'
            && ($readReport()['error_code']??null)==='AEAT_SEND_DISABLED',
            'No fiscal incident SMTP with AEAT disabled or absent');
    }
    [$exit, $result, $error] = $run(['SIF_AEAT_INCIDENT_MAIL_ENABLED' => '0']);
    $disabledReport = $readReport();
    $check(($disabledReport['status'] ?? null) === 'BLOCKED'
        && ($disabledReport['error_code'] ?? null) === 'AEAT_INCIDENT_MAIL_DISABLED',
        'disabled cron records the blocker even when its exit code is zero');
    $check($exit === 0 && ($result['status'] ?? null) === 'DISABLED',
        'worker-specific opt-in remains mandatory');
    [$exit, $result, $error] = $run([
        'WEB_DEV_SMTP_MODE'=>'', 'WEB_DEV_SMTP_TEST_RECIPIENT'=>'',
        'SIF_AEAT_INCIDENT_MAIL_ENABLED'=>'0',
    ], ['--dry-run']);
    $check($exit === 0 && ($result['mode'] ?? null) === 'DRY_RUN'
        && ($readReport()['worker_result']['status'] ?? null) === 'DRY_RUN',
        'dry-run does not require SMTP credentials or QA destination');

    [$exit, $result, $error] = $run(['SIF_ENV' => 'preproduction']);
    $check($exit === 1 && $result === null
        && str_contains($error, 'phase=BOOTSTRAP')
        && ($readReport()['environment'] ?? null) === 'preproduction',
        'PRE retains generic SMTP release gate and reports actual environment');

    $manifest = json_decode((string) file_get_contents(
        $root . '/config/pay-domain-deployment.json'), true, 512, JSON_THROW_ON_ERROR);
    foreach (['scripts/comvive-aeat-incident-mail.php',
        'src/Service/AeatIncidentMailNotifier.php',
        'src/Service/AeatIncidentMailTemplate.php',
        'src/Service/AeatIncidentDevMailPolicy.php',
        'src/Service/PostPaymentCronResultRecorder.php'] as $required) {
        $check(count(array_filter($manifest['sifFiles'] ?? [],
            static fn(string $file): bool => $file === $required)) === 1,
            'PAY-DEV FTP manifest includes ' . $required);
    }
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
