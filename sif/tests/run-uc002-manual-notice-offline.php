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
            'FROM factura_rectificacio' => 'rectifications',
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
            'IMPORT' => '80.00', 'DATA_MOVIMENT'=>'2026-12-01 10:11:12',
        ],
        'allocation' => [
            'UUID_FACTURA' => $invoiceId, 'IMPORT_ASSIGNAT' => '80.00',
            'TIPUS_ASSIGNACIO' => 'INVOICE_PAYMENT',
        ],
        'invoice' => [
            'UUID_FACTURA' => $invoiceId, 'ESTAT_FACTURA' => 'ISSUED',
            'NUM_VISIBLE' => 'F-2026-88', 'SOURCE_TYPE' => 'INSCRIPCIO',
            'TIPUS_SERIE' => 'A', 'TIPUS_FACTURA' => 'F1', 'TOTAL' => '100.00',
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

function uc023InstallmentNoticeFixture(): array
{
    $f = uc002NoticeFixture();
    $f['payment']['IDEMPOTENCY_KEY'] =
        'INTRANET|PAGAMENT|COMMAND:44444444-4444-4444-8444-444444444444';
    $f['allocation']['TIPUS_ASSIGNACIO'] = 'INSTALLMENT_PAYMENT';
    return $f;
}

function uc002NoticeDbs(array $f): array
{
    $sif = new Uc002NoticeFakePdo([
        'payment' => [$f['payment']], 'allocations' => [$f['allocation']],
        'invoice' => [$f['invoice']], 'funds' => [$f['fund']],
        'lines' => [['ID' => '7', 'SOURCE_TYPE' => 'INSCRIPCIO', 'SOURCE_ID' => '42', 'TOTAL' => '100.00', 'DESC_IMPORT' => '0.00', 'CONCEPTE'=>'Curs de música & art']],
        'relations' => [['SOURCE_TYPE' => 'INSCRIPCIO', 'SOURCE_ID' => '42', 'RELATION_TYPE' => 'ORIGIN']],
    ]);
    $sif->source['rectifications'] = [];
    $web = new Uc002NoticeFakePdo(['enrollment' => [$f['enrollment']]]);
    return [$sif, $web];
}


/** Flat outbox fixture; deliberately allows JSON member order to vary. */
function uc058ManualOutboxRow(array $plan, array $payload): array
{
    $row = ['STATUS'=>'PENDING', 'PAYLOAD_JSON'=>json_encode($payload),
        'NEXT_ATTEMPT_AT'=>null];
    foreach ([
        'idempotency_key'=>'IDEMPOTENCY_KEY', 'template_code'=>'TEMPLATE_CODE',
        'template_version'=>'TEMPLATE_VERSION', 'recipient_type'=>'RECIPIENT_TYPE',
        'recipient_hash'=>'RECIPIENT_HASH', 'uuid_payment'=>'UUID_PAYMENT',
        'uuid_factura'=>'UUID_FACTURA', 'correlation_id'=>'CORRELATION_ID',
    ] as $key=>$column) {
        $row[$column] = $plan[$key];
    }
    return $row;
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
    'UC058 ordinary existing-invoice notice rejects non F1/A invoice' => static function (): void {
        foreach ([['TIPUS_FACTURA'=>'F2'], ['TIPUS_SERIE'=>'R']] as $change) {
            $f = uc002NoticeFixture();
            $f['invoice'] = array_replace($f['invoice'], $change);
            Assert::throws(SifException::class, static fn() => uc002NoticePlan($f), 409);
            [$sif,$web] = uc002NoticeDbs($f);
            $service = new ManualCourseReceiptNoticeService(
                new NotificationOutboxRepository(new UuidGenerator())
            );
            Assert::throws(SifException::class, static fn() =>
                $service->preview($sif, $web, $f['payment']['UUID_PAYMENT']), 409);
        }
    },
    'UC058 ordinary existing-invoice notice blocks linked rectification' => static function (): void {
        $f = uc002NoticeFixture();
        [$sif, $web] = uc002NoticeDbs($f);
        $sif->source['rectifications'] = [
            ['UUID_FACTURA_RECTIFICATIVA'=>'55555555-5555-4555-8555-555555555555']
        ];
        $service = new ManualCourseReceiptNoticeService(
            new NotificationOutboxRepository(new UuidGenerator())
        );
        Assert::throws(SifException::class, static fn() =>
            $service->preview($sif, $web, $f['payment']['UUID_PAYMENT']), 409);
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
        Assert::same(true, str_contains($prepared['text'], '01/12/2026'));
        Assert::same(true, str_contains($prepared['text'], 'Curs de música & art'));
        Assert::same(true, str_contains($prepared['html'], 'Curs de música &amp; art'));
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
    'UC023 installment has distinct immutable notice type and recipient' => static function (): void {
        $f = uc023InstallmentNoticeFixture();
        $p = uc002NoticePlan($f);
        Assert::same('MANUAL_INSTALLMENT_RECEIPT', $p['template_code']);
        Assert::same('NOTIFY|MANUAL_INSTALLMENT_RECEIPT|PAYMENT:' . $f['payment']['UUID_PAYMENT'], $p['idempotency_key']);
        Assert::same('INSTALLMENT_RECEIPT_ONLY', $p['payload']['confirmation_scope']);
        Assert::same('80.00', $p['payload']['receipt_amount']);
        Assert::same(hash('sha256', 'alumna.exemple@example.org'), $p['recipient_hash']);
        Assert::same(false, str_contains(json_encode($p), 'alumna.exemple@example.org'));
    },
    'UC023 ordinary and installment notification idempotency never alias' => static function (): void {
        $ordinary = uc002NoticePlan(uc002NoticeFixture());
        $fraction = uc002NoticePlan(uc023InstallmentNoticeFixture());
        Assert::notSame($ordinary['idempotency_key'], $fraction['idempotency_key']);
        Assert::same($ordinary['uuid_payment'], $fraction['uuid_payment']);
    },
    'UC023 canonical atomic first F1+CHARGE can enqueue a receipt notice' => static function (): void {
        $f = uc023InstallmentNoticeFixture();
        $f['payment']['IDEMPOTENCY_KEY'] = 'PAYMENT|SIF|ISSUE|IDPAG:150|RECEIPT:'
            . hash('sha256', 'BANCO-123');
        $notice = uc002NoticePlan($f);
        Assert::same('MANUAL_INSTALLMENT_RECEIPT', $notice['template_code']);
        Assert::same('80.00', $notice['payload']['receipt_amount']);
        Assert::same('NOTIFY|MANUAL_INSTALLMENT_RECEIPT|PAYMENT:' .
            $f['payment']['UUID_PAYMENT'], $notice['idempotency_key']);
        Assert::same($notice, uc002NoticePlan($f));
    },
    'UC023 canonical issuer key cannot claim a different bank transfer' => static function (): void {
        $f = uc023InstallmentNoticeFixture();
        $f['payment']['IDEMPOTENCY_KEY'] = 'PAYMENT|SIF|ISSUE|IDPAG:150|RECEIPT:'
            . hash('sha256', 'BANCO-123');
        $f['payment']['REFERENCIA_BANCARIA'] = 'BANCO-124';
        Assert::throws(SifException::class, static fn() => uc002NoticePlan($f), 409);
    },
    'UC023 canonical issuer key cannot claim another IDPAG' => static function (): void {
        $f = uc023InstallmentNoticeFixture();
        $f['payment']['IDEMPOTENCY_KEY'] = 'PAYMENT|SIF|ISSUE|IDPAG:151|RECEIPT:'
            . hash('sha256', 'BANCO-123');
        Assert::throws(SifException::class, static fn() => uc002NoticePlan($f), 409);
    },
    'UC023 canonical issuer key must be complete and exact' => static function (): void {
        $f = uc023InstallmentNoticeFixture();
        $f['payment']['IDEMPOTENCY_KEY'] = 'PAYMENT|SIF|ISSUE|IDPAG:150|RECEIPT:'
            . substr(hash('sha256', 'BANCO-123'), 0, 63);
        Assert::throws(SifException::class, static fn() => uc002NoticePlan($f), 409);
        $f['payment']['IDEMPOTENCY_KEY'] = 'PAYMENT|SIF|ISSUE|IDPAG:150|RECEIPT:'
            . hash('sha256', 'BANCO-123') . '|EXTRA';
        Assert::throws(SifException::class, static fn() => uc002NoticePlan($f), 409);
    },
    'UC023 canonical issuer key requires authoritative payment IDPAG' => static function (): void {
        $f = uc023InstallmentNoticeFixture();
        $f['payment']['IDEMPOTENCY_KEY'] = 'PAYMENT|SIF|ISSUE|IDPAG:150|RECEIPT:'
            . hash('sha256', 'BANCO-123');
        $f['payment']['IDPAG'] = null;
        Assert::throws(SifException::class, static fn() => uc002NoticePlan($f), 409);
    },
    'UC023 ambiguous legacy receipt identity cannot be notified' => static function (): void {
        $f = uc023InstallmentNoticeFixture();
        $f['payment']['IDEMPOTENCY_KEY'] =
            'MANUAL|FRACCIO|ID_INSC:42|DATA:2026-06-12|IMPORT:80.00|USUARI:adam';
        Assert::throws(SifException::class, static fn() => uc002NoticePlan($f), 409);
    },
    'UC023 manual immutable direct event is eligible' => static function (): void {
        $f = uc023InstallmentNoticeFixture();
        $f['payment']['IDEMPOTENCY_KEY'] = 'MANUAL|FRACCIO|EVENT:BANK-XYZ-123';
        Assert::same('MANUAL_INSTALLMENT_RECEIPT', uc002NoticePlan($f)['template_code']);
    },
    'UC023 cannot notify ordinary receipt labelled as special without event key' => static function (): void {
        $f = uc023InstallmentNoticeFixture();
        unset($f['payment']['IDEMPOTENCY_KEY']);
        Assert::throws(SifException::class, static fn() => uc002NoticePlan($f), 409);
    },
    'UC023 invoice with explicit fiscal discounts is supported without new payers' => static function (): void {
        $f = uc023InstallmentNoticeFixture();
        $f['invoice']['TOTAL'] = '90.00';
        [$sif, $web] = uc002NoticeDbs($f);
        $sif->source['invoice'][0]['TOTAL'] = '90.00';
        $sif->source['lines'][] = [
            'ID' => '8', 'SOURCE_TYPE' => null, 'SOURCE_ID' => null,
            'TOTAL' => '-10.00', 'DESC_IMPORT' => '10.00',
        ];
        $svc = new ManualCourseReceiptNoticeService(new NotificationOutboxRepository(new UuidGenerator()));
        Assert::same('MANUAL_INSTALLMENT_RECEIPT',
            $svc->preview($sif, $web, $f['payment']['UUID_PAYMENT'])['template_code']);
    },
    'UC023 unproven discount is not a valid fiscal participant' => static function (): void {
        $f = uc023InstallmentNoticeFixture();
        $f['invoice']['TOTAL'] = '90.00';
        [$sif, $web] = uc002NoticeDbs($f);
        $sif->source['invoice'][0]['TOTAL'] = '90.00';
        $sif->source['lines'][] = [
            'ID' => '8', 'SOURCE_TYPE' => null, 'SOURCE_ID' => null,
            'TOTAL' => '-10.00', 'DESC_IMPORT' => '5.00',
        ];
        $svc = new ManualCourseReceiptNoticeService(new NotificationOutboxRepository(new UuidGenerator()));
        Assert::throws(SifException::class, static fn() => $svc->preview($sif, $web, $f['payment']['UUID_PAYMENT']), 409);
    },
    'UC023 another positive product line is never silently allocated' => static function (): void {
        $f = uc023InstallmentNoticeFixture();
        [$sif, $web] = uc002NoticeDbs($f);
        $sif->source['lines'][] = [
            'ID' => '8', 'SOURCE_TYPE' => 'INSCRIPCIO',
            'SOURCE_ID' => '43', 'TOTAL' => '40.00',
            'DESC_IMPORT' => '0.00',
        ];
        $svc = new ManualCourseReceiptNoticeService(new NotificationOutboxRepository(new UuidGenerator()));
        Assert::throws(SifException::class, static fn() => $svc->preview($sif, $web, $f['payment']['UUID_PAYMENT']), 409);
    },
    'UC023 a cancelled original invoice cannot authorize an installment notice' => static function (): void {
        $f = uc023InstallmentNoticeFixture();
        $f['invoice']['ESTAT_FACTURA'] = 'CANCELLED';
        Assert::throws(SifException::class, static fn() => uc002NoticePlan($f), 409);
    },
    'UC023 a rectificative series is never a base for installment notice' => static function (): void {
        $f = uc023InstallmentNoticeFixture();
        $f['invoice']['TIPUS_SERIE'] = 'R';
        Assert::throws(SifException::class, static fn() => uc002NoticePlan($f), 409);
    },
    'UC023 invoice allocation amount must reconcile exactly' => static function (): void {
        $f = uc023InstallmentNoticeFixture();
        $f['allocation']['IMPORT_ASSIGNAT'] = '79.99';
        Assert::throws(SifException::class, static fn() => uc002NoticePlan($f));
    },
    'UC023 attribution cannot target another enrollment' => static function (): void {
        $f = uc023InstallmentNoticeFixture();
        $f['fund']['ID_INSC_DESTI'] = '43';
        Assert::throws(SifException::class, static fn() => uc002NoticePlan($f));
    },
    'UC023 notice service reads verified payment and no rectification' => static function (): void {
        $f = uc023InstallmentNoticeFixture();
        [$sif, $web] = uc002NoticeDbs($f);
        $svc = new ManualCourseReceiptNoticeService(new NotificationOutboxRepository(new UuidGenerator()));
        Assert::same(uc002NoticePlan($f), $svc->preview($sif, $web, $f['payment']['UUID_PAYMENT']));
    },
    'UC023 unrelated fiscal relation cannot authorize a receipt' => static function (): void {
        $f = uc023InstallmentNoticeFixture();
        [$sif, $web] = uc002NoticeDbs($f);
        $sif->source['relations'][0]['RELATION_TYPE'] = 'RELATED';
        $svc = new ManualCourseReceiptNoticeService(new NotificationOutboxRepository(new UuidGenerator()));
        Assert::throws(SifException::class, static fn() =>
            $svc->preview($sif, $web, $f['payment']['UUID_PAYMENT']), 409
        );
    },
    'UC023 linked fiscal rectification blocks notice even if invoice still issued' => static function (): void {
        $f = uc023InstallmentNoticeFixture();
        [$sif, $web] = uc002NoticeDbs($f);
        $sif->source['rectifications'] = [
            ['UUID_FACTURA_RECTIFICATIVA' => '55555555-5555-4555-8555-555555555555']
        ];
        $svc = new ManualCourseReceiptNoticeService(new NotificationOutboxRepository(new UuidGenerator()));
        Assert::throws(SifException::class, static fn() => $svc->preview($sif, $web, $f['payment']['UUID_PAYMENT']), 409);
    },
    'UC023 queue requires independent opt in before any outbox writes' => static function (): void {
        $f = uc023InstallmentNoticeFixture();
        [$sif, $web] = uc002NoticeDbs($f);
        $before = getenv('SIF_UC023_MANUAL_INSTALLMENT_NOTICE_ENABLED');
        putenv('SIF_UC023_MANUAL_INSTALLMENT_NOTICE_ENABLED');
        try {
            $svc = new ManualCourseReceiptNoticeService(new NotificationOutboxRepository(new UuidGenerator()));
            Assert::throws(SifException::class, static fn() => $svc->queue($sif, $web, $f['payment']['UUID_PAYMENT']), 503);
            Assert::same(1, $sif->rollbacks);
            Assert::same(0, $sif->commits);
        } finally {
            if ($before === false) putenv('SIF_UC023_MANUAL_INSTALLMENT_NOTICE_ENABLED');
            else putenv('SIF_UC023_MANUAL_INSTALLMENT_NOTICE_ENABLED=' . $before);
        }
    },
    'UC023 composer and worker dry run without SMTP' => static function (): void {
        $f = uc023InstallmentNoticeFixture();
        [$sif, $web] = uc002NoticeDbs($f);
        $plan = uc002NoticePlan($f);
        $row = [
            'STATUS' => 'PENDING', 'PAYLOAD_JSON' => json_encode($plan['payload']),
            'NEXT_ATTEMPT_AT' => null,
        ];
        foreach ([
            'idempotency_key'=>'IDEMPOTENCY_KEY','template_code'=>'TEMPLATE_CODE',
            'template_version'=>'TEMPLATE_VERSION','recipient_type'=>'RECIPIENT_TYPE',
            'recipient_hash'=>'RECIPIENT_HASH','uuid_payment'=>'UUID_PAYMENT',
            'uuid_factura'=>'UUID_FACTURA','correlation_id'=>'CORRELATION_ID'
        ] as $key => $column) $row[$column] = $plan[$key];
        $prepared = (new ManualCourseReceiptMailComposer())->prepare($sif, $web, $row);
        Assert::same(true, $prepared['ready']);
        Assert::stringContainsString('fracció', $prepared['subject']);
        Assert::stringContainsString('80.00 EUR', $prepared['text']);
        Assert::same([], $prepared['attachments']);
        $uuid = '33333333-3333-4333-8333-333333333333';
        $sif->source['notice'] = [$row + ['UUID_NOTIFICATION'=>$uuid]];
        $worker = new ManualCourseReceiptDeliveryWorker(
            new NotificationOutboxDeliveryService(new UuidGenerator()),
            new ManualCourseReceiptMailComposer()
        );
        $out = $worker->processOne($sif, $web, $uuid, false);
        Assert::same('SIMULATED_READY', $out['status']);
        Assert::same(false, $out['sent']);
        Assert::same(0, $sif->commits);
    },
    'UC023 wrong template and stale outbox are not delivered' => static function (): void {
        $f = uc023InstallmentNoticeFixture();
        [$sif, $web] = uc002NoticeDbs($f);
        $p = uc002NoticePlan($f);
        $row = [
            'STATUS'=>'PENDING','PAYLOAD_JSON'=>json_encode($p['payload']),
            'IDEMPOTENCY_KEY'=>$p['idempotency_key'],
            'TEMPLATE_CODE'=>'MANUAL_COURSE_RECEIPT', 'TEMPLATE_VERSION'=>'v1',
            'RECIPIENT_TYPE'=>'ALUMNE','RECIPIENT_HASH'=>$p['recipient_hash'],
            'UUID_PAYMENT'=>$p['uuid_payment'],'UUID_FACTURA'=>$p['uuid_factura'],
            'CORRELATION_ID'=>$p['correlation_id'],
        ];
        Assert::throws(SifException::class, static fn() =>
            (new ManualCourseReceiptMailComposer())->prepare($sif, $web, $row), 409
        );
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
    'UC058 reordered JSON object preserves ordinary and installment receipt' => static function (): void {
        foreach ([uc002NoticeFixture(), uc023InstallmentNoticeFixture()] as $f) {
            [$sif,$web] = uc002NoticeDbs($f);
            $p = uc002NoticePlan($f);
            $row = uc058ManualOutboxRow($p, array_reverse($p['payload'], true));
            $composer = new ManualCourseReceiptMailComposer();
            $expected = $composer->prepare($sif,$web,uc058ManualOutboxRow($p,$p['payload']));
            Assert::same($expected, $composer->prepare($sif,$web,$row));
            $row['STATUS'] = 'SENDING';
            Assert::same($expected, $composer->prepare($sif,$web,$row));
        }
    },
    'UC058 reordered payload never relaxes field or scalar type identity' => static function (): void {
        foreach ([uc002NoticeFixture(), uc023InstallmentNoticeFixture()] as $f) {
            [$sif,$web] = uc002NoticeDbs($f);
            $p = uc002NoticePlan($f);
            $base = array_reverse($p['payload'], true);
            $missing = $base; unset($missing['method']);
            $extra = $base; $extra['unexpected'] = null;
            $changed = $base; $changed['receipt_amount'] = '80.01';
            $numeric = $base; $numeric['receipt_amount'] = 80;
            $stringId = $base; $stringId['id_insc'] = '42';
            $nested = $base; $nested['method'] = ['TRANSFERENCIA'];
            foreach ([$missing,$extra,$changed,$numeric,$stringId,$nested] as $payload) {
                $row = uc058ManualOutboxRow($p,$payload);
                Assert::throws(SifException::class, static fn() =>
                    (new ManualCourseReceiptMailComposer())->prepare($sif,$web,$row), 409);
            }
        }
    },
    'UC058 reordered JSON worker preview stays read only' => static function (): void {
        foreach ([uc002NoticeFixture(), uc023InstallmentNoticeFixture()] as $f) {
            [$sif,$web] = uc002NoticeDbs($f);
            $p = uc002NoticePlan($f);
            $row = uc058ManualOutboxRow($p,array_reverse($p['payload'],true));
            $uuid = '33333333-3333-4333-8333-333333333333';
            $sif->source['notice'] = [$row + ['UUID_NOTIFICATION'=>$uuid]];
            $worker = new ManualCourseReceiptDeliveryWorker(
                new NotificationOutboxDeliveryService(new UuidGenerator()),
                new ManualCourseReceiptMailComposer()
            );
            $out = $worker->processOne($sif,$web,$uuid,false);
            Assert::same('SIMULATED_READY',$out['status']);
            Assert::same(false,$out['sent']);
            Assert::same(0,$sif->commits);
            Assert::same(0,$sif->rollbacks);
        }
    },

];

$passed = $failed = 0;
foreach ($cases as $label => $fn) {
    try { $fn(); echo "[PASS] {$label}\n"; ++$passed; }
    catch (Throwable $error) { echo "[FAIL] {$label}: ".$error->getMessage()."\n"; ++$failed; }
}
echo "UC002 manual notice offline: {$passed} passed / {$failed} failed\n";
exit($failed === 0 && $passed === count($cases) ? 0 : 1);
