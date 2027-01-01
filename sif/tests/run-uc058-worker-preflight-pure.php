<?php

declare(strict_types=1);

/**
 * UC-058 real CLI source in a disposable fixture tree.
 * No real config, PDO driver, SMTP, PHPMailer, network or fiscal service.
 * Written for deferred execution: php sif/tests/run-uc058-worker-preflight-pure.php
 */
if (PHP_SAPI !== 'cli') {
    exit(1);
}

$source = file_get_contents(__DIR__ . '/../scripts/process-course-notification-outbox.php');
if (!is_string($source)) {
    throw new RuntimeException('Cannot read canonical COURSE worker');
}
$fixtureRoot = sys_get_temp_dir() . '/uc058-worker-' . bin2hex(random_bytes(8));
foreach (['scripts', 'src', 'config'] as $directory) {
    if (!mkdir($fixtureRoot . '/' . $directory, 0700, true)) {
        throw new RuntimeException('Cannot create isolated fixture tree');
    }
}
file_put_contents($fixtureRoot . '/scripts/worker.php', $source);
// The real worker renders the original PrisMa template even on dry-run;
// install that pure template inside the isolated fixture, never load the
// actual DB, SMTP service or production runtime.
mkdir($fixtureRoot . '/src/Service', 0700, true);
copy(__DIR__ . '/../src/Service/OriginalPaymentMailTemplate.php',
    $fixtureRoot . '/src/Service/OriginalPaymentMailTemplate.php');
copy(__DIR__ . '/../src/Service/CourseCampusMailPolicy.php',
    $fixtureRoot . '/src/Service/CourseCampusMailPolicy.php');
copy(__DIR__.'/../src/Service/CoursePaymentBillingRecipient.php', $fixtureRoot.'/src/Service/CoursePaymentBillingRecipient.php');
file_put_contents($fixtureRoot . '/config/sif.php', <<<'CONFIG'
<?php
return ['env' => getenv('UC058_FIXTURE_ENV') ?: 'test'];
CONFIG
);
file_put_contents($fixtureRoot . '/src/autoload.php', <<<'STUBS'
<?php
namespace Prisma\Sif\Exception {
    final class SifException extends \RuntimeException {
        public static function conflict(string $message): self { return new self($message, 409); }
        public static function validation(string $message): self { return new self($message, 422); }
    }
}
namespace Prisma\Sif\Domain {
    final class UuidGenerator {}
}
namespace Prisma\Sif\Tests\Uc058 {
    function event(string $name): void {
        file_put_contents((string) getenv('UC058_FIXTURE_EVENTS'), $name . "\n", FILE_APPEND);
    }
    final class FixturePdo extends \PDO {
        public function __construct(private bool $legacy = false) {}
        public function prepare(string $query, array $options = []): \PDOStatement|false {
            if (!preg_match('/^\s*SELECT\b/i', $query)) {
                event('WRITE_SQL');
                throw new \LogicException('Only fixture SELECT is allowed');
            }
            if (!$this->legacy && str_contains($query, 'FROM redsys_payment_intent')) {
                event('INTENT_SELECT');
                return new FixtureStatement(false, intent: true);
            }
            event($this->legacy ? 'WEB_SELECT' : 'SIF_SELECT');
            return new FixtureStatement(
                $this->legacy,
                str_contains($query, 'NEXT_ATTEMPT_AT'),
                !$this->legacy && str_contains($query, 'FROM payment_transaction'),
                !$this->legacy && str_contains($query, 'FROM course_payment_fiscal_link')
            );
        }
    }
    final class FixtureStatement extends \PDOStatement {
        private ?string $uuid = null;
        public function __construct(
            private bool $legacy,
            private bool $selector = false,
            private bool $payment = false,
            private bool $fiscalLink = false,
            private bool $intent = false
        ) {}
        public function execute(?array $params = null): bool {
            $this->uuid = isset($params[0]) ? (string) $params[0] : null;
            return true;
        }
        public function fetch(int $mode = \PDO::FETCH_DEFAULT,
            int $cursorOrientation = \PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed {
            $fixture = json_decode((string) file_get_contents(
                (string) getenv('UC058_FIXTURE_ROW')
            ), true, 512, JSON_THROW_ON_ERROR);
            if (isset($fixture['batch_rows'])) {
                $found = false;
                foreach ($fixture['batch_rows'] as $row) {
                    $key = $this->payment ? 'UUID_PAYMENT' : 'UUID_NOTIFICATION';
                    $matches = $this->fiscalLink
                        ? (json_decode((string) ($row['PAYLOAD_JSON'] ?? ''), true)['ds_order'] ?? null) === $this->uuid
                        : ($row[$key] ?? null) === $this->uuid;
                    if ($matches) {
                        $fixture = $row;
                        $found = true;
                        break;
                    }
                }
                if (!$found) { return false; }
            }
            // A real claim commits SENDING before the worker's second SELECT.
            $events = file((string) getenv('UC058_FIXTURE_EVENTS'),
                FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
            if ($this->payment) {
                if (getenv('UC058_FIXTURE_CHARGE_MISSING') === '1') {
                    return false;
                }
                $payload = json_decode((string) $fixture['PAYLOAD_JSON'], true);
                $chargeState = getenv('UC058_FIXTURE_CHARGE_STATE') ?: 'CONFIRMED';
                $postclaim = (string) getenv('UC058_FIXTURE_POSTCLAIM_CHARGE_STATE');
                if (in_array('CLAIM', $events, true) && $postclaim !== '') {
                    $chargeState = $postclaim;
                }
                return [
                    'TIPUS_MOVIMENT' => 'CHARGE',
                    'ESTAT' => $chargeState,
                    'DS_ORDER' => getenv('UC058_FIXTURE_CHARGE_ORDER') ?: '1234',
                    'IDPAG' => (string) ($payload['idpag'] ?? 12),
                    'IMPORT' => getenv('UC058_FIXTURE_CHARGE_AMOUNT') ?: '10.00',
                    'METODE' => 'REDSYS',
                ];
            }
            if ($this->fiscalLink) {
                if ($this->uuid !== '1234') {
                    throw new \LogicException('Fiscal link SELECT not bound to frozen DS_ORDER');
                }
                if (getenv('UC058_FIXTURE_LINK_MISSING') === '1') {
                    return false;
                }
                $payload = json_decode((string) $fixture['PAYLOAD_JSON'], true);
                $invoice = getenv('UC058_FIXTURE_LINK_INVOICE') ?: (string) ($fixture['UUID_FACTURA'] ?? '');
                $postclaimInvoice = (string) getenv('UC058_FIXTURE_POSTCLAIM_LINK_INVOICE');
                if (in_array('CLAIM', $events, true) && $postclaimInvoice !== '') {
                    $invoice = $postclaimInvoice;
                }
                return [
                    'ID_INSC' => getenv('UC058_FIXTURE_LINK_ID_INSC') ?: (string) ($payload['inscription_id'] ?? ''),
                    'IDPAG' => getenv('UC058_FIXTURE_LINK_IDPAG') ?: (string) ($payload['idpag'] ?? ''),
                    'UUID_FACTURA' => $invoice,
                    'UUID_PAYMENT' => getenv('UC058_FIXTURE_LINK_UUID_PAYMENT')
                        ?: (string) ($fixture['UUID_PAYMENT'] ?? ''),
                    'IMPORT' => getenv('UC058_FIXTURE_LINK_AMOUNT') ?: '10.00',
                ];
            }
            if (in_array('CLAIM', $events, true)) {
                $fixture['STATUS'] = 'SENDING';
                if (getenv('UC058_FIXTURE_POSTCLAIM_SIF_DRIFT') === '1') {
                    $payload = json_decode((string) $fixture['PAYLOAD_JSON'], true);
                    $payload['unexpected_change'] = 'post-claim';
                    $fixture['PAYLOAD_JSON'] = json_encode($payload, JSON_THROW_ON_ERROR);
                }
            }
            return $fixture;
        }
        public function fetchAll(int $mode = \PDO::FETCH_DEFAULT, mixed ...$args): array {
            if ($this->selector && $mode === \PDO::FETCH_COLUMN) {
                $fixture = json_decode((string) file_get_contents(
                    (string) getenv('UC058_FIXTURE_ROW')
                ), true, 512, JSON_THROW_ON_ERROR);
                return array_column(array_slice($fixture['batch_rows'] ?? [], 0, 20), 'UUID_NOTIFICATION');
            }
            if (!$this->intent) { throw new \LogicException('Unexpected fetchAll'); }
            $events = file((string) getenv('UC058_FIXTURE_EVENTS'),
                FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
            $email = in_array('CLAIM', $events, true)
                && (string) getenv('UC058_FIXTURE_POSTCLAIM_BILLING_EMAIL') !== ''
                ? (string) getenv('UC058_FIXTURE_POSTCLAIM_BILLING_EMAIL')
                : ((string) getenv('UC058_FIXTURE_EMAIL') ?: 'student@example.test');
            return [['IDPAG'=>12, 'SOURCE_TYPE'=>'CURS', 'SOURCE_ID'=>34,
                'SNAPSHOT_JSON'=>json_encode(['inscription'=>['ID'=>34], 'payment'=>['idpag'=>12],
                    'confirmed_billing'=>['name'=>'Prova Sintetica','email'=>$email]], JSON_THROW_ON_ERROR)]];
        }
    }
}
namespace Prisma\Sif\Database {
    final class ConnectionFactory {
        public static function make(array $config): \PDO {
            \Prisma\Sif\Tests\Uc058\event('SIF_OPEN');
            return new \Prisma\Sif\Tests\Uc058\FixturePdo();
        }
        public static function makeCronWebReader(array $config): \PDO { return self::makeLegacy($config); }
        public static function makeLegacy(array $config): \PDO {
            \Prisma\Sif\Tests\Uc058\event('WEB_OPEN');
            if (getenv('UC058_FIXTURE_STOP_AT_WEB') === '1') {
                throw new \LogicException('WEB_BOUNDARY_SENTINEL');
            }
            return new \Prisma\Sif\Tests\Uc058\FixturePdo(true);
        }
    }
}
namespace Prisma\Sif\Service {
    // This isolated worker probe intentionally tests SMTP/claim fences, not
    // the real signed bank source. The real evidence service is exercised
    // by run-uc058-original-course-full-template-no-db.php with fake PDO.
    final class CoursePaymentFiscalMailAttachment {
        public function prepare(\PDO $db, string $invoice, string $email, string $root): array {
            return ['ready'=>true,'name'=>'fixture.pdf','bytes'=>'%PDF-test','sha256'=>hash('sha256','%PDF-test')];
        }
    }
    final class PaymentResguardCopyPolicy {
        public static function address(string $env, bool $enabled): ?string { return null; }
    }
    final class WorkerSmtpProfile {
        public static function resolve(array $config, string $circuit): array {
            return ['from_name'=>'Test','from_email'=>'qa@example.test','reply_to'=>'qa@example.test'];
        }
    }
    final class CoursePaymentMailPresentation {
        public static function withoutWeb(array $payload): array { return $payload; }
        public function enrich(
            \PDO $sif, \PDO $web, array $payload, string $env
        ): array {
            \Prisma\Sif\Tests\Uc058\event('MAIL_PRESENTATION_READ');
            return $payload; // Actual rules have independent synthetic PDO tests.
        }
    }
    final class CoursePaymentMailEvidence {
        public function forConfirmed(
            \PDO $db, array $row, array $payload, string $email
        ): array {
            \Prisma\Sif\Tests\Uc058\event('MAIL_EVIDENCE_READ');
            return $payload;
        }
    }
    final class NotificationOutboxDeliveryService {
        public function __construct(mixed $uuids) {}
        public function claim(mixed ...$arguments): array {
            \Prisma\Sif\Tests\Uc058\event('CLAIM');
            if (getenv('UC058_FIXTURE_CLAIM_OK') === '1') {
                return [
                    'should_send' => true,
                    'status' => 'SENDING',
                    'uuid_delivery_attempt' => '55555555-5555-4555-8555-555555555555',
                ];
            }
            throw new \LogicException('Fixture configured to reject claim');
        }
        public function complete(mixed ...$arguments): array {
            \Prisma\Sif\Tests\Uc058\event('COMPLETE');
            if (getenv('UC058_FIXTURE_CLAIM_OK') === '1') {
                if (($arguments[3] ?? null) !== false
                    || ($arguments[5] ?? null) !== 'PRE_SEND_CONFLICT') {
                    throw new \LogicException('Pre-SMTP failure must complete as FAILED');
                }
                return ['status' => 'FAILED'];
            }
            throw new \LogicException('Fixture must never complete');
        }
    }
}
namespace Prisma\Mail {
    final class MailConfig {
        public static function applyTransport($mail, array $settings): void { $mail->isSMTP(); }
    }
}
namespace {
    require_once __DIR__ . '/Service/CoursePaymentBillingRecipient.php';
    require_once __DIR__ . '/Service/CourseCampusMailPolicy.php';
    require_once __DIR__ . '/Service/OriginalPaymentMailTemplate.php';
}
STUBS
);

// Synthetic vendor: accidental send can only hit this sentinel, never a socket.
mkdir($fixtureRoot . '/vendor/phpmailer/src', 0700, true);
file_put_contents($fixtureRoot . '/vendor/phpmailer/src/Exception.php', '<?php');
file_put_contents($fixtureRoot . '/vendor/phpmailer/src/SMTP.php', '<?php');
file_put_contents($fixtureRoot . '/vendor/phpmailer/src/PHPMailer.php', <<<'MAILER'
<?php
namespace PHPMailer\PHPMailer;
\Prisma\Sif\Tests\Uc058\event('PHPMAILER_LOAD');
#[\AllowDynamicProperties]
final class PHPMailer {
    public function __construct(bool $exceptions = false) {}
    public function isSMTP(): void {}
    public function isHTML(bool $enabled): void {}
    public function setFrom(string $email, string $name): bool { return true; }
    public function addReplyTo(string $email, string $name): bool { return true; }
    public function addAddress(string $email, string $name): bool {
        \Prisma\Sif\Tests\Uc058\event('MAIL_ADDRESS');
        return true;
    }
    public function addStringAttachment(string $bytes, string $name, string $encoding, string $type): bool {
        return $bytes === '%PDF-test' && $type === 'application/pdf';
    }
    public function addBCC(string $email, string $name = ''): bool {
        \Prisma\Sif\Tests\Uc058\event('MAIL_BCC');
        return true;
    }
    public function send(): bool {
        \Prisma\Sif\Tests\Uc058\event('SMTP_SEND');
        if (getenv('UC058_FIXTURE_SMTP_FALSE') === '1') {
            return false; // Simulates an ambiguous result after SMTP handoff.
        }
        throw new \LogicException('Synthetic transport must never send');
    }
}
MAILER
);
$uuid = '33333333-3333-4333-8333-333333333333';
$baseRow = [
    'UUID_NOTIFICATION' => $uuid,
    'IDEMPOTENCY_KEY' => 'NOTIFY|COURSE_PAYMENT_CONFIRMED|ORDER:1234',
    'CORRELATION_ID' => 'REDSYS|1234',
    'TEMPLATE_CODE' => 'COURSE_PAYMENT_CONFIRMED',
    'TEMPLATE_VERSION' => 'v1',
    'RECIPIENT_TYPE' => 'ALUMNE',
    'RECIPIENT_HASH' => hash('sha256', 'student@example.test'),
    'UUID_FACTURA' => '11111111-1111-4111-8111-111111111111',
    'UUID_PAYMENT' => '22222222-2222-4222-8222-222222222222',
    'STATUS' => 'PENDING',
    'PAYLOAD_JSON' => json_encode([
        'source_type'=>'CURS', 'recipient_resolution'=>'FROZEN_PAY_BILLING_EMAIL_HASH',
        'inscription_id' => 34, 'idpag' => 12, 'ds_order' => '1234',
        'course_title' => 'Curs sintetic', 'payment_amount' => '10.00',
        'num_visible' => 'F1-TEST-1', 'payment_status' => 'PARTIALLY_PAID',
        'remaining_after' => '90.00',
    ], JSON_THROW_ON_ERROR),
];
$passed = 0;
$failed = 0;
$run = static function (array $row, array $arguments, array $extraEnvironment = []) use (
    $fixtureRoot
): array {
    $rowPath = $fixtureRoot . '/row.json';
    $eventPath = $fixtureRoot . '/events.txt';
    file_put_contents($rowPath, json_encode($row, JSON_THROW_ON_ERROR));
    file_put_contents($eventPath, '');
    // Do not inherit any SIF/WEB/SMTP credentials from the invoking process.
    $environment = array_replace([
        'UC058_FIXTURE_ENV' => 'development',
        'UC058_FIXTURE_ROW' => $rowPath,
        'UC058_FIXTURE_EVENTS' => $eventPath,
        'UC058_FIXTURE_STOP_AT_WEB' => '0',
        'UC058_FIXTURE_EMAIL' => 'student@example.test',
        'UC058_FIXTURE_CLAIM_OK' => '0',
        'UC058_FIXTURE_POSTCLAIM_SIF_DRIFT' => '0',
        'UC058_FIXTURE_POSTCLAIM_BILLING_EMAIL' => '',
        'UC058_FIXTURE_SMTP_FALSE' => '0',
        'UC058_FIXTURE_CHARGE_MISSING' => '0',
        'UC058_FIXTURE_CHARGE_STATE' => 'CONFIRMED',
        'UC058_FIXTURE_CHARGE_ORDER' => '1234',
        'UC058_FIXTURE_CHARGE_AMOUNT' => '10.00',
        'UC058_FIXTURE_POSTCLAIM_CHARGE_STATE' => '',
        'UC058_FIXTURE_LINK_MISSING' => '0',
        'UC058_FIXTURE_LINK_ID_INSC' => '34',
        'UC058_FIXTURE_LINK_IDPAG' => '',
        'UC058_FIXTURE_LINK_UUID_PAYMENT' => '',
        'UC058_FIXTURE_LINK_INVOICE' => '',
        'UC058_FIXTURE_LINK_AMOUNT' => '10.00',
        'UC058_FIXTURE_POSTCLAIM_LINK_INVOICE' => '',
        // This is an isolated, no-socket fixture. Real SMTP remains untested.
        'SIF_NOTIFICATION_SMTP_ENABLED' => '1',
        'SIF_NOTIFICATION_ALLOW_PRODUCTION' => '0',
    ], $extraEnvironment);
    $pipes = [];
    $process = proc_open(
        array_merge([PHP_BINARY, $fixtureRoot . '/scripts/worker.php'], $arguments),
        [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
        $pipes,
        $fixtureRoot,
        $environment
    );
    if (!is_resource($process)) {
        throw new RuntimeException('Cannot start isolated PHP fixture');
    }
    fclose($pipes[0]);
    $stdout = stream_get_contents($pipes[1]);
    $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $exit = proc_close($process);
    $events = file($eventPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
    $result = json_decode((string) $stdout, true);
    return [$exit, $result, $events, $stderr];
};
$check = static function (string $name, callable $case) use (&$passed, &$failed): void {
    try {
        $case();
        echo "[PASS] {$name}\n";
        $passed++;
    } catch (Throwable $exception) {
        echo "[FAIL] {$name}: ", $exception->getMessage(), "\n";
        $failed++;
    }
};
$expect = static function (bool $condition, string $message): void {
    if (!$condition) { throw new RuntimeException($message); }
};
try {
    foreach (['v2', '', null, 1, true, ' v1 '] as $version) {
        $check('unsupported version ' . json_encode($version), static function () use (
            $baseRow, $version, $run, $expect, $uuid
        ): void {
            $row = $baseRow;
            $row['TEMPLATE_VERSION'] = $version;
            [$exit, $result, $events] = $run($row, [$uuid],
                ['UC058_FIXTURE_STOP_AT_WEB' => '1']);
            $expect($exit === 1 && ($result['status'] ?? '') === 'ERROR', 'Expected controlled failure');
            $expect($events === ['SIF_OPEN', 'SIF_SELECT'], 'Unsupported version reached WEB or delivery');
        });
    }
    $check('supported v1 reaches existing WEB boundary', static function () use (
        $baseRow, $run, $expect, $uuid
    ): void {
        [$exit, $result, $events] = $run($baseRow, [$uuid],
            ['UC058_FIXTURE_STOP_AT_WEB' => '1']);
        $expect($exit === 1 && ($result['status'] ?? '') === 'ERROR', 'Expected missing DEV recipient to block after optional WEB lookup');
        $expect($events === ['SIF_OPEN', 'SIF_SELECT', 'INTENT_SELECT', 'SIF_SELECT',
            'SIF_SELECT', 'MAIL_EVIDENCE_READ', 'WEB_OPEN'], 'Supported version was not dispatched');
    });
    foreach (['SENT', 'SENDING', 'FAILED', 'CANCELLED'] as $status) {
        $check('historical terminal ' . $status, static function () use (
            $baseRow, $status, $run, $expect, $uuid
        ): void {
            $row = $baseRow;
            $row['STATUS'] = $status;
            $row['TEMPLATE_VERSION'] = 'historical-version';
            // A terminal lookup observes old rows, never authorizes a send.
            $row['UUID_FACTURA'] = null;
            $row['UUID_PAYMENT'] = null;
            [$exit, $result, $events] = $run($row, [$uuid],
                ['UC058_FIXTURE_ENV' => 'test']);
            $expect($exit === 0 && ($result['status'] ?? '') === $status, 'Terminal lookup changed');
            $expect($events === ['SIF_OPEN', 'SIF_SELECT'], 'Terminal query reached WEB or delivery');
        });
    }
    $check('future PENDING lookup needs no WEB or SMTP config', static function () use (
        $baseRow, $run, $expect, $uuid
    ): void {
        $future = $baseRow;
        $future['NEXT_ATTEMPT_AT'] = '9999-12-31 23:59:59.999999';
        [$exit, $result, $events] = $run($future, [$uuid], [
            'UC058_FIXTURE_ENV' => 'test',
            'SIF_NOTIFICATION_SMTP_ENABLED' => '0',
        ]);
        $expect($exit === 0 && ($result['status'] ?? '') === 'PENDING'
            && ($result['reason'] ?? '') === 'NOT_DUE_YET',
            'Future PENDING should be a read-only status lookup');
        $expect($events === ['SIF_OPEN', 'SIF_SELECT'],
            'Future PENDING reached WEB, SMTP or claim');
    });
    foreach (['UUID_FACTURA', 'UUID_PAYMENT'] as $field) {
        $check('PENDING missing ' . $field . ' fails before WEB', static function () use (
            $baseRow, $run, $expect, $uuid, $field
        ): void {
            $missing = $baseRow;
            $missing[$field] = null;
            [$exit, $result, $events] = $run($missing, [$uuid], [
                'UC058_FIXTURE_ENV' => 'development',
            ]);
            $expect($exit === 1 && ($result['reason'] ?? '') === 'PRECLAIM_FAILED',
                'Missing fiscal identity in PENDING allowed delivery');
            $expect($events === ['SIF_OPEN', 'SIF_SELECT'],
                'Incomplete PENDING row reached WEB or claim');
        });
    }
    $check('future PENDING dry-run still validates only template/recipient', static function () use (
        $baseRow, $run, $expect, $uuid
    ): void {
        $future = $baseRow;
        $future['NEXT_ATTEMPT_AT'] = '9999-12-31 23:59:59.999999';
        [$exit, $result, $events] = $run($future, [$uuid, '--dry-run'], [
            'UC058_FIXTURE_ENV' => 'test',
            'SIF_NOTIFICATION_SMTP_ENABLED' => '0',
        ]);
        $expect($exit === 0 && ($result['status'] ?? '') === 'DRY_RUN_READY',
            'Future PENDING dry-run was treated as delivery');
        $expect($events === ['SIF_OPEN', 'SIF_SELECT', 'INTENT_SELECT'],
            'Read-only future dry-run changed DB or SMTP state');
    });
    foreach (['development', 'test', 'local'] as $environment) {
        $check('dry-run without SMTP in ' . $environment, static function () use (
            $baseRow, $environment, $run, $expect, $uuid
        ): void {
            [$exit, $result, $events] = $run($baseRow, [$uuid, '--dry-run'],
                ['UC058_FIXTURE_ENV' => $environment]);
            $expect($exit === 0 && ($result['status'] ?? '') === 'DRY_RUN_READY', 'Dry-run did not complete');
            $expect(($result['transport_verified'] ?? null) === false, 'Dry-run claimed SMTP validation');
            $expect(($result['smtp_attempted'] ?? null) === false, 'Dry-run claimed SMTP attempt');
            $expect(($result['delivery_attempt_created'] ?? null) === false, 'Dry-run created an attempt');
            $expect($events === ['SIF_OPEN', 'SIF_SELECT', 'INTENT_SELECT'], 'Unexpected dry-run side effect');
            $expect(!str_contains(json_encode($result), 'student@example.test'), 'Dry-run disclosed email');
        });
    }
    $check('dry-run rejects recipient mismatch', static function () use (
        $baseRow, $run, $expect, $uuid
    ): void {
        [$exit, $result, $events] = $run($baseRow, ['--dry-run', $uuid],
            ['UC058_FIXTURE_EMAIL' => 'different@example.test']);
        $expect($exit === 1 && ($result['status'] ?? '') === 'ERROR', 'Hash mismatch accepted');
        $expect(!in_array('CLAIM', $events, true), 'Hash mismatch claimed an attempt');
    });
    $check('test send remains blocked before WEB', static function () use (
        $baseRow, $run, $expect, $uuid
    ): void {
        [$exit, $result, $events] = $run($baseRow, [$uuid], ['UC058_FIXTURE_ENV' => 'test']);
        $expect($exit === 1 && ($result['status'] ?? '') === 'ERROR', 'TEST send was not blocked');
        $expect($events === ['SIF_OPEN', 'SIF_SELECT'], 'TEST send reached WEB');
    });
    $check('SMTP opt-in missing blocks before WEB and claim', static function () use (
        $baseRow, $run, $expect, $uuid
    ): void {
        [$exit, $result, $events] = $run($baseRow, [$uuid],
            ['SIF_NOTIFICATION_SMTP_ENABLED' => '0']);
        $expect($exit === 1 && ($result['status'] ?? '') === 'ERROR',
            'Missing SMTP opt-in not denied');
        $expect($events === ['SIF_OPEN', 'SIF_SELECT'],
            'Missing SMTP opt-in reached WEB, claim or SMTP');
    });
    foreach (['preproduction', 'production'] as $environment) {
        $check($environment . ' requires independent opt-in', static function () use (
            $baseRow, $run, $expect, $uuid, $environment
        ): void {
            [$exit, $result, $events] = $run($baseRow, [$uuid], [
                'UC058_FIXTURE_ENV' => $environment,
                'SIF_NOTIFICATION_ALLOW_PRODUCTION' => '0',
            ]);
            $expect($exit === 1 && ($result['status'] ?? '') === 'ERROR',
                'Release opt-in absent yet SMTP permitted');
            $expect($events === ['SIF_OPEN', 'SIF_SELECT'],
                'PRE/PROD guard reached WEB or delivery');
            [$exit, $result, $events] = $run($baseRow, [$uuid], [
                'UC058_FIXTURE_ENV' => $environment,
                'SIF_NOTIFICATION_ALLOW_PRODUCTION' => '1',
                'UC058_FIXTURE_STOP_AT_WEB' => '1',
            ]);
            $expect($exit === 1 && ($result['status'] ?? '') === 'ERROR',
                'Allowed mode did not hit the synthetic claim rejection');
            $expect($events === ['SIF_OPEN', 'SIF_SELECT', 'INTENT_SELECT', 'SIF_SELECT',
                'SIF_SELECT', 'MAIL_EVIDENCE_READ', 'WEB_OPEN', 'PHPMAILER_LOAD', 'MAIL_ADDRESS', 'CLAIM'],
                'Optional WEB outage did not stop at the synthetic claim');
        });
    }
    $check('malformed UUID rejected before database', static function () use (
        $baseRow, $run, $expect
    ): void {
        [$exit, , $events] = $run($baseRow, ['------------------------------------']);
        $expect($exit === 1 && $events === [],
            'Malformed 36-character UUID reached database');
    });
    $check('unknown CLI option rejected before DB', static function () use (
        $baseRow, $run, $expect
    ): void {
        [$exit, $result, $events] = $run($baseRow, ['--unknown']);
        $expect($exit === 1 && $events === [], 'Unknown option reached DB');
    });
    $check('bad PENDING does not block next dry-run in bounded batch', static function () use (
        $baseRow, $run, $expect
    ): void {
        $bad = $baseRow;
        $bad['TEMPLATE_VERSION'] = 'v2';
        $good = $baseRow;
        $good['UUID_NOTIFICATION'] = '44444444-4444-4444-8444-444444444444';
        [$exit, $result, $events] = $run(['batch_rows' => [$bad, $good]], ['--dry-run']);
        $expect($exit === 1 && ($result['status'] ?? '') === 'BATCH_COMPLETED', 'Batch did not finish with error report');
        $expect(($result['processed'] ?? null) === 2 && ($result['failed'] ?? null) === 1, 'Incorrect batch accounting');
        $expect(($result['results'][0]['reason'] ?? '') === 'PRECLAIM_FAILED', 'First failure not reported');
        $expect(($result['results'][1]['status'] ?? '') === 'DRY_RUN_READY', 'Second row was blocked');
        $expect(!in_array('CLAIM', $events, true) && !in_array('WRITE_SQL', $events, true), 'Batch changed delivery state');
    });
    foreach ([
        'CHARGE absent' => ['UC058_FIXTURE_CHARGE_MISSING' => '1'],
        'CHARGE not confirmed' => ['UC058_FIXTURE_CHARGE_STATE' => 'PENDING'],
        'CHARGE other order' => ['UC058_FIXTURE_CHARGE_ORDER' => '9999'],
        'CHARGE other amount' => ['UC058_FIXTURE_CHARGE_AMOUNT' => '10.01'],
    ] as $name => $invalidCharge) {
        $check('preclaim rejects ' . $name, static function () use (
            $baseRow, $run, $expect, $uuid, $invalidCharge
        ): void {
            [$exit, $result, $events] = $run($baseRow, [$uuid], $invalidCharge);
            $expect($exit === 1 && ($result['reason'] ?? '') === 'PRECLAIM_FAILED',
                'Invalid SIF receipt was not blocked before claim');
            $expect(count(array_filter($events, static fn(string $s): bool =>
                $s === 'SIF_SELECT')) === 2, 'Expected outbox + CHARGE SELECT');
            $expect(!in_array('CLAIM', $events, true)
                && !in_array('SMTP_SEND', $events, true)
                && !in_array('WRITE_SQL', $events, true),
                'Invalid CHARGE caused delivery side effects');
        });
    }
    foreach ([
        'fiscal link absent' => ['UC058_FIXTURE_LINK_MISSING' => '1'],
        'foreign inscription' => ['UC058_FIXTURE_LINK_ID_INSC' => '999'],
        'foreign IDPAG' => ['UC058_FIXTURE_LINK_IDPAG' => '999'],
        'foreign payment' => ['UC058_FIXTURE_LINK_UUID_PAYMENT' => 'cccccccc-cccc-4ccc-8ccc-cccccccccccc'],
        'foreign invoice' => ['UC058_FIXTURE_LINK_INVOICE' => 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa'],
        'fiscal amount mismatch' => ['UC058_FIXTURE_LINK_AMOUNT' => '10.01'],
    ] as $name => $invalidLink) {
        $check('preclaim rejects ' . $name, static function () use (
            $baseRow, $run, $expect, $uuid, $invalidLink
        ): void {
            [$exit, $result, $events] = $run($baseRow, [$uuid], $invalidLink);
            $expect($exit === 1 && ($result['reason'] ?? '') === 'PRECLAIM_FAILED',
                'Invalid fiscal receipt link was not blocked before claim');
            $expect(count(array_filter($events, static fn(string $event): bool =>
                $event === 'SIF_SELECT')) === 3,
                'Expected outbox, confirmed CHARGE and fiscal link SELECTs');
            $expect(!in_array('CLAIM', $events, true)
                && !in_array('SMTP_SEND', $events, true)
                && !in_array('WRITE_SQL', $events, true),
                'Invalid fiscal receipt link caused side effects');
        });
    }
    $check('dry-run deliberately does not certify the SIF CHARGE', static function () use (
        $baseRow, $run, $expect, $uuid
    ): void {
        [$exit, $result, $events] = $run($baseRow, [$uuid, '--dry-run'],
            ['UC058_FIXTURE_CHARGE_MISSING' => '1']);
        $expect($exit === 0 && ($result['status'] ?? '') === 'DRY_RUN_READY'
            && ($result['readiness_scope'] ?? '') === 'TEMPLATE_AND_RECIPIENT_ONLY',
            'Dry-run misleadingly checks monetary delivery');
        $expect(count(array_filter($events, static fn(string $s): bool =>
            $s === 'SIF_SELECT')) === 1, 'Dry-run unexpectedly queried money');
    });
    $check('failure at claim stops before second message', static function () use (
        $baseRow, $run, $expect
    ): void {
        $next = $baseRow;
        $next['UUID_NOTIFICATION'] = '44444444-4444-4444-8444-444444444444';
        [$exit, $result, $events] = $run(['batch_rows' => [$baseRow, $next]], [], [
            'SIF_SMTP_HOST' => 'smtp.example.test',
            'SIF_SMTP_PORT' => '587',
            'SIF_SMTP_USERNAME' => 'synthetic',
            'SIF_SMTP_PASSWORD' => 'synthetic-not-a-secret',
            'SIF_SMTP_FROM_EMAIL' => 'qa@example.test',
            'SIF_DEV_SMTP_TEST_RECIPIENT' => 'qa@example.test',
        ]);
        $expect($exit === 1 && ($result['status'] ?? '') === 'BATCH_STOPPED', 'Claim failure did not stop batch');
        $expect(($result['processed'] ?? null) === 1, 'Second row was processed after claim failure');
        $expect(count(array_filter($events, static fn ($event): bool => $event === 'CLAIM')) === 1, 'Unexpected claim count');
        $expect(!in_array('SMTP_SEND', $events, true), 'SMTP send escaped claim failure');
    });
    // The stub never connects to a socket. These cases exercise the actual
    // CLI worker with a synthetic successful claim and second SIF/WEB/fiscal checks.
    $smtpFixture = [
        'UC058_FIXTURE_CLAIM_OK' => '1',
        'SIF_SMTP_HOST' => 'smtp.example.test',
        'SIF_SMTP_PORT' => '587',
        'SIF_SMTP_USERNAME' => 'synthetic',
        'SIF_SMTP_PASSWORD' => 'synthetic-not-a-secret',
        'SIF_SMTP_FROM_EMAIL' => 'qa@example.test',
        'SIF_DEV_SMTP_TEST_RECIPIENT' => 'qa@example.test',
    ];
    $check('postclaim CHARGE drift completes FAILED before SMTP', static function () use (
        $baseRow, $run, $expect, $uuid, $smtpFixture
    ): void {
        [$exit, $result, $events] = $run($baseRow, [$uuid],
            $smtpFixture + ['UC058_FIXTURE_POSTCLAIM_CHARGE_STATE' => 'PENDING']);
        $expect($exit === 1 && ($result['reason'] ?? '') === 'PRE_SEND_CONFLICT_REQUIRES_REVIEW',
            'Stale SIF CHARGE was not rejected postclaim');
        $expect(in_array('CLAIM', $events, true)
            && in_array('COMPLETE', $events, true),
            'Known pre-SMTP CHARGE drift not recorded as failure');
        $expect(count(array_filter($events, static fn(string $s): bool =>
            $s === 'SIF_SELECT')) === 5,
            'Missing preclaim fiscal proof or postclaim CHARGE read');
        $expect(!in_array('SMTP_SEND', $events, true),
            'CHARGE drift reached SMTP');
    });
    $check('postclaim fiscal link drift completes FAILED before SMTP', static function () use (
        $baseRow, $run, $expect, $uuid, $smtpFixture
    ): void {
        [$exit, $result, $events] = $run($baseRow, [$uuid],
            $smtpFixture + [
                'UC058_FIXTURE_POSTCLAIM_LINK_INVOICE' => 'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb',
            ]);
        $expect($exit === 1
            && ($result['reason'] ?? '') === 'PRE_SEND_CONFLICT_REQUIRES_REVIEW',
            'Changed fiscal link was not rejected after claim');
        $expect(in_array('CLAIM', $events, true) && in_array('COMPLETE', $events, true),
            'Known pre-SMTP fiscal discrepancy did not journal failure');
        $expect(count(array_filter($events, static fn(string $event): bool =>
            $event === 'SIF_SELECT')) === 6,
            'Missing second fiscal link lookup before SMTP');
        $expect(!in_array('SMTP_SEND', $events, true),
            'Foreign fiscal invoice reached SMTP');
    });
    $check('postclaim SIF drift completes FAILED before SMTP', static function () use (
        $baseRow, $run, $expect, $uuid, $smtpFixture
    ): void {
        [$exit, $result, $events] = $run($baseRow, [$uuid],
            $smtpFixture + ['UC058_FIXTURE_POSTCLAIM_SIF_DRIFT' => '1']);
        $expect($exit === 1 && ($result['reason'] ?? '') === 'PRE_SEND_CONFLICT_REQUIRES_REVIEW',
            'SIF postclaim drift was not blocked');
        $expect(in_array('CLAIM', $events, true) && in_array('COMPLETE', $events, true),
            'SIF drift did not journal a known pre-SMTP failure');
        $expect(!in_array('SMTP_SEND', $events, true), 'SIF drift reached SMTP');
    });
    $check('postclaim billing recipient drift completes FAILED before SMTP', static function () use (
        $baseRow, $run, $expect, $uuid, $smtpFixture
    ): void {
        [$exit, $result, $events] = $run($baseRow, [$uuid],
            $smtpFixture + ['UC058_FIXTURE_POSTCLAIM_BILLING_EMAIL' => 'changed@example.test']);
        $expect($exit === 1 && ($result['reason'] ?? '') === 'PRE_SEND_CONFLICT_REQUIRES_REVIEW',
            'Billing recipient drift was not blocked');
        $expect(in_array('CLAIM', $events, true) && in_array('COMPLETE', $events, true),
            'Billing drift did not journal a known pre-SMTP failure');
        $expect(!in_array('SMTP_SEND', $events, true), 'Billing drift reached SMTP');
    });
    $check('stable postclaim reaches only synthetic ambiguous SMTP sentinel', static function () use (
        $baseRow, $run, $expect, $uuid, $smtpFixture
    ): void {
        [$exit, $result, $events] = $run($baseRow, [$uuid], $smtpFixture);
        $expect($exit === 2 && ($result['reason'] ?? '') === 'SMTP_OUTCOME_AMBIGUOUS_REQUIRES_REVIEW',
            'Stable postclaim was not routed to the synthetic SMTP sentinel');
        $expect(count(array_filter($events,
            static fn(string $event): bool => $event === 'SMTP_SEND')) === 1,
            'Synthetic mailer was not invoked exactly once');
        $expect(!in_array('COMPLETE', $events, true), 'Ambiguous SMTP was completed');
        $expect(count(array_filter($events, static fn(string $s): bool =>
            $s === 'SIF_SELECT')) === 6,
            'Successful SMTP fixture must inspect outbox, CHARGE and fiscal link twice');
    });
    $check('SMTP false after handoff stays SENDING ambiguous', static function () use (
        $baseRow, $run, $expect, $uuid, $smtpFixture
    ): void {
        [$exit, $result, $events] = $run($baseRow, [$uuid],
            $smtpFixture + ['UC058_FIXTURE_SMTP_FALSE' => '1']);
        $expect($exit === 2 && ($result['status'] ?? '') === 'SENDING'
            && ($result['reason'] ?? '') === 'SMTP_OUTCOME_AMBIGUOUS_REQUIRES_REVIEW',
            'False SMTP result was treated as definitive failure');
        $expect(count(array_filter($events, static fn(string $s): bool =>
            $s === 'SMTP_SEND')) === 1, 'False result did not invoke one sentinel');
        $expect(!in_array('COMPLETE', $events, true),
            'False posthandoff must never complete as FAILED or SENT');
    });
    $check('empty batch is idle', static function () use ($run, $expect): void {
        [$exit, $result, $events] = $run(['batch_rows' => []], ['--dry-run']);
        $expect($exit === 0 && ($result['status'] ?? '') === 'IDLE', 'Empty batch not idle');
    });
} finally {
    foreach (['scripts/worker.php', 'src/autoload.php',
        'src/Service/OriginalPaymentMailTemplate.php',
        'src/Service/CourseCampusMailPolicy.php', 'src/Service/CoursePaymentBillingRecipient.php',
        'config/sif.php', 'row.json', 'events.txt',
        'vendor/phpmailer/src/Exception.php', 'vendor/phpmailer/src/SMTP.php',
        'vendor/phpmailer/src/PHPMailer.php'] as $file) {
        if (is_file($fixtureRoot . '/' . $file)) { unlink($fixtureRoot . '/' . $file); }
    }
    foreach (['vendor/phpmailer/src', 'vendor/phpmailer', 'vendor', 'scripts', 'src/Service', 'src', 'config'] as $directory) {
        rmdir($fixtureRoot . '/' . $directory);
    }
    rmdir($fixtureRoot);
}
echo "UC-058 worker preflight: {$passed} passed, {$failed} failed\n";
exit($failed > 0 || $passed === 0 ? 1 : 0);
