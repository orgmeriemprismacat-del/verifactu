<?php

declare(strict_types=1);

/**
 * UC-002 pure/read-only regressions: no real PDO construction, HTTP or SMTP.
 * NEVER invokes TestDatabase::fresh(), writes to WEB or creates a CHARGE.
 */
if (PHP_SAPI !== 'cli') {
    exit(2);
}

require __DIR__ . '/bootstrap.php';

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\NotificationOutboxRepository;
use Prisma\Sif\Service\ManualCourseReceiptDeliveryWorker;
use Prisma\Sif\Service\ManualCourseReceiptMailComposer;
use Prisma\Sif\Service\ManualCourseReceiptNoticePlan;
use Prisma\Sif\Service\ManualCourseReceiptNoticeService;
use Prisma\Sif\Service\NotificationOutboxDeliveryService;
use Prisma\Sif\Tests\Support\Assert;

final class Uc002NoticeFakeStatement extends PDOStatement
{
    private int $offset = 0;

    public function __construct(private array $rows)
    {
    }

    public function execute(?array $params = null): bool
    {
        $this->offset = 0;
        return true;
    }

    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
    {
        return $this->rows[$this->offset++] ?? false;
    }

    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        $all = array_slice($this->rows, $this->offset);
        $this->offset = count($this->rows);
        if ($mode === PDO::FETCH_COLUMN) {
            return array_map(static fn(array $row): mixed => reset($row), $all);
        }
        return $all;
    }
}

final class Uc002NoticeFakePdo extends PDO
{
    public bool $transaction = false;
    public int $commits = 0;
    public int $rollbacks = 0;

    public function __construct(public array $source)
    {
    }

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        foreach ([
            'payment_transaction' => 'payment',
            'payment_allocation' => 'allocations',
            'enrollment_fund_movement' => 'funds',
            'FROM factura_linia' => 'lines',
            'FROM fact_rels' => 'relations',
            'FROM factura' => 'invoice',
            'notification_outbox' => 'notice',
            'FROM inscripcions' => 'enrollment',
        ] as $needle => $name) {
            if (!str_contains($query, $needle)) {
                continue;
            }
            $data = $this->source[$name] ?? [];
            if ($name === 'enrollment' && str_contains($query, 'SELECT CORREU FROM')) {
                $data = array_map(static fn(array $row): array => ['CORREU' => $row['CORREU']], $data);
            }
            return new Uc002NoticeFakeStatement($data);
        }
        throw new RuntimeException('Unexpected SQL in UC002 fake PDO');
    }

    public function beginTransaction(): bool { $this->transaction = true; return true; }
    public function inTransaction(): bool { return $this->transaction; }
    public function commit(): bool { $this->transaction = false; ++$this->commits; return true; }
    public function rollBack(): bool { $this->transaction = false; ++$this->rollbacks; return true; }
}

function uc002NoticeFixture(): array
{
    $paymentId = '11111111-1111-4111-8111-111111111111';
    $invoiceId = '22222222-2222-4222-8222-222222222222';
    return [
        'payment' => [
            'UUID_PAYMENT' => $paymentId, 'ESTAT' => 'CONFIRMED',
            'TIPUS_MOVIMENT' => 'CHARGE', 'SOURCE_CHANNEL' => 'INTRANET',
            'METODE' => 'TRANSFERENCIA', 'DS_ORDER' => null,
            'REFERENCIA_BANCARIA' => 'BANCO-123', 'IDPAG' => '150',
            'IMPORT' => '80.00',
        ],
        'allocation' => [
            'UUID_FACTURA' => $invoiceId, 'IMPORT_ASSIGNAT' => '80.00',
            'TIPUS_ASSIGNACIO' => 'INVOICE_PAYMENT',
        ],
        'invoice' => [
            'UUID_FACTURA' => $invoiceId, 'ESTAT_FACTURA' => 'ISSUED',
            'NUM_VISIBLE' => 'F-2026-88', 'SOURCE_TYPE' => 'INSCRIPCIO',
        ],
        'fund' => [
            'UUID_PAYMENT' => $paymentId, 'UUID_FACTURA' => $invoiceId,
            'ID_FACTURA_LINIA' => '7', 'ID_INSC_DESTI' => '42', 'MOVEMENT_TYPE' => 'EXTERNAL_ALLOCATION',
            'IMPORT' => '80.00', 'CURRENCY' => 'EUR',
        ],
        'enrollment' => [
            'ID' => '42', 'IDPAG' => '150', 'TIPUS_INSC' => null,
            'CORREU' => 'Alumna.Exemple@EXAMPLE.ORG',
        ],
    ];
}

function uc002NoticePlan(array $f): array
{
    return ManualCourseReceiptNoticePlan::build(
        $f['payment'], $f['allocation'], $f['invoice'], $f['fund'], $f['enrollment']
    );
}

function uc002NoticeDbs(array $f): array
{
    $sif = new Uc002NoticeFakePdo([
        'payment' => [$f['payment']], 'allocations' => [$f['allocation']],
        'invoice' => [$f['invoice']], 'funds' => [$f['fund']],
        'lines' => [['ID' => '7', 'SOURCE_TYPE' => 'INSCRIPCIO', 'SOURCE_ID' => '42', 'TOTAL' => '100.00']],
        'relations' => [['SOURCE_TYPE' => 'INSCRIPCIO', 'SOURCE_ID' => '42']],
    ]);
    $web = new Uc002NoticeFakePdo(['enrollment' => [$f['enrollment']]]);
    return [$sif, $web];
}

$cases = [
    'confirmed manual receipt has stable payment scoped key' => static function (): void {
        $f = uc002NoticeFixture();
        $plan = uc002NoticePlan($f);
        Assert::same('NOTIFY|MANUAL_COURSE_RECEIPT|PAYMENT:' . $f['payment']['UUID_PAYMENT'], $plan['idempotency_key']);
        Assert::same('RECEIPT_ONLY', $plan['payload']['confirmation_scope']);
        Assert::same('80.00', $plan['payload']['receipt_amount']);
        Assert::same(hash('sha256','BANCO-123'), $plan['payload']['receipt_reference_hash']);
        Assert::same('ALUMNE', $plan['recipient_type']);
        Assert::same(hash('sha256', 'alumna.exemple@example.org'), $plan['recipient_hash']);
        Assert::same(false, str_contains(json_encode($plan), 'alumna.exemple@example.org'));
    },
    'stable replay retains same outbox identity' => static function (): void {
        $f = uc002NoticeFixture();
        Assert::same(uc002NoticePlan($f), uc002NoticePlan($f));
    },
    'redsys order cannot be invented or used' => static function (): void {
        $f = uc002NoticeFixture(); $f['payment']['DS_ORDER'] = '2026001';
        Assert::throws(SifException::class, static fn() => uc002NoticePlan($f));
    },
    'pending payment cannot generate receipt notice' => static function (): void {
        $f = uc002NoticeFixture(); $f['payment']['ESTAT'] = 'PENDING';
        Assert::throws(SifException::class, static fn() => uc002NoticePlan($f));
    },
    'refund cannot generate receipt notice' => static function (): void {
        $f = uc002NoticeFixture(); $f['payment']['TIPUS_MOVIMENT'] = 'REFUND';
        Assert::throws(SifException::class, static fn() => uc002NoticePlan($f));
    },
    'bank identity must be proven' => static function (): void {
        $f = uc002NoticeFixture(); $f['payment']['REFERENCIA_BANCARIA'] = '';
        Assert::throws(SifException::class, static fn() => uc002NoticePlan($f));
    },
    'invoice and receipt must balance exactly' => static function (): void {
        $f = uc002NoticeFixture(); $f['allocation']['IMPORT_ASSIGNAT'] = '79.99';
        Assert::throws(SifException::class, static fn() => uc002NoticePlan($f));
    },
    'subcent amount is refused' => static function (): void {
        $f = uc002NoticeFixture(); $f['fund']['IMPORT'] = '80.001';
        Assert::throws(SifException::class, static fn() => uc002NoticePlan($f));
    },
    'special invoice is refused' => static function (): void {
        $f = uc002NoticeFixture(); $f['invoice']['SOURCE_TYPE'] = 'PACK';
        Assert::throws(SifException::class, static fn() => uc002NoticePlan($f));
    },
    'misowned fund is refused' => static function (): void {
        $f = uc002NoticeFixture(); $f['fund']['ID_INSC_DESTI'] = '43';
        Assert::throws(SifException::class, static fn() => uc002NoticePlan($f));
    },
    'idpag mismatch is refused' => static function (): void {
        $f = uc002NoticeFixture(); $f['payment']['IDPAG'] = '151';
        Assert::throws(SifException::class, static fn() => uc002NoticePlan($f));
    },
    'email from WEB must be valid' => static function (): void {
        $f = uc002NoticeFixture(); $f['enrollment']['CORREU'] = "bad@example.org\nbcc:foo";
        Assert::throws(SifException::class, static fn() => uc002NoticePlan($f));
    },
    'verified SIF WEB preview uses immutable rows' => static function (): void {
        $f = uc002NoticeFixture(); [$sif,$web] = uc002NoticeDbs($f);
        $service = new ManualCourseReceiptNoticeService(new NotificationOutboxRepository(new UuidGenerator()));
        Assert::same(uc002NoticePlan($f), $service->preview($sif, $web, $f['payment']['UUID_PAYMENT']));
        Assert::same(false, $sif->inTransaction());
    },
    'invoice header control characters are rejected before mail' => static function (): void {
        $f = uc002NoticeFixture();
        $f['invoice']['NUM_VISIBLE'] = "F-2026-88\r\nBcc:untrusted";
        Assert::throws(SifException::class, static fn() => uc002NoticePlan($f));
    },
    'wrong fiscal line anchor fails closed' => static function (): void {
        $f = uc002NoticeFixture(); [$sif,$web] = uc002NoticeDbs($f);
        $sif->source['funds'][0]['ID_FACTURA_LINIA'] = '9';
        $service = new ManualCourseReceiptNoticeService(new NotificationOutboxRepository(new UuidGenerator()));
        Assert::throws(SifException::class, static fn() => $service->preview($sif,$web,$f['payment']['UUID_PAYMENT']));
    },
    'negative fiscal anchor fails closed' => static function (): void {
        $f = uc002NoticeFixture(); [$sif,$web] = uc002NoticeDbs($f);
        $sif->source['lines'][0]['TOTAL'] = '-100.00';
        $service = new ManualCourseReceiptNoticeService(new NotificationOutboxRepository(new UuidGenerator()));
        Assert::throws(SifException::class, static fn() => $service->preview($sif,$web,$f['payment']['UUID_PAYMENT']));
    },
    'reference tampering blocked before outgoing email' => static function (): void {
        $f = uc002NoticeFixture(); [$sif,$web] = uc002NoticeDbs($f);
        $plan = uc002NoticePlan($f);
        $sif->source['payment'][0]['REFERENCIA_BANCARIA'] = 'OTHER-RECEIPT';
        $fresh = (new ManualCourseReceiptNoticeService(new NotificationOutboxRepository(new UuidGenerator())))->preview($sif,$web,$f['payment']['UUID_PAYMENT']);
        Assert::notSame($plan['payload'], $fresh['payload']);
    },
    'multiple distinct fund rows fail closed' => static function (): void {
        $f = uc002NoticeFixture(); [$sif,$web] = uc002NoticeDbs($f);
        $sif->source['funds'][] = $f['fund'];
        $service = new ManualCourseReceiptNoticeService(new NotificationOutboxRepository(new UuidGenerator()));
        Assert::throws(SifException::class, static fn() => $service->preview($sif, $web, $f['payment']['UUID_PAYMENT']));
    },
    'foreign fiscal line fails closed' => static function (): void {
        $f = uc002NoticeFixture(); [$sif,$web] = uc002NoticeDbs($f);
        $sif->source['lines'][] = ['ID'=>'8','SOURCE_TYPE'=>'INSCRIPCIO','SOURCE_ID'=>'49','TOTAL'=>'50.00'];
        $service = new ManualCourseReceiptNoticeService(new NotificationOutboxRepository(new UuidGenerator()));
        Assert::throws(SifException::class, static fn() => $service->preview($sif,$web,$f['payment']['UUID_PAYMENT']));
    },
    'failed queue attempt rolls back' => static function (): void {
        $f = uc002NoticeFixture(); [$sif,$web] = uc002NoticeDbs($f);
        $web->source['enrollment'] = [];
        $service = new ManualCourseReceiptNoticeService(new NotificationOutboxRepository(new UuidGenerator()));
        Assert::throws(SifException::class, static fn() => $service->queue($sif,$web,$f['payment']['UUID_PAYMENT']));
        Assert::same(1, $sif->rollbacks);
        Assert::same(0, $sif->commits);
    },
    'mail composer revalidates persisted outbox' => static function (): void {
        $f = uc002NoticeFixture(); [$sif,$web] = uc002NoticeDbs($f);
        $p = uc002NoticePlan($f);
        $row = [
            'STATUS'=>'PENDING', 'PAYLOAD_JSON'=>json_encode($p['payload']),
            'NEXT_ATTEMPT_AT'=>null,
        ];
        foreach ([
            'idempotency_key'=>'IDEMPOTENCY_KEY','template_code'=>'TEMPLATE_CODE',
            'template_version'=>'TEMPLATE_VERSION','recipient_type'=>'RECIPIENT_TYPE',
            'recipient_hash'=>'RECIPIENT_HASH','uuid_payment'=>'UUID_PAYMENT',
            'uuid_factura'=>'UUID_FACTURA','correlation_id'=>'CORRELATION_ID'
        ] as $key => $column) $row[$column] = $p[$key];
        $prepared = (new ManualCourseReceiptMailComposer())->prepare($sif,$web,$row);
        Assert::same(true, $prepared['ready']);
        Assert::same('alumna.exemple@example.org', $prepared['to']);
        Assert::same([], $prepared['attachments']);
        Assert::same(true, str_contains($prepared['text'], '80.00 EUR'));
        Assert::same(false, str_contains($prepared['text'], 'DS_ORDER'));
        $sif->source['notice'] = [$row+['UUID_NOTIFICATION'=>'33333333-3333-4333-8333-333333333333']];
        $worker = new ManualCourseReceiptDeliveryWorker(
            new NotificationOutboxDeliveryService(new UuidGenerator()),
            new ManualCourseReceiptMailComposer()
        );
        $out = $worker->processOne($sif,$web,'33333333-3333-4333-8333-333333333333');
        Assert::same('SIMULATED_READY', $out['status']);
        Assert::same(false, $out['sent']);
        Assert::same(0, $sif->commits);
    },
    'changed outbox payload blocks mail' => static function (): void {
        $f = uc002NoticeFixture(); [$sif,$web] = uc002NoticeDbs($f);
        $p = uc002NoticePlan($f);
        $row = [
            'STATUS'=>'PENDING', 'PAYLOAD_JSON'=>'{"receipt_amount":"999.99"}',
            'TEMPLATE_CODE'=>'MANUAL_COURSE_RECEIPT', 'TEMPLATE_VERSION'=>'v1',
            'RECIPIENT_TYPE'=>'ALUMNE','UUID_PAYMENT'=>$p['uuid_payment'],
            'UUID_FACTURA'=>$p['uuid_factura'],'RECIPIENT_HASH'=>$p['recipient_hash'],
            'IDEMPOTENCY_KEY'=>$p['idempotency_key'],'CORRELATION_ID'=>$p['correlation_id']
        ];
        Assert::throws(SifException::class, static fn() => (new ManualCourseReceiptMailComposer())->prepare($sif,$web,$row));
    },
];

$passed = $failed = 0;
foreach ($cases as $label => $fn) {
    try { $fn(); echo "[PASS] {$label}\n"; ++$passed; }
    catch (Throwable $error) { echo "[FAIL] {$label}: ".$error->getMessage()."\n"; ++$failed; }
}
echo "UC002 manual notice offline: {$passed} passed / {$failed} failed\n";
exit($failed === 0 && $passed === count($cases) ? 0 : 1);
