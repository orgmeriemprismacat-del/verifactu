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
foreach (['scripts', 'src/Service', 'config'] as $dir) {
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
        ], $override);
        $process = proc_open([PHP_BINARY, $tmp . '/scripts/comvive-aeat-incident-mail.php', ...$args],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $tmp, $env);
        if (!is_resource($process)) throw new RuntimeException('Cannot launch synthetic cron');
        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]); fclose($pipes[2]);
        return [proc_close($process), json_decode($stdout, true), $stderr];
    };

    [$exit, $result, $error] = $run([]);
    $check($exit === 0 && $error === '' && ($result['mode'] ?? null) === 'SMTP'
        && ($result['planned'] ?? null) === 1
        && ($result['delivery_checked'] ?? null) === 1,
        'DEV WEB redirect works with no SIF QA inbox and global SMTP=0');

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
        $check($exit === 1 && $result === null
            && str_contains($error, 'phase=SMTP_SOURCE'),
            'invalid or disabled WEB QA fails before DB or SMTP');
    }

    [$exit, $result, $error] = $run(['SIF_AEAT_INCIDENT_MAIL_ENABLED' => '0']);
    $check($exit === 0 && ($result['status'] ?? null) === 'DISABLED',
        'worker-specific opt-in remains mandatory');
    [$exit, $result, $error] = $run([
        'WEB_DEV_SMTP_MODE'=>'', 'WEB_DEV_SMTP_TEST_RECIPIENT'=>'',
        'SIF_AEAT_INCIDENT_MAIL_ENABLED'=>'0',
    ], ['--dry-run']);
    $check($exit === 0 && ($result['mode'] ?? null) === 'DRY_RUN',
        'dry-run does not require SMTP credentials or QA destination');

    [$exit, $result, $error] = $run(['SIF_ENV' => 'preproduction']);
    $check($exit === 1 && $result === null
        && str_contains($error, 'phase=BOOTSTRAP'),
        'PRE retains generic SMTP release gate');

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
