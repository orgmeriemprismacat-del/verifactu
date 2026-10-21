<?php
declare(strict_types=1);

/**
 * Standalone synthetic integration of the REAL PACK SIF status service and
 * policy using fake read-only PDO/result repositories. Run in its own process.
 * Never connects to MySQL, Redsys or a real payment ledger.
 */
namespace Prisma\Sif\Exception {
    class SifException extends \RuntimeException {
        public static function validation(string $message): self { return new self($message, 400); }
        public static function notFound(string $message): self { return new self($message, 404); }
        public static function conflict(string $message): self { return new self($message, 409); }
    }
}
namespace Prisma\Sif\Repository {
    class RedsysPaymentIntentRepository {
        public function findByDsOrder(\PDO $db, string $order): ?array { return $db->intent; }
    }
    class RedsysNotificationRepository {
        public function findByDsOrder(\PDO $db, string $order): ?array { return $db->notification; }
    }
    class RedsysCallbackQueueRepository {
        public function findByNotificationId(\PDO $db, int $id): ?array { return $db->job; }
    }
}
namespace {
    require dirname(__DIR__) . '/src/Service/SharedDeclaredPayerIdentityPolicy.php';
    require dirname(__DIR__) . '/src/Service/SharedReceiptCheckoutPayerResolver.php';
    require dirname(__DIR__) . '/src/Service/PackReturnFiscalProjectionPolicy.php';
    require dirname(__DIR__) . '/src/Service/PackReturnReceiptStatusPolicy.php';
    require dirname(__DIR__) . '/src/Service/RedsysPackPaymentStatusService.php';

    final class Uc015ReadOnlyPdo extends \PDO {
        public array $intent = [], $charge = [], $allocations = [], $funds = [], $signed = [], $queries = [];
        public ?array $notification = [], $job = [];
        public function __construct() {}
        public function prepare(string $query, array $options = []): \PDOStatement|false {
            $this->queries[] = $query;
            return new Uc015ReadOnlyStatement($this, $query);
        }
    }
    final class Uc015ReadOnlyStatement extends \PDOStatement {
        public function __construct(private Uc015ReadOnlyPdo $db, private string $sql) {}
        public function execute(?array $params = null): bool { return true; }
        public function fetchAll(int $mode = \PDO::FETCH_DEFAULT, ...$args): array {
            if (str_contains($this->sql, 'FROM redsys_signed_callback_evidence')) return $this->db->signed;
            if (str_contains($this->sql, 'FROM payment_transaction')) return $this->db->charge;
            if (str_contains($this->sql, 'FROM payment_allocation')) return $this->db->allocations;
            if (str_contains($this->sql, 'FROM enrollment_fund_movement')) return $this->db->funds;
            throw new \RuntimeException('Unexpected SIF query');
        }
    }
    $a = '00000000-0000-4000-8000-000000000001';
    $b = '00000000-0000-4000-8000-000000000002';
    $c = '00000000-0000-4000-8000-000000000003';
    $d = '00000000-0000-4000-8000-000000000004';
    $e = '00000000-0000-4000-8000-000000000005'; // operation
    $f = '00000000-0000-4000-8000-000000000006'; // fund #1
    $g = '00000000-0000-4000-8000-000000000007'; // fund #2
    $db = new Uc015ReadOnlyPdo();
    $db->intent = ['SOURCE_TYPE'=>'PACK', 'SOURCE_ID'=>'17', 'IDPAG'=>950,
        'DS_ORDER'=>'123456789012', 'UUID_INTENT'=>$d, 'STATUS'=>'PENDING',
        'EXPECTED_AMOUNT'=>'80.00', 'CURRENCY'=>'EUR', 'TERMINAL'=>'1',
        'SNAPSHOT_JSON'=>json_encode(['pack'=>['ID_PACK'=>17], 'operation'=>['uuid'=>$e], 'items'=>[
            ['inscription'=>['ID'=>701,'IDPAG'=>950]],
            ['inscription'=>['ID'=>702,'IDPAG'=>950]],
        ]], JSON_THROW_ON_ERROR)];
    $db->notification = ['ID'=>11, 'DS_ORDER'=>'123456789012', 'IDPAG'=>950,
        'STATUS'=>'VALIDATED', 'SIGNATURE_VALID'=>1, 'RESPONSE_CODE'=>'0000',
        'IMPORT'=>'80.00', 'CURRENCY_CODE'=>'978', 'TERMINAL'=>'1'];
    $db->job = ['UUID_INTENT'=>$d, 'NOTIFICATION_ID'=>11, 'STATUS'=>'PROCESSED',
        'UUID_PAYMENT'=>$a, 'UUID_FACTURA'=>$b,
        'RESULT_JSON'=>json_encode(['ok'=>true, 'uuid_payment'=>$a, 'uuid_factura'=>$b])];
    $db->charge = [['UUID_PAYMENT'=>$a, 'DS_ORDER'=>'123456789012', 'IDPAG'=>950,
        'TIPUS_MOVIMENT'=>'CHARGE', 'ESTAT'=>'CONFIRMED', 'IMPORT'=>'80.00',
        'METODE'=>'REDSYS', 'SOURCE_CHANNEL'=>'REDSYS', 'PROVIDER_REF'=>'123456789012']];
    $db->allocations = [
        ['TIPUS_ASSIGNACIO'=>'INVOICE_PAYMENT','UUID_FACTURA'=>$b, 'IMPORT_ASSIGNAT'=>'30.00', 'ESTAT_FACTURA'=>'ISSUED','FISCAL_RECIPIENT_NIF'=>'12345678Z', 'FISCAL_NUM_VISIBLE'=>'F1/1'],
        ['TIPUS_ASSIGNACIO'=>'INVOICE_PAYMENT','UUID_FACTURA'=>$c, 'IMPORT_ASSIGNAT'=>'50.00', 'ESTAT_FACTURA'=>'ISSUED','FISCAL_RECIPIENT_NIF'=>'12345678Z', 'FISCAL_NUM_VISIBLE'=>'F1/2'],
    ];
    $db->funds = [
        ['UUID_FACTURA'=>$b, 'IMPORT'=>'30.00', 'CURRENCY'=>'EUR',
            'ID_INSC_DESTI'=>701, 'SOURCE_TYPE'=>'INSCRIPCIO', 'SOURCE_ID'=>'701',
            'UUID_MOVEMENT'=>$f,'UUID_OPERATION'=>$e,'CORRELATION_ID'=>'REDSYS|123456789012',
            'ID_FACTURA_LINIA'=>101,'OWNER_MOVEMENT'=>$f,'OWNER_PAYMENT'=>$a,'FUND_OWNER_SOURCE_TYPE'=>'PACK',
            'OWNER_PAYER_TYPE'=>'PERSON','OWNER_PAYER_REF'=>'NIF:12345678Z',
            'OWNER_FUND_TYPE'=>'PERSON','OWNER_FUND_REF'=>'NIF:12345678Z',
            'OWNER_BASIS'=>'DIRECT','OWNER_EVIDENCE_REF'=>null],
        ['UUID_FACTURA'=>$c, 'IMPORT'=>'50.00', 'CURRENCY'=>'EUR',
            'ID_INSC_DESTI'=>702, 'SOURCE_TYPE'=>'INSCRIPCIO', 'SOURCE_ID'=>'702',
            'UUID_MOVEMENT'=>$g,'UUID_OPERATION'=>$e,'CORRELATION_ID'=>'REDSYS|123456789012',
            'ID_FACTURA_LINIA'=>102,'OWNER_MOVEMENT'=>$g,'OWNER_PAYMENT'=>$a,'FUND_OWNER_SOURCE_TYPE'=>'PACK',
            'OWNER_PAYER_TYPE'=>'PERSON','OWNER_PAYER_REF'=>'NIF:12345678Z',
            'OWNER_FUND_TYPE'=>'PERSON','OWNER_FUND_REF'=>'NIF:12345678Z',
            'OWNER_BASIS'=>'DIRECT','OWNER_EVIDENCE_REF'=>null],
    ];
    $service = new \Prisma\Sif\Service\RedsysPackPaymentStatusService(
        new \Prisma\Sif\Repository\RedsysPaymentIntentRepository(),
        new \Prisma\Sif\Repository\RedsysNotificationRepository(),
        new \Prisma\Sif\Repository\RedsysCallbackQueueRepository()
    );
    $checks = 0;
    function uc015StatusCheck(bool $condition, string $why): void {
        global $checks;
        if (!$condition) throw new \RuntimeException('FAIL: ' . $why);
        ++$checks;
    }
    function uc015StatusReject(callable $call, string $why): void {
        global $checks;
        try { $call(); }
        catch (\Prisma\Sif\Exception\SifException) { ++$checks; return; }
        throw new \RuntimeException('Expected rejection: ' . $why);
    }
    $status = $service->status($db, '123456789012', 950, $d);
    uc015StatusCheck($status['status'] === 'CONFIRMED'
        && $status['uuid_payment'] === $a && $status['invoice_count'] === 2,
        'valid CHARGE allocated to two real F1');
    // DEC-UC088: one CHARGE may cover multiple F1 only for ONE fiscal receiver.
    $fiscalBefore = $db->allocations;
    $db->allocations[1]['FISCAL_RECIPIENT_NIF'] = 'B12345678';
    uc015StatusCheck($service->status($db, '123456789012', 950, $d)['status'] === 'REVIEW',
        'one Redsys CHARGE cannot confirm F1 issued to two different recipients');
    $db->allocations = $fiscalBefore;
    unset($db->allocations[1]['FISCAL_RECIPIENT_NIF']);
    uc015StatusCheck($service->status($db, '123456789012', 950, $d)['status'] === 'REVIEW',
        'missing fiscal invoice NIF must not confirm a paid receipt');
    $db->allocations = $fiscalBefore;
    uc015StatusCheck($status['uuid_intent'] === $d
        && $status['document_status'] === 'NOT_CHECKED', 'exact verified intent and PDF unavailable');
    uc015StatusCheck(count($db->queries) === 4, 'signed custody plus three ledger SELECT statements');
    uc015StatusCheck(str_contains($db->queries[2], 'pa.TIPUS_ASSIGNACIO'), 'query original assignment type');
    uc015StatusCheck(str_contains($db->queries[2], 'f.NUM_VISIBLE AS FISCAL_NUM_VISIBLE'),
        'the SIF status query fetches real immutable F1 number');
    uc015StatusCheck(str_contains($db->queries[2], 'f.BILLING_NIF_CIF AS FISCAL_RECIPIENT_NIF'),
        'the status query reads authoritative invoice receiver NIF');
    uc015StatusCheck(str_contains($db->queries[1], 'METODE, SOURCE_CHANNEL, PROVIDER_REF'),
        'receipt SELECT includes the authoritative Redsys payment origin');
    uc015StatusCheck(str_contains($db->queries[1], 'BINARY DS_ORDER = BINARY ?'),
        'case-sensitive physical DS_ORDER');
    uc015StatusCheck(str_contains($db->queries[3], 'shared_receipt_fund_ownership'),
        'every fund lot must read the immutable original owner');
    uc015StatusCheck(str_contains($db->queries[3], 'fm.UUID_OPERATION')
        && str_contains($db->queries[3], 'fm.CORRELATION_ID'),
        'every fund lot must bind the frozen operation and Redsys order');
    uc015StatusCheck(!preg_match('/\b(INSERT|UPDATE|DELETE)\b/i', implode(' ', $db->queries)),
        'no business writes');
    // Stronger postsettlement RESULT_JSON from the real shared worker.
    // This must agree with immutable invoice numbers read from SIF.
    $savedWorker = $db->job;
    $workerProjection = [
        'ok'=>true, 'uuid_payment'=>$a, 'uuid_factura'=>$b,
        'new_invoice_uuid'=>null,
        'invoice_allocations'=>[
            ['uuid_factura'=>$b,'amount'=>'30.00'],
            ['uuid_factura'=>$c,'amount'=>'50.00'],
        ],
        'fiscal_documents'=>[
            ['uuid_factura'=>$b,'num_visible'=>'F1/1','allocated_amount'=>'30.00',
                'status'=>['invoice'=>'ISSUED','payment'=>'PARTIAL','aeat'=>'PENDING']],
            ['uuid_factura'=>$c,'num_visible'=>'F1/2','allocated_amount'=>'50.00',
                'status'=>['invoice'=>'ISSUED','payment'=>'PAID','aeat'=>'ACCEPTED']],
        ],
        'fiscal_document_count'=>2, 'fiscal_document_scope'=>'MULTIPLE',
    ];
    $db->job['RESULT_JSON'] = json_encode($workerProjection, JSON_THROW_ON_ERROR);
    uc015StatusCheck($service->status($db, '123456789012', 950, $d)['status'] === 'CONFIRMED',
        'terminal worker fiscal numbers match SIF immutable invoice numbers');
    $alteredWorker = $workerProjection;
    $alteredWorker['fiscal_documents'][0]['num_visible'] = 'F1/OTHER';
    $db->job['RESULT_JSON'] = json_encode($alteredWorker, JSON_THROW_ON_ERROR);
    uc015StatusCheck($service->status($db, '123456789012', 950, $d)['status'] === 'REVIEW',
        'worker fiscal number changed despite matching money and invoice UUID');
    $db->job['RESULT_JSON'] = json_encode($workerProjection, JSON_THROW_ON_ERROR);
    $db->allocations[0]['FISCAL_NUM_VISIBLE'] = 'F1/OTHER';
    uc015StatusCheck($service->status($db, '123456789012', 950, $d)['status'] === 'REVIEW',
        'current SIF fiscal number differs from the signed worker result');
    $db->allocations[0]['FISCAL_NUM_VISIBLE'] = 'F1/1';
    $workerProjection['fiscal_documents'][0]['status']['payment'] = 'PAID';
    $workerProjection['fiscal_documents'][0]['status']['aeat'] = 'ACCEPTED';
    $db->job['RESULT_JSON'] = json_encode($workerProjection, JSON_THROW_ON_ERROR);
    uc015StatusCheck($service->status($db, '123456789012', 950, $d)['status'] === 'CONFIRMED',
        'mutating financial and AEAT states do not alter the immutable F1 number');
    $db->job = $savedWorker;
    uc015StatusReject(fn() => $service->status($db, '123456789012', 950, $b), 'foreign UUID_INTENT');
    uc015StatusReject(fn() => $service->status($db, '123456789012', 950, 'invalid'), 'malformed UUID');
    uc015StatusReject(fn() => $service->status($db, '123456789013', 950, $d), 'foreign DS_ORDER');
    uc015StatusReject(fn() => $service->status($db, '123456789012', 951, $d), 'foreign IDPAG');
    $saved = $db->intent;
    $db->intent['SOURCE_TYPE'] = 'GRUP';
    uc015StatusReject(fn() => $service->status($db, '123456789012', 950, $d), 'other channel');
    $db->intent = $saved;
    $saved = $db->notification; $db->notification = null;
    $savedCharge = $db->charge; $db->charge = [];
    uc015StatusCheck($service->status($db, '123456789012', 950, $d)['status'] === 'PENDING',
        'no callback and no charge remains PENDING');
    uc015StatusCheck(str_contains(end($db->queries), 'FROM payment_transaction'),
        'PENDING consults the ledger before returning');
    $db->charge = $savedCharge;
    $db->notification = $saved;
    // No callback + no physical CHARGE is PENDING only for a real, unexpired
    // PENDING intent; never for an inconsistent process state or invalid UTC.
    $savedNotice = $db->notification;
    $savedJob = $db->job;
    $savedCharge = $db->charge;
    $savedIntent = $db->intent;
    $db->notification = null;
    $db->job = null;
    $db->charge = [];
    $db->intent['STATUS'] = 'PROCESSING';
    uc015StatusCheck($service->status($db, '123456789012', 950, $d)['status'] === 'REVIEW',
        'processing intent without bank callback cannot be PENDING');
    $db->intent['STATUS'] = 'PROCESSED';
    uc015StatusCheck($service->status($db, '123456789012', 950, $d)['status'] === 'REVIEW',
        'processed intent without bank callback cannot be PENDING');
    $db->intent['STATUS'] = 'PENDING';
    $db->intent['EXPIRES_AT'] = '2100-02-31 12:00:00';
    uc015StatusCheck($service->status($db, '123456789012', 950, $d)['status'] === 'REVIEW',
        'normalized impossible UTC date cannot appear PENDING');
    $db->intent['EXPIRES_AT'] = '2100-01-01 00:00:00';
    uc015StatusCheck($service->status($db, '123456789012', 950, $d)['status'] === 'PENDING',
        'canonical future UTC date is PENDING');
    $db->intent = $savedIntent;
    $db->charge = $savedCharge;
    $db->notification = $savedNotice;
    $db->job = $savedJob;
    $saved = $db->job; $db->job = ['STATUS'=>'INCIDENT','UUID_INTENT'=>$d,'NOTIFICATION_ID'=>11];
    uc015StatusCheck($service->status($db, '123456789012', 950, $d)['status'] === 'REVIEW',
        'worker incident');
    $db->job = $saved;
    $saved = $db->charge; $db->charge = [$saved[0], $saved[0]];
    uc015StatusCheck($service->status($db, '123456789012', 950, $d)['status'] === 'REVIEW',
        'duplicated physical charge');
    $db->charge = $saved;
    $saved = $db->funds; $db->funds = [];
    uc015StatusCheck($service->status($db, '123456789012', 950, $d)['status'] === 'REVIEW',
        'no original enrollment fund lots');
    $db->funds = $saved;
    $saved = $db->allocations;
    $db->allocations = [['TIPUS_ASSIGNACIO'=>'INVOICE_PAYMENT','UUID_FACTURA'=>$b,'IMPORT_ASSIGNAT'=>'79.99','ESTAT_FACTURA'=>'ISSUED','FISCAL_RECIPIENT_NIF'=>'12345678Z']];
    uc015StatusCheck($service->status($db, '123456789012', 950, $d)['status'] === 'REVIEW',
        'fiscal allocation differs from charge');
    $db->allocations = $saved;
    // Contradictory/unknown allocation types must fail closed even if amounts reconcile.
    $saved = $db->allocations;
    $db->allocations[0]['TIPUS_ASSIGNACIO'] = 'CREDIT_BALANCE';
    uc015StatusCheck($service->status($db, '123456789012', 950, $d)['status'] === 'REVIEW', 'reject non-invoice assignment');
    unset($db->allocations[0]['TIPUS_ASSIGNACIO']);
    uc015StatusCheck($service->status($db, '123456789012', 950, $d)['status'] === 'REVIEW', 'reject absent assignment type');
    $db->allocations = $saved;
    // Terminal states must not conceal an existing financial movement.
    $savedNotice = $db->notification;
    $savedJob = $db->job;
    $savedCharge = $db->charge;
    $db->job = null;
    $db->notification = array_replace($savedNotice, [
        'STATUS'=>'ERROR', 'RESPONSE_CODE'=>'0180'
    ]);
    $db->charge = [];
    uc015StatusCheck($service->status($db, '123456789012', 950, $d)['status'] === 'REJECTED',
        'signed bank rejection without a recorded movement');
    $db->charge = $savedCharge;
    uc015StatusCheck($service->status($db, '123456789012', 950, $d)['status'] === 'REVIEW',
        'signed bank rejection with a stored movement');
    $db->notification = null;
    $db->intent['STATUS'] = 'CANCELLED';
    uc015StatusCheck($service->status($db, '123456789012', 950, $d)['status'] === 'REVIEW',
        'cancelled intent with a stored movement');
    $db->intent['STATUS'] = 'PENDING';
    uc015StatusCheck($service->status($db, '123456789012', 950, $d)['status'] === 'REVIEW',
        'missing callback with a stored movement');
    $db->notification = $savedNotice;
    uc015StatusCheck($service->status($db, '123456789012', 950, $d)['status'] === 'REVIEW',
        'accepted callback without a job but with a stored movement');
    $db->job = ['STATUS'=>'RETRY', 'UUID_INTENT'=>$d, 'NOTIFICATION_ID'=>11];
    uc015StatusCheck($service->status($db, '123456789012', 950, $d)['status'] === 'REVIEW',
        'retrying worker with a recorded movement');
    $db->job = $savedJob;
    $db->charge = $savedCharge;
    $db->notification = $savedNotice;
    // The actual read-only service may only confirm memberships frozen in
    // the validated SIF intent, even when all ledger cents reconcile.
    $saved = $db->funds;
    $db->funds[0]['ID_INSC_DESTI'] = 703;
    $db->funds[0]['SOURCE_ID'] = '703';
    uc015StatusCheck($service->status($db, '123456789012', 950, $d)['status'] === 'REVIEW',
        'foreign enrollment fund attribution must be rejected');
    $db->funds = $saved;
    $saved = $db->intent;
    $db->intent['SNAPSHOT_JSON'] = '{bad';
    uc015StatusCheck($service->status($db, '123456789012', 950, $d)['status'] === 'REVIEW',
        'invalid frozen PACK snapshot must reject positive return');
    $db->intent = $saved;
    // Money/UUID agreement alone is not Redsys payment-origin evidence.
    // A forged/legacy foreign channel must never yield a confirmed receipt.
    $savedCharge = $db->charge;
    foreach ([
        ['METODE'=>'TRANSFER'],
        ['SOURCE_CHANNEL'=>'INTRANET'],
        ['PROVIDER_REF'=>'123456789013'],
    ] as $bad) {
        $db->charge = [array_replace($savedCharge[0], $bad)];
        uc015StatusCheck($service->status($db, '123456789012', 950, $d)['status'] === 'REVIEW',
            'wrong Redsys economic origin must be reviewed');
    }
    foreach (['METODE', 'SOURCE_CHANNEL', 'PROVIDER_REF'] as $absent) {
        $db->charge = [array_diff_key($savedCharge[0], [$absent => true])];
        uc015StatusCheck($service->status($db, '123456789012', 950, $d)['status'] === 'REVIEW',
            'missing Redsys economic origin must be reviewed');
    }
    $db->charge = $savedCharge;
    $saved = $db->funds;
    foreach ([
        ['UUID_OPERATION'=>$d],
        ['CORRELATION_ID'=>'REDSYS|123456789013'],
        ['FUND_OWNER_SOURCE_TYPE'=>'GRUP'],
        ['OWNER_PAYMENT'=>$d],
        ['OWNER_MOVEMENT'=>null],
        ['ID_FACTURA_LINIA'=>null],
    ] as $badLot) {
        $db->funds = [array_replace($saved[0], $badLot), $saved[1]];
        uc015StatusCheck($service->status($db, '123456789012', 950, $d)['status'] === 'REVIEW',
            'foreign/ownerless fund lot must not be confirmed');
    }
    $db->funds = [array_replace($saved[0], ['IMPORT'=>'15.00']),
        array_replace($saved[0], ['IMPORT'=>'15.00','UUID_MOVEMENT'=>$d,'OWNER_MOVEMENT'=>$d]),
        $saved[1]];
    uc015StatusCheck($service->status($db, '123456789012', 950, $d)['status'] === 'REVIEW',
        'duplicate invoice line and beneficiary must not be confirmed');
    $db->funds = $saved;
    // Signed custody from the shared Redsys ingress journal is authoritative
    // when present, but older pre-journal receipts remain readable.
    $hash = str_repeat('a', 64);
    $db->notification['PAYLOAD_HASH'] = $hash;
    $signedOk = ['PAYLOAD_HASH'=>$hash, 'IMPORT'=>'80.00',
        'RESPONSE_CODE'=>'0000', 'STATUS'=>'CAPTURED'];
    $db->signed = [$signedOk];
    uc015StatusCheck($service->status($db, '123456789012', 950, $d)['status'] === 'CONFIRMED',
        'coherent captured signed evidence and fully reconciled ledger');
    uc015StatusCheck(str_contains($db->queries[count($db->queries)-4], 'FROM redsys_signed_callback_evidence'),
        'journal read occurs before any positive ledger classification');
    foreach ([
        ['PAYLOAD_HASH'=>str_repeat('b',64)],
        ['IMPORT'=>'80.01'],
        ['RESPONSE_CODE'=>'0080'],
        ['STATUS'=>'REVIEW_REQUIRED'],
        ['PAYLOAD_HASH'=>'invalid']
    ] as $change) {
        $db->signed = [array_replace($signedOk, $change)];
        uc015StatusCheck($service->status($db, '123456789012', 950, $d)['status'] === 'REVIEW',
            'incoherent or quarantined signed evidence fails closed');
    }
    $db->signed = [$signedOk, $signedOk];
    uc015StatusCheck($service->status($db, '123456789012', 950, $d)['status'] === 'REVIEW',
        'duplicate signed custody rows fail closed');
    $db->signed = [$signedOk];
    $saved = $db->notification;
    $db->notification = null;
    uc015StatusCheck($service->status($db, '123456789012', 950, $d)['status'] === 'REVIEW',
        'signed custody without bank notification cannot be presented as pending');
    $db->notification = $saved;
    $db->notification['SIGNATURE_VALID'] = 0;
    uc015StatusCheck($service->status($db, '123456789012', 950, $d)['status'] === 'REVIEW',
        'signed custody with invalid notification signature');
    $db->notification = $saved;
    $db->notification['STATUS'] = 'ERROR';
    $db->notification['RESPONSE_CODE'] = '0180';
    $db->job = null; $db->charge = [];
    $db->signed = [array_replace($signedOk, ['RESPONSE_CODE'=>'0180'])];
    uc015StatusCheck($service->status($db, '123456789012', 950, $d)['status'] === 'REJECTED',
        'coherent signed bank KO without charge remains rejected');
    $db->signed = []; // fixture remains isolated
    $db->notification = $saved;
    $db->job = $savedJob;
    $db->charge = $savedCharge;
    // A structurally valid non-DIRECT owner with an evidence reference is
    // legitimate even if its enrolled beneficiary has a different owner.
    $saved = $db->funds;
    $db->funds[1] = array_replace($saved[1], [
        'OWNER_FUND_TYPE'=>'ENTITY','OWNER_FUND_REF'=>'NIF:B12345678',
        'OWNER_BASIS'=>'THIRD_PARTY','OWNER_EVIDENCE_REF'=>'CONSENT:702',
    ]);
    uc015StatusCheck($service->status($db, '123456789012', 950, $d)['status'] === 'CONFIRMED',
        'different fund owner with stored evidence and same payer');
    foreach ([
        ['OWNER_PAYER_TYPE'=>'UNKNOWN'],
        ['OWNER_PAYER_REF'=>''],
        ['OWNER_FUND_TYPE'=>'UNKNOWN'],
        ['OWNER_FUND_REF'=>''],
        ['OWNER_BASIS'=>'UNVERIFIED'],
        ['OWNER_FUND_TYPE'=>'ENTITY','OWNER_BASIS'=>'DIRECT'],
        ['OWNER_FUND_TYPE'=>'ENTITY','OWNER_BASIS'=>'THIRD_PARTY','OWNER_EVIDENCE_REF'=>null],
        ['OWNER_PAYER_REF'=>'NIF:FOREIGN'],
    ] as $bad) {
        $db->funds = [$saved[0],array_replace($saved[1],$bad)];
        uc015StatusCheck($service->status($db, '123456789012', 950, $d)['status'] === 'REVIEW',
            'foreign or incomplete owner evidence cannot confirm a PACK receipt');
    }
    $db->funds = [$saved[0],array_replace($saved[1],[
        'UUID_MOVEMENT'=>$f,'OWNER_MOVEMENT'=>$f,
    ])];
    uc015StatusCheck($service->status($db, '123456789012', 950, $d)['status'] === 'REVIEW',
        'duplicate fund movement UUID must not count twice');
    $db->funds = $saved;
    uc015StatusCheck(str_contains(implode(' ', $db->queries), 'o.PAYER_TYPE AS OWNER_PAYER_TYPE')
        && str_contains(implode(' ', $db->queries), 'o.OWNERSHIP_BASIS AS OWNER_BASIS'),
        'status query preserves original payer and ownership evidence');
    // Frozen declared payer/consent must agree with immutable fund ownership.
    // Use the existing pure settlement contract to produce the legitimate
    // owner hash, not a second hand-coded payer classification.
    $baseIntent = $db->intent;
    $baseFunds = $db->funds;
    $checkout = json_decode($baseIntent['SNAPSHOT_JSON'],true,16,JSON_THROW_ON_ERROR);
    $checkout['payment'] = ['idpag'=>950,'amount'=>'80.00'];
    $checkout['confirmed_billing'] = ['name'=>'Confirmed recipient','nif'=>'12345678Z'];
    $checkout['declared_payer'] = [
        'source'=>'PAY_CHECKOUT_DECLARED','name'=>'Original pack payer','document'=>'12345678Z',
    ];
    $checkout['confirmed_pack_scope'] = [
        'idpag'=>950,'pack_id'=>17,'amount'=>'80.00','inscription_ids'=>[701,702],
        'snapshot_sha256'=>str_repeat('a',64),
    ];
    $checkout['billing_confirmed_at'] = '2026-10-17T01:00:00Z';
    $db->intent['SNAPSHOT_JSON'] = json_encode($checkout,JSON_THROW_ON_ERROR);
    $approved = (new \Prisma\Sif\Service\SharedReceiptCheckoutPayerResolver())
        ->fromFrozenIntent($db->intent,[
            'source_type'=>'PACK','idpag'=>950,'receipt_reference'=>'123456789012',
            'uuid_operation'=>$e,'receipt_amount'=>'80.00',
        ],[['id_insc'=>701],['id_insc'=>702]]);
    foreach ($db->funds as &$lot) {
        $owner = $approved['owners'][(int)$lot['ID_INSC_DESTI']];
        $lot = array_replace($lot,[
            'OWNER_PAYER_TYPE'=>$approved['payer']['type'],
            'OWNER_PAYER_REF'=>$approved['payer']['ref'],
            'OWNER_FUND_TYPE'=>$owner['type'],
            'OWNER_FUND_REF'=>$owner['ref'],
            'OWNER_BASIS'=>$owner['ownership_basis'],
            'OWNER_EVIDENCE_REF'=>$owner['evidence_ref'],
        ]);
    }
    unset($lot);
    uc015StatusCheck($service->status($db,'123456789012',950,$d)['status']==='CONFIRMED',
        'frozen PAY payer matches recorded receipt owners');
    $currentFunds = $db->funds;
    foreach ($db->funds as &$lot) {
        $lot['OWNER_PAYER_REF'] = 'DOC-SHA256:'.str_repeat('a',64);
        $lot['OWNER_FUND_REF'] = $lot['OWNER_PAYER_REF'];
    }
    unset($lot);
    uc015StatusCheck($service->status($db,'123456789012',950,$d)['status']==='REVIEW',
        'coherently forged payer is different from the frozen declared payer');
    $db->funds = $currentFunds;
    $db->funds[0]['OWNER_EVIDENCE_REF'] = 'PAYER_CONSENT:UNKNOWN';
    uc015StatusCheck($service->status($db,'123456789012',950,$d)['status']==='REVIEW',
        'frozen payer original SHA evidence cannot be substituted');
    $db->funds = $currentFunds;
    $changed = $checkout;
    unset($changed['confirmed_pack_scope']);
    $db->intent['SNAPSHOT_JSON'] = json_encode($changed,JSON_THROW_ON_ERROR);
    uc015StatusCheck($service->status($db,'123456789012',950,$d)['status']==='REVIEW',
        'partially confirmed intent must not fall back to historical payer');
    $db->intent = $baseIntent;
    $db->funds = $baseFunds;
    echo "UC015 PACK status service read-only: {$checks}/{$checks} PASS\n";
}
