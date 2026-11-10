<?php

declare(strict_types=1);

/**
 * UC-014/058 — frozen PAY billing email, never academic WEB.CORREU.
 * Native PHP pure/PDO-fake checks. No MySQL, bank, SMTP, invoice or HTTP.
 */
if (PHP_SAPI !== 'cli' || count($argv) !== 1) {
    exit(2);
}
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\CoursePaymentBillingRecipient;

final class Uc058FrozenRecipientPdo extends PDO
{
    public int $prepares = 0;
    public array $queries = [];

    public function __construct(public array $rows) {}

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        ++$this->prepares;
        $this->queries[] = $query;
        return new Uc058FrozenRecipientStatement($this->rows);
    }
}

final class Uc058FrozenRecipientStatement extends PDOStatement
{
    public function __construct(private array $rows) {}

    public function execute(?array $params = null): bool
    {
        return true;
    }

    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        return $this->rows;
    }
}

$passed = 0;
$failed = 0;
$check = static function (string $name, bool $condition) use (&$passed, &$failed): void {
    echo ($condition ? 'PASS ' : 'FAIL '), $name, PHP_EOL;
    if ($condition) ++$passed; else ++$failed;
};
$reject = static function (callable $operation): bool {
    try {
        $operation();
    } catch (SifException) {
        return true;
    }
    return false;
};
$snapshot = [
    'inscription' => [
        'ID' => 34, 'IDPAG' => 12,
        'CORREU' => 'academic@example.test',
    ],
    'payment' => ['idpag' => 12],
    'confirmed_billing' => [
        'email' => 'BILLING@Example.Test', 'name' => 'Titular fiscal',
    ],
];
$payload = [
    'ds_order' => '1234Course01',
    'idpag' => 12, 'inscription_id' => 34, 'source_type' => 'CURS',
    'recipient_resolution' => CoursePaymentBillingRecipient::RESOLUTION,
];
$hash = hash('sha256', 'billing@example.test');
$row = [
    'IDPAG' => 12, 'SOURCE_ID' => '34', 'SOURCE_TYPE' => 'CURS',
    'SNAPSHOT_JSON' => json_encode($snapshot, JSON_THROW_ON_ERROR),
];

$from = CoursePaymentBillingRecipient::fromSnapshot($snapshot);
$check('frozen billing email normalized',
    $from === ['email' => 'billing@example.test', 'name' => 'Titular fiscal']);
unset($snapshot['inscription']['CORREU']);
$check('academic email not required',
    CoursePaymentBillingRecipient::fromSnapshot($snapshot)['email'] === 'billing@example.test');
$snapshot['inscription']['CORREU'] = 'somebody-else@example.test';
$check('academic email cannot override billing',
    CoursePaymentBillingRecipient::fromSnapshot($snapshot)['email'] === 'billing@example.test');

foreach ([
    null, '', 'invalid', "evil@example.test\r\nBcc:other@example.test",
    ['billing@example.test'], ' ' . str_repeat('x', 191) . '@example.test',
] as $bad) {
    $changed = $snapshot;
    if ($bad === null) {
        unset($changed['confirmed_billing']['email']);
    } else {
        $changed['confirmed_billing']['email'] = $bad;
    }
    $check('invalid/missing frozen billing address rejected',
        $reject(static fn () => CoursePaymentBillingRecipient::fromSnapshot($changed)));
}
$missing = $snapshot;
unset($missing['confirmed_billing']);
$check('missing confirmation rejected without fallback',
    $reject(static fn () => CoursePaymentBillingRecipient::fromSnapshot($missing)));

$db = new Uc058FrozenRecipientPdo([$row]);
$result = CoursePaymentBillingRecipient::resolveFromSif($db, $payload, $hash);
$check('recipient re-resolved from immutable SIF intent',
    $result['email'] === 'billing@example.test' && $db->prepares === 1
    && str_contains($db->queries[0], 'FROM redsys_payment_intent'));
$check('no academic WEB SQL at all',
    !str_contains($db->queries[0], 'inscripcions'));

foreach (['source_type' => 'GRUP', 'idpag' => 13, 'inscription_id' => 35,
    'ds_order' => 'bad', 'recipient_resolution' => 'LEGACY_INSCRIPTION_EMAIL_HASH'] as $field => $value) {
    $changed = $payload;
    $changed[$field] = $value;
    $db = new Uc058FrozenRecipientPdo([$row]);
    $before = $db->prepares;
    $check('invalid outbox identity blocked before lookup: ' . $field,
        $reject(static fn () =>
            CoursePaymentBillingRecipient::resolveFromSif($db, $changed, $hash))
        && $db->prepares === $before);
}

foreach ([
    'IDPAG' => 15,
    'SOURCE_TYPE' => 'USOC_ALUMNE',
    'SOURCE_ID' => '35',
] as $field => $bad) {
    $changed = $row;
    $changed[$field] = $bad;
    $db = new Uc058FrozenRecipientPdo([$changed]);
    $check('bank intent ownership mismatch rejected: ' . $field,
        $reject(static fn () => CoursePaymentBillingRecipient::resolveFromSif($db, $payload, $hash)));
}
$db = new Uc058FrozenRecipientPdo([$row]);
$check('recipient hash mismatch rejected',
    $reject(static fn () => CoursePaymentBillingRecipient::resolveFromSif(
        $db, $payload, hash('sha256', 'academic@example.test')
    )));
$db = new Uc058FrozenRecipientPdo([]);
$check('missing original intent rejected',
    $reject(static fn () => CoursePaymentBillingRecipient::resolveFromSif($db, $payload, $hash)));
$db = new Uc058FrozenRecipientPdo([$row, $row]);
$check('ambiguous original intent rejected',
    $reject(static fn () => CoursePaymentBillingRecipient::resolveFromSif($db, $payload, $hash)));
$invalid = $row;
$invalid['SNAPSHOT_JSON'] = 'not-json';
$db = new Uc058FrozenRecipientPdo([$invalid]);
$check('corrupt frozen intent rejected',
    $reject(static fn () => CoursePaymentBillingRecipient::resolveFromSif($db, $payload, $hash)));
$changed = $snapshot;
$changed['confirmed_billing']['email'] = 'other-billing@example.test';
$invalid['SNAPSHOT_JSON'] = json_encode($changed, JSON_THROW_ON_ERROR);
$db = new Uc058FrozenRecipientPdo([$invalid]);
$check('frozen billing email changed after outbox rejected',
    $reject(static fn () => CoursePaymentBillingRecipient::resolveFromSif($db, $payload, $hash)));

$worker = (string) file_get_contents(dirname(__DIR__) . '/scripts/process-course-notification-outbox.php');
$producer = (string) file_get_contents(dirname(__DIR__) . '/src/Service/CoursePaymentNotificationService.php');
$check('mailer resolves same recipient from SIF before SMTP and after claim',
    substr_count($worker, 'resolveRecipient(') === 3
    && !str_contains($worker, 'ConnectionFactory::makeLegacy(')
    && !str_contains($worker, 'LEGACY_INSCRIPTION_EMAIL_HASH'));
$check('producer uses immutable billing recipient, not academic email',
    str_contains($producer, 'CoursePaymentBillingRecipient::fromSnapshot($snapshot)')
    && !str_contains($producer, "\$inscription['CORREU']")
    && str_contains($producer, 'CoursePaymentBillingRecipient::RESOLUTION'));
$check('payment, fiscal and SMTP are separate',
    !str_contains($worker, 'issueInvoice(')
    && !str_contains($worker, 'registerPayment(')
    && !str_contains($producer, 'send('));

$usocPayload = [
    'source_type' => 'USOC_ALUMNE',
    'recipient_resolution' => CoursePaymentBillingRecipient::RESOLUTION,
    'payment_status' => 'PAID',
    'remaining_after' => '0.00',
    'payment_amount' => '10.00',
    'confirmed_amount' => '10.00',
    'projected_payment' => '10.00',
    'contract_total' => '10.00',
];
$usocApproved = true;
try {
    \Prisma\Sif\Service\UsocStudentPaymentNoticeVerifier::assertPayload($usocPayload);
} catch (Throwable) {
    $usocApproved = false;
}
$check('USOC student notice accepts frozen PAY billing recipient',
    $usocApproved);
$oldUsoc = $usocPayload;
$oldUsoc['recipient_resolution'] = 'LEGACY_INSCRIPTION_EMAIL_HASH';
$check('USOC old academic email marker is blocked',
    $reject(static fn() =>
        \Prisma\Sif\Service\UsocStudentPaymentNoticeVerifier::assertPayload($oldUsoc)));

$usoc = (string) file_get_contents(
    dirname(__DIR__) . '/src/Service/UsocStudentPaymentNoticeVerifier.php'
);
$check('USOC student receipt also binds to confirmed PAY billing mail',
    str_contains($usoc, 'CoursePaymentBillingRecipient::fromSnapshot($snapshot)')
    && str_contains($usoc, 'CoursePaymentBillingRecipient::RESOLUTION')
    && !str_contains($usoc, 'LEGACY_INSCRIPTION_EMAIL_HASH'));

$manifest = json_decode(
    (string) file_get_contents(dirname(__DIR__) . '/config/pay-domain-deployment.json'),
    true, 512, JSON_THROW_ON_ERROR
);
$check('private shared billing resolver appears once in PAY release',
    count(array_filter($manifest['sifFiles'] ?? [],
        static fn(string $p): bool => $p === 'src/Service/CoursePaymentBillingRecipient.php')) === 1);

echo "UC-058 frozen billing email: {$passed} passed, {$failed} failed (no DB/SMTP).\n";
exit($failed === 0 ? 0 : 1);
