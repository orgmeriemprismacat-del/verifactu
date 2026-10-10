<?php

declare(strict_types=1);

require dirname(__DIR__, 2) . '/src/autoload.php';

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\DebtClaimCaseRepository;
use Prisma\Sif\Service\DebtClaimLifecycleService;
use Prisma\Sif\Service\DebtClaimPolicy;
use Prisma\Sif\Service\PayloadIdempotencyValidator;

/**
 * Real UC-012 service and repository; fake SELECT-only PDO.
 * No MySQL, SQL writes, external email or HTTP required.
 */
final class Uc012ReplayDb extends PDO
{
    public bool $transaction = false;
    public int $queries = 0;

    public function __construct(
        public array $claim,
        public array $event
    ) {
        // Deliberately do not initialize a real PDO driver.
    }

    public function inTransaction(): bool
    {
        return $this->transaction;
    }

    public function beginTransaction(): bool
    {
        $this->transaction = true;
        return true;
    }

    public function commit(): bool
    {
        $this->transaction = false;
        return true;
    }

    public function rollBack(): bool
    {
        $this->transaction = false;
        return true;
    }

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        ++$this->queries;
        if (!preg_match('/^\s*SELECT \* FROM debt_claim_(?:case|event) WHERE /', $query)) {
            throw new LogicException('Unexpected query or attempted SQL write: ' . $query);
        }
        return new Uc012ReplayStatement($this, $query);
    }
}

final class Uc012ReplayStatement extends PDOStatement
{
    private array|false $row = false;

    public function __construct(
        private Uc012ReplayDb $db,
        private string $sql
    ) {
    }

    public function execute(?array $params = null): bool
    {
        $key = (string) ($params[0] ?? '');
        if (str_contains($this->sql, 'debt_claim_event WHERE IDEMPOTENCY_KEY')) {
            $this->row = $key === (string) $this->db->event['IDEMPOTENCY_KEY']
                ? $this->db->event
                : false;
            return true;
        }

        if (str_contains($this->sql, 'debt_claim_case WHERE UUID_CASE')) {
            $this->row = $key === (string) $this->db->claim['UUID_CASE']
                ? $this->db->claim
                : false;
            return true;
        }

        throw new LogicException('Unexpected UC-012 query: ' . $this->sql);
    }

    public function fetch(
        int $mode = PDO::FETCH_DEFAULT,
        int $orientation = PDO::FETCH_ORI_NEXT,
        int $offset = 0
    ): mixed {
        return $this->row;
    }
}

$payment = '33333333-3333-4333-8333-333333333333';
$invoice = '44444444-4444-4444-8444-444444444444';
$caseId = 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa';
$eventId = 'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb';
$paymentKey = 'UC012|PAYMENT|' . $payment;
$hash = (new PayloadIdempotencyValidator())->calculateHash([
    'uuid_payment' => $payment,
    'uuid_factura' => $invoice,
    'outstanding_after' => '0.00',
]);
$claim = [
    'UUID_CASE' => $caseId,
    'SOURCE_TYPE' => 'LEGACY_INSCRIPTION',
    'SOURCE_ID' => '47',
    'UUID_FACTURA' => null,
    'STATE' => 'CLOSED',
    'CURRENT_STAGE' => 'FINAL',
    'POLICY_VERSION' => 'UC012-TEST-V1',
    'LAST_NOTICE_AT' => null,
    'NEXT_ACTION_AT' => null,
    'CORRELATION_ID' => 'UC012-FAKE-CASE',
    'LOCK_VERSION' => 3,
];
$event = [
    'UUID_EVENT' => $eventId,
    'UUID_CASE' => $caseId,
    'IDEMPOTENCY_KEY' => $paymentKey,
    'EVENT_TYPE' => 'PAYMENT_LINK',
    'STAGE' => 'FINAL',
    'RESULT' => 'APPLIED',
    'CORRELATION_ID' => 'UC012-FAKE-CASE',
    'PAYLOAD_HASH' => $hash,
    'PAYLOAD_JSON' => json_encode([
        'outstanding_after' => '0.00',
        'uuid_factura' => $invoice,
        'uuid_payment' => $payment,
    ], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
];
$input = [
    'source_id' => '47',
    'uuid_payment' => $payment,
    'uuid_factura' => $invoice,
    'outstanding_after' => '0.00',
];
$actor = [
    'actor_id' => 'uc012-operator',
    'roles' => ['GESTIO'],
    'request_id' => 'cccccccc-cccc-4ccc-8ccc-cccccccccccc',
    'source_channel' => 'INTERNAL_API',
];

$checks = [
    'identical replay' => [[], [], [], null],
    'same cents decimal spelling' => [['outstanding_after' => '0'], [], [], null],
    'other inscription' => [['source_id' => '48'], [], [], 409],
    'other invoice' => [['uuid_factura' => '77777777-7777-4777-8777-777777777777'], [], [], 409],
    'changed outstanding' => [['outstanding_after' => '0.01'], [], [], 409],
    'wrong claim source type' => [[], ['SOURCE_TYPE' => 'LEGACY_GROUP'], [], 409],
    'wrong stored claim source ID' => [[], ['SOURCE_ID' => '999'], [], 409],
    'stored event not a payment' => [[], [], ['EVENT_TYPE' => 'NOTICE'], 409],
    'corrupt stored payload hash' => [[], [], ['PAYLOAD_HASH' => str_repeat('0', 64)], 409],
    // Only a server-verified pre-existing receipt can bypass comparison with
    // today's outstanding balance. All identifiers and the historical stored
    // payload/hash still have to match the original PAYMENT_LINK event.
    'verified historical balance drift' => [
        ['outstanding_after' => '5.25', '__trusted_receipt' => true], [], [], null,
    ],
    'unverified historical balance drift denied' => [
        ['outstanding_after' => '5.25'], [], [], 409,
    ],
    'client-like string flag is not authoritative' => [
        ['outstanding_after' => '5.25', 'verified_existing_receipt' => 'true'], [], [], 409,
    ],
    'forged boolean in payload cannot authorize historic replay' => [
        ['outstanding_after' => '5.25', 'verified_existing_receipt' => true], [], [], 409,
    ],
    'verified replay wrong invoice' => [
        ['__trusted_receipt' => true,
         'uuid_factura' => '77777777-7777-4777-8777-777777777777'], [], [], 409,
    ],
    'verified replay wrong inscription' => [
        ['__trusted_receipt' => true, 'source_id' => '88'], [], [], 409,
    ],
    'verified replay stored payload corrupt' => [
        ['__trusted_receipt' => true], [], ['PAYLOAD_JSON' => '{broken'], 409,
    ],
    'verified replay wrong historic event result' => [
        ['__trusted_receipt' => true], [], ['RESULT' => 'REQUESTED'], 409,
    ],
];
$pass = 0;
$failures = [];
foreach ($checks as $name => [$changedInput, $changedCase, $changedEvent, $expectedCode]) {
    $db = new Uc012ReplayDb(
        array_replace($claim, $changedCase),
        array_replace($event, $changedEvent)
    );
    $service = new DebtClaimLifecycleService(
        $db,
        new DebtClaimCaseRepository(new UuidGenerator(), new PayloadIdempotencyValidator()),
        new DebtClaimPolicy('UC012-TEST-V1', 30),
        ['GESTIO']
    );
    try {
        // The trusted value is a separate server-side parameter, NOT a
        // field read from the payload. Keep arbitrary client-like fields
        // in the payload to prove they cannot enable the historic path.
        $trusted = ($changedInput['__trusted_receipt'] ?? false) === true;
        unset($changedInput['__trusted_receipt']);
        $result = $service->resolveAfterPayment(
            $actor,
            array_replace($input, $changedInput),
            $trusted
        );
        if ($expectedCode !== null
            || ($result['event']['idempotency_reused'] ?? false) !== true
            || ($result['event']['uuid_event'] ?? '') !== $eventId
            || ($result['case']['source_id'] ?? '') !== '47'
            || $db->transaction
            || $db->queries !== 3
        ) {
            throw new RuntimeException('Unexpected replay result or query count');
        }
        ++$pass;
    } catch (Throwable $error) {
        if ($expectedCode !== null
            && $error instanceof SifException
            && $error->getCode() === $expectedCode
            && !$db->transaction
            && $db->queries >= 2
        ) {
            ++$pass;
        } else {
            $failures[] = $name . ': ' . $error->getMessage();
        }
    }
}


// Test the repository directly, not just the service wrapper. Identical
// economic data must never reassign the payment event to another case.
$directDb = new Uc012ReplayDb($claim, $event);
try {
    (new DebtClaimCaseRepository(
        new UuidGenerator(),
        new PayloadIdempotencyValidator()
    ))->recordPaymentLink(
        $directDb,
        'dddddddd-dddd-4ddd-8ddd-dddddddddddd',
        $payment,
        $invoice,
        $actor['request_id'],
        $actor['actor_id'],
        'GESTIO',
        'INTERNAL_API',
        '0.00',
        null,
        (new DateTimeImmutable('now', new DateTimeZone('Europe/Madrid')))
            ->format('Y-m-d H:i:s.u')
    );
    $failures[] = 'direct repository cross-case replay: accepted unexpectedly';
} catch (SifException $e) {
    if ($e->getCode() === 409
        && !$directDb->transaction
        && $directDb->queries === 1) {
        ++$pass;
    } else {
        $failures[] = 'direct repository cross-case replay: ' . $e->getMessage();
    }
} catch (Throwable $e) {
    $failures[] = 'direct repository cross-case replay: ' . $e->getMessage();
}


// A verified replay must not INSERT/UPDATE or attach another claim case even
// when invoked directly against the repository.
$verifiedDb = new Uc012ReplayDb($claim, $event);
try {
    $reused = (new DebtClaimCaseRepository(
        new UuidGenerator(),
        new PayloadIdempotencyValidator()
    ))->verifyHistoricalPaymentLink(
        $verifiedDb,
        $caseId,
        $payment,
        $invoice
    );
    if (($reused['_reused'] ?? false) === true
        && $reused['UUID_CASE'] === $caseId
        && $verifiedDb->queries === 1
        && !$verifiedDb->transaction
    ) {
        ++$pass;
    } else {
        $failures[] = 'direct historical repository validation: unexpected result or SQL queries';
    }
} catch (Throwable $error) {
    $failures[] = 'direct historical repository validation: ' . $error->getMessage();
}

foreach ($failures as $failure) fwrite(STDERR, $failure . PHP_EOL);
echo sprintf("UC-012 payment replay (no DB): %d passed, %d failed\n", $pass, count($failures));
exit($failures === [] ? 0 : 1);
