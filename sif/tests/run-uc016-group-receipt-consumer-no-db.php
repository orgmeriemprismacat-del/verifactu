<?php

declare(strict_types=1);

/** Pure fake-PDO regression: no MySQL driver, network, SMTP or fiscal writes. */
require __DIR__ . '/../src/Domain/DecimalAmount.php';
require __DIR__ . '/../src/Service/GroupReceiptMailPolicy.php';
require __DIR__ . '/../src/Service/NotificationMailComposer.php';
require __DIR__ . '/../src/Service/PrivatePaymentNotificationWorker.php';

use Prisma\Sif\Service\GroupReceiptMailPolicy;

final class Uc016MailFakeDb extends PDO
{
    public function __construct(private array $tables) {}

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        return new Uc016MailFakeStatement(function (array $params) use ($query): array {
            if (str_contains($query, 'FROM payment_transaction')) {
                return array_values(array_filter($this->tables['payment_transaction'] ?? [],
                    static fn(array $row): bool => $row['UUID_PAYMENT'] === ($params[0] ?? '')));
            }
            if (str_contains($query, 'FROM payment_allocation')) {
                return array_values(array_filter($this->tables['payment_allocation'] ?? [],
                    static fn(array $row): bool => $row['UUID_PAYMENT'] === ($params[0] ?? '')));
            }
            if (str_contains($query, 'FROM inscripcions')) {
                return array_values(array_filter($this->tables['inscripcions'] ?? [],
                    static fn(array $row): bool => in_array((int) $row['ID'], $params, true)));
            }
            if (str_contains($query, 'FROM respGrups')) {
                return array_values(array_filter($this->tables['respGrups'] ?? [],
                    static fn(array $row): bool => (int) $row['IDPAG'] === (int) ($params[0] ?? 0)));
            }
            throw new RuntimeException('Unexpected SQL in fake PDO');
        });
    }
}
final class Uc016MailFakeStatement extends PDOStatement
{
    private array $rows = [];
    public function __construct(private Closure $query) {}
    public function execute(?array $params = null): bool
    {
        $this->rows = ($this->query)($params ?? []);
        return true;
    }
    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT,
        int $cursorOffset = 0): mixed
    {
        return array_shift($this->rows) ?: false;
    }
    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        return $this->rows;
    }
}

$uuidPay = '33333333-3333-4333-8333-333333333333';
$invoiceA = '11111111-1111-4111-8111-111111111111';
$invoiceB = '22222222-2222-4222-8222-222222222222';
$fixture = [
    'row' => [
        'TEMPLATE_CODE' => 'GROUP_RECEIPT_CONFIRMED',
        'RECIPIENT_TYPE' => 'RESPONSABLE_GRUP',
        'RECIPIENT_HASH' => hash('sha256', 'responsable@example.test'),
        'UUID_FACTURA' => null, 'UUID_PAYMENT' => $uuidPay,
        'CORRELATION_ID' => 'REDSYS|202610160001',
    ],
    'payload' => [
        'source_type' => 'GRUP', 'confirmation_scope' => 'RECEIPT_ONLY',
        'recipient_resolution' => 'LEGACY_RESP_GRUPS_IDPAG_EMAIL_HASH',
        'idpag' => 950, 'ds_order' => '202610160001',
        'uuid_payment' => $uuidPay, 'receipt_amount' => '80.00',
        'inscription_ids' => [801, 802],
        'invoice_allocations' => [
            ['uuid_factura' => $invoiceA, 'amount' => '50.00', 'num_visible' => 'F2026/1'],
            ['uuid_factura' => $invoiceB, 'amount' => '30.00', 'num_visible' => 'F2026/2'],
        ],
    ],
    'tables' => [
        'payment_transaction' => [[
            'UUID_PAYMENT' => $uuidPay, 'IDPAG' => 950,
            'DS_ORDER' => '202610160001', 'ESTAT' => 'CONFIRMED',
            'TIPUS_MOVIMENT' => 'CHARGE', 'IMPORT' => '80.00',
        ]],
        'payment_allocation' => [
            ['UUID_PAYMENT' => $uuidPay, 'UUID_FACTURA' => $invoiceA,
                'IMPORT_ASSIGNAT' => '50.00', 'TIPUS_ASSIGNACIO' => 'INVOICE_PAYMENT'],
            ['UUID_PAYMENT' => $uuidPay, 'UUID_FACTURA' => $invoiceB,
                'IMPORT_ASSIGNAT' => '30.00', 'TIPUS_ASSIGNACIO' => 'INVOICE_PAYMENT'],
        ],
        'inscripcions' => [
            ['ID' => 801, 'IDPAG' => 950, 'TIPUS_INSC' => 'G'],
            ['ID' => 802, 'IDPAG' => 950, 'TIPUS_INSC' => 'G'],
        ],
        'respGrups' => [['IDPAG' => 950, 'CORREU' => 'Responsable@example.test']],
    ],
];

$run = static function (array $data): array {
    $db = new Uc016MailFakeDb($data['tables']);
    $row = $data['row'];
    $row['TEMPLATE_VERSION'] = 'v1';
    $row['UUID_NOTIFICATION'] = '44444444-4444-4444-8444-444444444444';
    $row['PAYLOAD_JSON'] = json_encode($data['payload'], JSON_THROW_ON_ERROR);
    return (new Prisma\Sif\Service\NotificationMailComposer())->prepare($db, $db, $row, '');
};
$passed = 0;
$failed = 0;
$accepted = [
    'multi-invoice without exposing fiscal documents' => static function (array &$data): void {},
    'case-normalized responsible contact' => static function (array &$data): void {
        $data['tables']['respGrups'][0]['CORREU'] = 'RESPONSABLE@example.test';
    },
    'historic member moved after confirmed charge' => static function (array &$data): void {
        $data['tables']['inscripcions'][1]['IDPAG'] = 951;
    },
    'historic member removed after confirmed charge' => static function (array &$data): void {
        $data['tables']['inscripcions'] = array_slice($data['tables']['inscripcions'], 0, 1);
    },
    'two stored rows may cover one fiscal invoice' => static function (array &$data): void {
        $first = $data['tables']['payment_allocation'][0];
        $data['tables']['payment_allocation'][0]['IMPORT_ASSIGNAT'] = '25.00';
        $first['IMPORT_ASSIGNAT'] = '25.00';
        $data['tables']['payment_allocation'][] = $first;
    },
    '101 stored allocation rows without artificial limit' => static function (array &$data): void {
        $first = $data['tables']['payment_allocation'][0];
        $first['IMPORT_ASSIGNAT'] = '0.50';
        $second = $data['tables']['payment_allocation'][1];
        $data['tables']['payment_allocation'] = array_fill(0, 100, $first);
        $data['tables']['payment_allocation'][] = $second;
    },
    'single-invoice allocation' => static function (array &$data): void {
        $data['payload']['invoice_allocations'] = [[
            'uuid_factura' => '11111111-1111-4111-8111-111111111111',
            'amount' => '80.00',
        ]];
        $data['tables']['payment_allocation'] = [[
            'UUID_PAYMENT' => $data['payload']['uuid_payment'],
            'UUID_FACTURA' => '11111111-1111-4111-8111-111111111111',
            'IMPORT_ASSIGNAT' => '80.00',
            'TIPUS_ASSIGNACIO' => 'INVOICE_PAYMENT',
        ]];
    },
];
foreach ($accepted as $name => $mutate) {
    $data = $fixture;
    $mutate($data);
    try {
        $prepared = $run($data);
        $serialized = json_encode($prepared, JSON_THROW_ON_ERROR);
        if (($prepared['ready'] ?? null) !== true
            || ($prepared['to'] ?? null) !== 'responsable@example.test'
            || ($prepared['attachments'] ?? null) !== []
            || !str_contains((string) ($prepared['subject'] ?? ''), 'grup')
            || str_contains($serialized, 'F2026/')
            || str_contains($serialized, $invoiceA)) {
            throw new RuntimeException('GRUP receipt disclosed invoice contents');
        }
        $passed++;
    } catch (Throwable $error) {
        $failed++;
        fwrite(STDERR, "FAIL accepted {$name}: " . $error->getMessage() . "\n");
    }
}
$rejected = [
    'not GRUP template' => static function (array &$d): void { $d['row']['TEMPLATE_CODE'] = 'PACK_RECEIPT_CONFIRMED'; },
    'not group responsible' => static function (array &$d): void { $d['row']['RECIPIENT_TYPE'] = 'ALUMNE'; },
    'unauthorized invoice PDF' => static function (array &$d): void { $d['row']['UUID_FACTURA'] = '11111111-1111-4111-8111-111111111111'; },
    'not GRUP source' => static function (array &$d): void { $d['payload']['source_type'] = 'PACK'; },
    'not receipt-only' => static function (array &$d): void { $d['payload']['confirmation_scope'] = 'PAID_IN_FULL'; },
    'forged resolver' => static function (array &$d): void { $d['payload']['recipient_resolution'] = 'PAY_PAYER'; },
    'wrong IDPAG' => static function (array &$d): void { $d['payload']['idpag'] = 951; },
    'wrong DS_ORDER' => static function (array &$d): void { $d['payload']['ds_order'] = '202610160002'; },
    'unsafe DS_ORDER' => static function (array &$d): void { $d['payload']['ds_order'] = "2026\nXYZ"; },
    'wrong UUID_PAYMENT' => static function (array &$d): void { $d['payload']['uuid_payment'] = '44444444-4444-4444-8444-444444444444'; },
    'wrong receipt amount' => static function (array &$d): void { $d['payload']['receipt_amount'] = '79.99'; },
    'bank amount conflict' => static function (array &$d): void { $d['tables']['payment_transaction'][0]['IMPORT'] = '80.01'; },
    'not CONFIRMED' => static function (array &$d): void { $d['tables']['payment_transaction'][0]['ESTAT'] = 'PENDING'; },
    'not a CHARGE' => static function (array &$d): void { $d['tables']['payment_transaction'][0]['TIPUS_MOVIMENT'] = 'REFUND'; },
    'bank IDPAG conflict' => static function (array &$d): void { $d['tables']['payment_transaction'][0]['IDPAG'] = 999; },
    'duplicate invoice' => static function (array &$d): void {
        $d['payload']['invoice_allocations'][1]['uuid_factura'] = $d['payload']['invoice_allocations'][0]['uuid_factura'];
    },
    'duplicate participant' => static function (array &$d): void { $d['payload']['inscription_ids'] = [801, 801]; },
    'changed responsible' => static function (array &$d): void { $d['tables']['respGrups'][0]['CORREU'] = 'new@example.test'; },
    'duplicate responsibles' => static function (array &$d): void { $d['tables']['respGrups'][] = $d['tables']['respGrups'][0]; },
    'no responsible' => static function (array &$d): void { $d['tables']['respGrups'] = []; },
    'invalid responsible address' => static function (array &$d): void { $d['tables']['respGrups'][0]['CORREU'] = 'invalid'; },
    'third decimal' => static function (array &$d): void { $d['payload']['receipt_amount'] = '80.005'; },
    'exponent amount' => static function (array &$d): void { $d['payload']['receipt_amount'] = '8e1'; },
    'float amount' => static function (array &$d): void { $d['payload']['receipt_amount'] = 80.0; },
    'zero amount' => static function (array &$d): void { $d['payload']['receipt_amount'] = '0.00'; },
    'unbalanced allocations' => static function (array &$d): void { $d['payload']['invoice_allocations'][1]['amount'] = '29.99'; },
    'missing allocations' => static function (array &$d): void { $d['payload']['invoice_allocations'] = []; },
    'missing scope' => static function (array &$d): void { $d['payload']['inscription_ids'] = []; },
    'invalid invoice UUID' => static function (array &$d): void { $d['payload']['invoice_allocations'][1]['uuid_factura'] = '../../invoice.pdf'; },
    'no stored fiscal allocations' => static function (array &$d): void {
        $d['tables']['payment_allocation'] = [];
    },
    'missing one stored invoice' => static function (array &$d): void {
        array_pop($d['tables']['payment_allocation']);
    },
    'extra stored invoice' => static function (array &$d): void {
        $d['tables']['payment_allocation'][] = [
            'UUID_PAYMENT' => $d['payload']['uuid_payment'],
            'UUID_FACTURA' => '55555555-5555-4555-8555-555555555555',
            'IMPORT_ASSIGNAT' => '0.01', 'TIPUS_ASSIGNACIO' => 'INVOICE_PAYMENT',
        ];
    },
    'stored invoice amount differs from outbox' => static function (array &$d): void {
        $d['tables']['payment_allocation'][1]['IMPORT_ASSIGNAT'] = '29.99';
    },
    'stored invoice UUID differs from outbox' => static function (array &$d): void {
        $d['tables']['payment_allocation'][1]['UUID_FACTURA'] = '55555555-5555-4555-8555-555555555555';
    },
    'stored invoice allocation repeated' => static function (array &$d): void {
        $d['tables']['payment_allocation'][1] = $d['tables']['payment_allocation'][0];
    },
    'foreign stored allocation kind' => static function (array &$d): void {
        $d['tables']['payment_allocation'][1]['TIPUS_ASSIGNACIO'] = 'CREDIT';
    },
    'stored invoice has subcent precision' => static function (array &$d): void {
        $d['tables']['payment_allocation'][1]['IMPORT_ASSIGNAT'] = '30.005';
    },
    'not persisted charge' => static function (array &$d): void { $d['tables']['payment_transaction'] = []; },
    'bad participant ID' => static function (array &$d): void { $d['payload']['inscription_ids'] = [801, '1e2']; },
];
foreach ($rejected as $name => $mutate) {
    $data = $fixture;
    $mutate($data);
    try {
        $run($data);
        $failed++;
        fwrite(STDERR, "FAIL rejected {$name}: accepted invalid receipt\n");
    } catch (RuntimeException $error) {
        $passed++;
    } catch (Throwable $error) {
        $failed++;
        fwrite(STDERR, "FAIL unexpected error {$name}: " . $error->getMessage() . "\n");
    }
}
// Exercise the *real* UC-019 mail composer and its private-worker allowlist,
// not just the isolated GRUP policy. No PDO driver or SMTP transport.
try {
    $row = $fixture['row'];
    $row['TEMPLATE_VERSION'] = 'v1';
    $row['UUID_NOTIFICATION'] = '44444444-4444-4444-8444-444444444444';
    $row['PAYLOAD_JSON'] = json_encode($fixture['payload'], JSON_THROW_ON_ERROR);
    $db = new Uc016MailFakeDb($fixture['tables']);
    $composed = (new Prisma\Sif\Service\NotificationMailComposer())
        ->prepare($db, $db, $row, '');
    if (($composed['ready'] ?? false) !== true
        || ($composed['to'] ?? '') !== 'responsable@example.test'
        || ($composed['attachments'] ?? null) !== []
        || !str_contains((string) ($composed['subject'] ?? ''), 'grup')
        || str_contains((string) ($composed['html'] ?? ''), 'F2026/')
        || str_contains((string) ($composed['text'] ?? ''), '11111111-1111-')) {
        throw new RuntimeException('GRUP composer leaked invoice data or omitted receipt');
    }
    $passed++;
} catch (Throwable $error) {
    $failed++;
    fwrite(STDERR, "FAIL composer integration: " . $error->getMessage() . "\n");
}
try {
    $allowed = (new ReflectionClass(Prisma\Sif\Service\PrivatePaymentNotificationWorker::class))
        ->getConstant('APPROVED_CODES');
    if (!is_array($allowed)
        || count(array_filter($allowed, static fn(string $code): bool =>
            $code === 'GROUP_RECEIPT_CONFIRMED')) !== 1
        || in_array('COURSE_PAYMENT_CONFIRMED', $allowed, true)) {
        throw new RuntimeException('GRUP consumer selection competes with COURSE');
    }
    $passed++;
} catch (Throwable $error) {
    $failed++;
    fwrite(STDERR, "FAIL worker selection: " . $error->getMessage() . "\n");
}

printf("UC-016 GRUP private SMTP preflight: PASS %d / FAIL %d\n", $passed, $failed);
exit($passed > 0 && $failed === 0 ? 0 : 1);
