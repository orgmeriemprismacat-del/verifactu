<?php

declare(strict_types=1);

// PDO doubles only: no real bank, F1, CHARGE, ALTER, FTP, SMTP or AEAT.
require __DIR__ . '/../src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\ManualFirstFractionAtomicPostcondition;

const UC023_INVOICE = '11111111-1111-4111-8111-111111111111';
const UC023_PAYMENT = '22222222-2222-4222-8222-222222222222';
const UC023_OPERATION = '33333333-3333-4333-8333-333333333333';
const UC023_EVIDENCE = '44444444-4444-4444-8444-444444444444';
const UC023_REFERENCE = 'BANK-UC023-0001';
const UC023_KEY = 'SIF|ISSUE|IDPAG:15|RECEIPT:'.'0c988c1195f5d83a189a';

function uc023PostFixture(): array
{
    $digest = hash('sha256', 'independently confirmed synthetic evidence');
    $prepared = [
        'status' => 'VALIDATED_FISCAL_PAYLOAD_NOT_ISSUED',
        'requires_atomic_issuer' => true,
        'evidence_id' => UC023_EVIDENCE, 'evidence_sha256' => $digest,
        'invoice_payload' => [
            'series' => 'A', 'type' => 'F1',
            'idempotency_key' => UC023_KEY,
            'uuid_operation' => UC023_OPERATION,
            'billing' => ['nif' => 'B12345678'],
            'totals' => [
                'import_base' => '44.44', 'discount' => '4.44',
                'taxable_base' => '40.00', 'iva_regim' => 'EXEMPT',
                'exemption_reason' => 'E1', 'iva_pct' => '0.00',
                'iva_import' => '0.00', 'total' => '40.00'
            ],
            'lines' => [
                [
                    'source_type'=>'INSCRIPCIO','source_id'=>10,
                    'concept'=>'Curs amb descompte','detail'=>'Exempció 20.Uno.9',
                    'import_base'=>'44.44','discount_amount'=>'0.00',
                    'taxable_base'=>'44.44','total'=>'44.44',
                ],
                [
                    'source_type'=>null,'source_id'=>null,
                    'concept'=>'Descompte aprovat','detail'=>'Descompte: PROMO',
                    'discount_origin'=>'PROMO','discount_text'=>'Descompte aprovat',
                    'import_base'=>'0.00','discount_amount'=>'4.44',
                    'taxable_base'=>'-4.44','total'=>'-4.44',
                ],
            ],
            'relations' => [['source_type' => 'INSCRIPCIO', 'source_id' => 10, 'idpag' => 15]],
            'payment' => [
                'idempotency_key' => 'PAYMENT|'.UC023_KEY,
                'movement_type' => 'CHARGE', 'method' => 'TRANSFERENCIA',
                'source_channel' => 'INTRANET',
                'reference' => UC023_REFERENCE, 'idpag' => 15,
                'allocation_type' => 'INSTALLMENT_PAYMENT', 'amount' => '40.00',
            ],
        ],
    ];
    $issued = [
        'ok' => true, 'idempotency_reused' => false,
        'uuid_factura' => UC023_INVOICE, 'uuid_payment' => UC023_PAYMENT,
        'evidence_id' => UC023_EVIDENCE, 'evidence_sha256' => $digest,
    ];
    $tables = [
        'invoice' => [[
            'UUID_FACTURA' => UC023_INVOICE, 'IDEMPOTENCY_KEY' => UC023_KEY,
            'TIPUS_SERIE' => 'A', 'TIPUS_FACTURA' => 'F1',
            'ESTAT_FACTURA' => 'ISSUED', 'SOURCE_CHANNEL' => 'INTRANET',
            'TOTAL' => '40.00', 'BILLING_NIF_CIF' => 'B12345678',
            'NUM_VISIBLE' => 'A2026/000001',
            'IMPORT_BASE' => '44.44', 'DESC_IMPORT' => '4.44',
            'BASE_IMPOSABLE' => '40.00', 'IVA_REGIM' => 'EXEMPT',
            'IVA_PCT' => '0.00', 'IVA_IMPORT' => '0.00',
            'CAUSA_EXEMPCIO_NO_SUBJECTA' => 'E1',
        ]],
        'register' => [[
            'ID' => '77', 'TIPUS_REGISTRE' => 'ALTA', 'FISCAL_ORDER' => '1',
            'HASH_FACT' => hash('sha256', 'synthetic fiscal registration'),
            'HASH_FACT_ANT' => null, 'PAYLOAD_JSON' => '{"fiscal":"approved","lines":[1,2]}',
        ]],
        'control' => [[
            'FACTURA_REGISTRE_ID' => '77', 'PREVIOUS_REGISTRE_ID' => null,
            'RECORD_ACTION' => 'ALTA', 'REJECTION_PREVIOUS' => '0',
            'WITHOUT_PREVIOUS_RECORD' => '0',
            'GENERATOR_VERSION' => 'invoice-repository-v2-aeat-central-mapper',
            'CORRELATION_ID' => UC023_KEY,
        ]],
        'chain' => [[
            'ID' => '1', 'LAST_FISCAL_ORDER' => '1',
            'LAST_HASH' => hash('sha256', 'synthetic fiscal registration'),
        ]],
        'queue' => [[
            'UUID_FACTURA' => UC023_INVOICE,
            'IDEMPOTENCY_KEY' => 'AEAT|' . UC023_KEY,
            'STATUS' => 'PENDING', 'ATTEMPTS' => '0',
            'PAYLOAD_JSON' => '{"lines":[1,2],"fiscal":"approved"}',
        ]],
        'payment' => [[
            'UUID_PAYMENT' => UC023_PAYMENT, 'IDEMPOTENCY_KEY' => 'PAYMENT|'.UC023_KEY,
            'TIPUS_MOVIMENT' => 'CHARGE', 'METODE' => 'TRANSFERENCIA',
            'SOURCE_CHANNEL' => 'INTRANET', 'IMPORT' => '40.00',
            'ESTAT' => 'CONFIRMED', 'IDPAG' => '15',
            'REFERENCIA_BANCARIA' => UC023_REFERENCE, 'DS_ORDER' => null,
        ]],
        'allocation' => [[
            'UUID_FACTURA' => UC023_INVOICE, 'TIPUS_ASSIGNACIO' => 'INSTALLMENT_PAYMENT',
            'IMPORT_ASSIGNAT' => '40.00',
        ]],
        'fund' => [[
            'UUID_FACTURA' => UC023_INVOICE, 'ID_FACTURA_LINIA' => '1001',
            'ID_INSC_DESTI' => '10', 'MOVEMENT_TYPE' => 'EXTERNAL_ALLOCATION',
            'CURRENCY' => 'EUR', 'IMPORT' => '40.00',
        ]],
        'line' => [[
            'UUID_FACTURA' => UC023_INVOICE, 'SOURCE_TYPE' => 'INSCRIPCIO',
            'SOURCE_ID' => '10',
        ]],
        'all_lines' => [
            [
                'ORDRE'=>'1','UUID_FACTURA'=>UC023_INVOICE,
                'SOURCE_TYPE'=>'INSCRIPCIO','SOURCE_ID'=>'10',
                'CONCEPTE'=>'Curs amb descompte','DETALL'=>'Exempció 20.Uno.9',
                'IMPORT_BASE'=>'44.44','DESC_IMPORT'=>'0.00',
                'DESC_ORIGEN'=>null,'DESC_TEXT_VISIBLE'=>null,
                'BASE_IMPOSABLE'=>'44.44','IVA_REGIM'=>'EXEMPT',
                'IVA_PCT'=>'0.00','IVA_IMPORT'=>'0.00',
                'CAUSA_EXEMPCIO_NO_SUBJECTA'=>'E1','TOTAL'=>'44.44',
            ],
            [
                'ORDRE'=>'2','UUID_FACTURA'=>UC023_INVOICE,
                'SOURCE_TYPE'=>null,'SOURCE_ID'=>null,
                'CONCEPTE'=>'Descompte aprovat','DETALL'=>'Descompte: PROMO',
                'IMPORT_BASE'=>'0.00','DESC_IMPORT'=>'4.44',
                'DESC_ORIGEN'=>'PROMO','DESC_TEXT_VISIBLE'=>'Descompte aprovat',
                'BASE_IMPOSABLE'=>'-4.44','IVA_REGIM'=>'EXEMPT',
                'IVA_PCT'=>'0.00','IVA_IMPORT'=>'0.00',
                'CAUSA_EXEMPCIO_NO_SUBJECTA'=>'E1','TOTAL'=>'-4.44',
            ],
        ],
        'relation' => [[
            'UUID_FACTURA' => UC023_INVOICE, 'SOURCE_TYPE' => 'INSCRIPCIO',
            'SOURCE_ID' => '10', 'RELATION_TYPE' => 'ORIGIN',
        ]],
        'coverage' => [[
            'UUID_OPERATION' => UC023_OPERATION, 'COVERED_AMOUNT' => '40.00',
            'ISSUANCE_KEY' => UC023_KEY, 'BILLING_NIF_CIF' => 'B12345678',
        ]],
        'claim' => [[
            'UUID_PAYMENT' => UC023_PAYMENT,
            'RECEIPT_TYPE' => 'BANK_REFERENCE', 'RECEIPT_VALUE' => UC023_REFERENCE,
        ]],
        'audit' => [[
            'ACTION' => 'CREATE', 'RESULT' => 'SUCCEEDED',
            'RESOURCE_TYPE' => 'PAYMENT', 'RESOURCE_ID' => UC023_PAYMENT,
            'SOURCE_CHANNEL' => 'INTRANET', 'REASON_CODE' => 'UC023_FIRST_MANUAL_F1',
            'CHANGESET_JSON' => json_encode([
                'uuid_factura' => UC023_INVOICE, 'uuid_payment' => UC023_PAYMENT,
                'uuid_operation' => UC023_OPERATION, 'inscription_id' => 10,
                'evidence_id' => UC023_EVIDENCE, 'evidence_sha256' => $digest,
                'receipt_reference_hash' => hash('sha256', UC023_REFERENCE),
                'amount' => '40.00',
            ], JSON_THROW_ON_ERROR),
        ]],
    ];
    $fiscalPayload = [
        'uuid_factura' => UC023_INVOICE,
        'num_visible' => $tables['invoice'][0]['NUM_VISIBLE'],
        'fiscal_order' => 1,
        'type' => 'F1',
        'billing' => $prepared['invoice_payload']['billing'],
        'totals' => $prepared['invoice_payload']['totals'],
        'lines' => $prepared['invoice_payload']['lines'],
    ];
    uc023RebuildFiscalProof($tables, $fiscalPayload, null);
    return [$prepared, $issued, $tables];
}

/** Synthetic canonical InvoiceRepository payload, not a fabricated hash. */
function uc023RebuildFiscalProof(array &$tables, array $payload, ?string $previous): void
{
    $jsonFlags = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
        | JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR;
    $tables['register'][0]['PAYLOAD_JSON'] = json_encode($payload, $jsonFlags);
    $tables['register'][0]['FISCAL_ORDER'] = (string) $payload['fiscal_order'];
    $tables['register'][0]['HASH_FACT_ANT'] = $previous;
    $hash = (new \Prisma\Sif\Domain\HashCalculator())->calculate($payload, $previous);
    $tables['register'][0]['HASH_FACT'] = $hash;
    $tables['chain'][0]['LAST_HASH'] = $hash;
    $tables['chain'][0]['LAST_FISCAL_ORDER'] = (string) $payload['fiscal_order'];
    $tables['queue'][0]['PAYLOAD_JSON'] = json_encode(array_reverse($payload, true), $jsonFlags);
}

final class Uc023AtomicFakePdo extends PDO
{
    public array $queries = [];
    public function __construct(public array $rows, public bool $active = true, public bool $prepareFails = false) {}
    public function inTransaction(): bool { return $this->active; }
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        if ($this->prepareFails) return false;
        if (!str_contains($query, 'FOR UPDATE')) throw new RuntimeException('Unlocked fiscal postcondition read');
        $names = [
            'control' => 'FROM factura_registre_control ',
            'chain' => 'FROM fiscal_chain_state',
            'queue' => 'FROM fiscal_queue ',
            'register' => 'FROM factura_registres ',
            'invoice' => 'FROM factura WHERE ',
            'payment' => 'FROM payment_transaction ',
            'allocation' => 'FROM payment_allocation ',
            'fund' => 'FROM enrollment_fund_movement ',
            'all_lines' => 'FROM factura_linia WHERE UUID_FACTURA',
            'line' => 'FROM factura_linia ',
            'relation' => 'FROM fact_rels ',
            'coverage' => 'FROM commercial_course_invoice_coverage',
            'claim' => 'FROM payment_external_receipt_claim',
            'audit' => 'FROM sif_audit_event',
        ];
        foreach ($names as $table => $needle) {
            if (str_contains($query, $needle)) return new Uc023AtomicFakeStatement($this, $table, $query);
        }
        throw new RuntimeException('Unexpected fiscal postcondition query');
    }
}

final class Uc023AtomicFakeStatement extends PDOStatement
{
    public function __construct(private Uc023AtomicFakePdo $db, private string $table, private string $sql) {}
    public function execute(?array $params = null): bool
    {
        $params ??= [];
        $first = $this->table === 'payment' || $this->table === 'allocation' || $this->table === 'fund' || $this->table === 'audit'
            ? UC023_PAYMENT : UC023_INVOICE;
        if ($this->table === 'line') $first = 1001;
        if ($this->table === 'control') $first = 77;
        if ($this->table === 'claim') $first = 'BANK_REFERENCE|'.UC023_REFERENCE;
        if ($this->table === 'chain') {
            if ($params !== [] || !str_contains($this->sql, 'WHERE ID = 1')) {
                throw new RuntimeException('Fiscal chain must be locked by singleton ID');
            }
        } elseif ($params === [] || $params[0] !== $first) {
            throw new RuntimeException('Wrong immutable postcondition lookup');
        }
        if ($this->table === 'relation' && $params !== [UC023_INVOICE, 'INSCRIPCIO', 10, 'ORIGIN']) {
            throw new RuntimeException('Origin lookup must bind exact matrícula and relation');
        }
        $this->db->queries[] = [$this->table, $params, $this->sql];
        return true;
    }
    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        return $this->db->rows[$this->table] ?? [];
    }
}

$passed = $failed = 0;
function uc023AtomicCheck(string $name, callable $test): void
{
    global $passed, $failed;
    try { $test(); echo "PASS $name\n"; ++$passed; }
    catch (Throwable $error) { fwrite(STDERR, "FAIL $name: ".$error->getMessage()."\n"); ++$failed; }
}
function uc023AtomicReject(callable $run): void
{
    try { $run(); }
    catch (SifException $e) { if ($e->getCode() === 409) return; throw $e; }
    throw new RuntimeException('Expected precommit conflict / transaction rollback');
}
function uc023AtomicRun(?callable $mutate = null, bool $active = true): array
{
    [$prepared, $issued, $tables] = uc023PostFixture();
    if ($mutate !== null) $mutate($prepared, $issued, $tables);
    $pdo = new Uc023AtomicFakePdo($tables, $active);
    $out = (new ManualFirstFractionAtomicPostcondition())->assertPersisted($pdo, $prepared, $issued);
    return [$out, $pdo];
}
uc023AtomicCheck('a single complete fiscal F1, CHARGE, lot and receipt claim passes', static function(): void {
    [$out, $pdo] = uc023AtomicRun();
    if ($out['postcondition'] !== 'FISCAL_LEDGER_RECONCILED_WITHIN_TRANSACTION'
        || $out['durable_evidence_audit_verified'] !== true
        || count($pdo->queries) !== 14
        || $out['amount'] !== '40.00') {
        throw new RuntimeException('Incorrect claimed fiscal postcondition or audit readiness');
    }
});
uc023AtomicCheck('a linked previous fiscal ALTA is valid if control and chain agree', static function(): void {
    [$out] = uc023AtomicRun(static function(&$prepared,&$issued,&$rows):void {
        $payload = json_decode($rows['register'][0]['PAYLOAD_JSON'], true, 512, JSON_THROW_ON_ERROR);
        $payload['fiscal_order'] = 2;
        $rows['control'][0]['PREVIOUS_REGISTRE_ID'] = '76';
        uc023RebuildFiscalProof($rows, $payload, str_repeat('c',64));
    });
    if (($out['durable_evidence_audit_verified'] ?? null) !== true) {
        throw new RuntimeException('Previous fiscal ALTA could not be reconciled');
    }
});
uc023AtomicCheck('blank correlation falls back to fiscal idempotency like canonical writer', static function():void {
    [$out]=uc023AtomicRun(static function(&$p,&$i,&$rows){$p['invoice_payload']['correlation_id']='';});
    if (($out['durable_evidence_audit_verified'] ?? null) !== true) throw new RuntimeException('Blank canonical correlation fallback rejected');
});
uc023AtomicCheck('explicit fiscal correlation must be exact in record control', static function():void {
    [$out]=uc023AtomicRun(static function(&$p,&$i,&$rows){
        $p['invoice_payload']['correlation_id']='UC023|ACCOUNTING|777';
        $rows['control'][0]['CORRELATION_ID']='UC023|ACCOUNTING|777';
    });
    if (($out['durable_evidence_audit_verified'] ?? null) !== true) throw new RuntimeException('Canonical explicit correlation rejected');
});
uc023AtomicCheck('conflicting fiscal correlation cannot pass control', static function():void {
    uc023AtomicReject(static fn()=>uc023AtomicRun(static function(&$p,&$i,&$rows){
        $p['invoice_payload']['correlation_id']='UC023|FOREIGN|999';
    }));
});
uc023AtomicCheck('missing open transaction refuses all reads', static fn() =>
    uc023AtomicReject(static fn() => uc023AtomicRun(null, false)));
foreach (array_keys(uc023PostFixture()[2]) as $table) {
    uc023AtomicCheck('missing '.$table.' blocks fiscal commit', static function() use ($table):void {
        uc023AtomicReject(static fn()=>uc023AtomicRun(static function(&$p,&$i,&$rows)use($table){$rows[$table]=[];}));
    });
    uc023AtomicCheck('duplicated '.$table.' blocks fiscal commit', static function() use ($table):void {
        uc023AtomicReject(static fn()=>uc023AtomicRun(static function(&$p,&$i,&$rows)use($table){$rows[$table][]=$rows[$table][0];}));
    });
}
$changes = [
    'wrong fiscal series' => ['invoice','TIPUS_SERIE','R'],
    'wrong line order' => ['all_lines','ORDRE','3'],
    'wrong product exemption' => ['all_lines','CAUSA_EXEMPCIO_NO_SUBJECTA','E2'],
    'tampered gross on product line' => ['all_lines','IMPORT_BASE','44.45'],
    'wrong fiscal invoice total' => ['invoice','TOTAL','39.99'],
    'altered gross on persisted F1' => ['invoice','IMPORT_BASE','44.43'],
    'altered discount on persisted F1' => ['invoice','DESC_IMPORT','4.43'],
    'altered taxable base on F1' => ['invoice','BASE_IMPOSABLE','39.99'],
    'altered fiscal regime' => ['invoice','IVA_REGIM','STANDARD'],
    'altered IVA percentage' => ['invoice','IVA_PCT','21.00'],
    'altered IVA amount' => ['invoice','IVA_IMPORT','1.00'],
    'altered exemption legal reason' => ['invoice','CAUSA_EXEMPCIO_NO_SUBJECTA','E2'],
    'unissued fiscal invoice' => ['invoice','ESTAT_FACTURA','CANCELLED'],
    'no fiscal ALTA order' => ['register','FISCAL_ORDER','0'],
    'fiscal record control wrong action' => ['control','RECORD_ACTION','ANULACION'],
    'fiscal record control changed previous flag' => ['control','WITHOUT_PREVIOUS_RECORD','1'],
    'fiscal record control correlation mismatch' => ['control','CORRELATION_ID','FOREIGN'],
    'first fiscal ALTA cannot claim previous hash' => ['register','HASH_FACT_ANT',str_repeat('a',64)],
    'fiscal chain tail wrong hash' => ['chain','LAST_HASH',str_repeat('b',64)],
    'fiscal chain tail wrong order' => ['chain','LAST_FISCAL_ORDER','2'],
    'AEAT queue without matching fiscal idempotency' => ['queue','IDEMPOTENCY_KEY','AEAT|OTHER'],
    'AEAT queue invalid JSON' => ['queue','PAYLOAD_JSON','{invalid'],
    'AEAT queue mismatched JSON' => ['queue','PAYLOAD_JSON','{"fiscal":"tampered"}'],
    'AEAT queue numeric string is not a fiscal number' => ['queue','PAYLOAD_JSON','{"fiscal":"approved","lines":[1,"2"]}'],
    'AEAT queue boolean is not fiscal number' => ['queue','PAYLOAD_JSON','{"fiscal":"approved","lines":[true,2]}'],
    'AEAT queue fiscal list order is immutable' => ['queue','PAYLOAD_JSON','{"fiscal":"approved","lines":[2,1]}'],
    'AEAT queue object with numeric keys differs from a list' => ['queue','PAYLOAD_JSON','{"fiscal":"approved","lines":{"0":1,"1":2}}'],
    'AEAT queue already SENT before commit' => ['queue','STATUS','SENT'],
    'AEAT queue attempts nonzero' => ['queue','ATTEMPTS','1'],
    'missing chain hash' => ['register','HASH_FACT',''],
    'unconfirmed receipt' => ['payment','ESTAT','PENDING'],
    'wrong payment method' => ['payment','METODE','REDSYS'],
    'overpaid invoice allocation' => ['allocation','IMPORT_ASSIGNAT','40.01'],
    'incorrect allocation type' => ['allocation','TIPUS_ASSIGNACIO','INVOICE_PAYMENT'],
    'foreign invoice fund lot' => ['fund','UUID_FACTURA','99999999-9999-4999-8999-999999999999'],
    'foreign enrollment fund lot' => ['fund','ID_INSC_DESTI','11'],
    'wrong fund value' => ['fund','IMPORT','40.01'],
    'missing fund currency' => ['fund','CURRENCY','USD'],
    'foreign fiscal line' => ['line','SOURCE_ID','11'],
    'unverified origin relation' => ['relation','RELATION_TYPE','RELATED'],
    'foreign operation coverage' => ['coverage','UUID_OPERATION','99999999-9999-4999-8999-999999999999'],
    'unreconciled fiscal coverage' => ['coverage','COVERED_AMOUNT','30.00'],
    'receipt not claimed' => ['claim','UUID_PAYMENT','99999999-9999-4999-8999-999999999999'],
    'terminal audit not successful' => ['audit','RESULT','FAILED'],
    'terminal audit wrong actor channel' => ['audit','SOURCE_CHANNEL','REDSYS'],
    'terminal audit corrupt JSON' => ['audit','CHANGESET_JSON','{invalid'],
    'terminal audit evidence mismatch' => ['audit','CHANGESET_JSON',json_encode([
        'uuid_factura'=>UC023_INVOICE, 'uuid_payment'=>UC023_PAYMENT,
        'uuid_operation'=>UC023_OPERATION, 'inscription_id'=>10,
        'evidence_id'=>UC023_EVIDENCE, 'evidence_sha256'=>str_repeat('f',64),
        'receipt_reference_hash'=>hash('sha256', UC023_REFERENCE), 'amount'=>'40.00',
    ], JSON_THROW_ON_ERROR)],
];
foreach ($changes as $name => [$table, $field, $value]) {
    uc023AtomicCheck('reject '.$name, static function() use ($table,$field,$value):void {
        uc023AtomicReject(static fn()=>uc023AtomicRun(static function(&$p,&$i,&$rows)use($table,$field,$value){$rows[$table][0][$field]=$value;}));
    });
}
uc023AtomicCheck('forged evidence result does not prove durable fiscal settlement', static function():void {
    uc023AtomicReject(static fn()=>uc023AtomicRun(static function(&$p,&$i,&$rows){$i['evidence_sha256']=str_repeat('0',64);}));
});
uc023AtomicCheck('read-only replay cannot pass a new-issue assertion', static function():void {
    uc023AtomicReject(static fn()=>uc023AtomicRun(static function(&$p,&$i,&$rows){$i['idempotency_reused']=true;}));
});
uc023AtomicCheck('ALTA hash cannot be forged by also changing fiscal chain tail', static function():void {
    uc023AtomicReject(static fn()=>uc023AtomicRun(static function(&$p,&$i,&$rows) {
        $rows['register'][0]['HASH_FACT'] = str_repeat('f',64);
        $rows['chain'][0]['LAST_HASH'] = str_repeat('f',64);
    }));
});
uc023AtomicCheck('ALTA payload cannot claim a different UUID even with recomputed hash', static function():void {
    uc023AtomicReject(static fn()=>uc023AtomicRun(static function(&$p,&$i,&$rows) {
        $raw=json_decode($rows['register'][0]['PAYLOAD_JSON'],true,512,JSON_THROW_ON_ERROR);
        $raw['uuid_factura']='99999999-9999-4999-8999-999999999999';
        uc023RebuildFiscalProof($rows,$raw,null);
    }));
});
uc023AtomicCheck('ALTA visible number cannot drift while hash remains valid', static function():void {
    uc023AtomicReject(static fn()=>uc023AtomicRun(static function(&$p,&$i,&$rows) {
        $raw=json_decode($rows['register'][0]['PAYLOAD_JSON'],true,512,JSON_THROW_ON_ERROR);
        $raw['num_visible']='A2026/999999';
        uc023RebuildFiscalProof($rows,$raw,null);
    }));
});
uc023AtomicCheck('ALTA fiscal recipient cannot drift with recomputed hash', static function():void {
    uc023AtomicReject(static fn()=>uc023AtomicRun(static function(&$p,&$i,&$rows) {
        $raw=json_decode($rows['register'][0]['PAYLOAD_JSON'],true,512,JSON_THROW_ON_ERROR);
        $raw['billing']['nif']='B00000000';
        uc023RebuildFiscalProof($rows,$raw,null);
    }));
});
uc023AtomicCheck('ALTA amount cannot drift with recomputed hash', static function():void {
    uc023AtomicReject(static fn()=>uc023AtomicRun(static function(&$p,&$i,&$rows) {
        $raw=json_decode($rows['register'][0]['PAYLOAD_JSON'],true,512,JSON_THROW_ON_ERROR);
        $raw['totals']['total']='40.01';
        uc023RebuildFiscalProof($rows,$raw,null);
    }));
});
uc023AtomicCheck('ALTA record type cannot drift to F2 with valid hash', static function():void {
    uc023AtomicReject(static fn()=>uc023AtomicRun(static function(&$p,&$i,&$rows) {
        $raw=json_decode($rows['register'][0]['PAYLOAD_JSON'],true,512,JSON_THROW_ON_ERROR);
        $raw['type']='F2';
        uc023RebuildFiscalProof($rows,$raw,null);
    }));
});
uc023AtomicCheck('ALTA embedded fiscal order must equal registered order', static function():void {
    uc023AtomicReject(static fn()=>uc023AtomicRun(static function(&$p,&$i,&$rows) {
        $raw=json_decode($rows['register'][0]['PAYLOAD_JSON'],true,512,JSON_THROW_ON_ERROR);
        $raw['fiscal_order']=2;
        uc023RebuildFiscalProof($rows,$raw,null);
        $rows['register'][0]['FISCAL_ORDER']='1';
        $rows['chain'][0]['LAST_FISCAL_ORDER']='1';
    }));
});
uc023AtomicCheck('fiscal discount row cannot be attributed to a foreign enrollment', static function():void {
    uc023AtomicReject(static fn()=>uc023AtomicRun(static function(&$p,&$i,&$rows){
        $rows['all_lines'][1]['SOURCE_TYPE']='INSCRIPCIO';$rows['all_lines'][1]['SOURCE_ID']='99';
    }));
});
uc023AtomicCheck('missing visible frozen discount identity is rejected', static function():void {
    uc023AtomicReject(static fn()=>uc023AtomicRun(static function(&$p,&$i,&$rows){
        $rows['all_lines'][1]['DESC_ORIGEN']='OTHER';
    }));
});
uc023AtomicCheck('tampering with approved course fiscal text is rejected', static function():void {
    uc023AtomicReject(static fn()=>uc023AtomicRun(static function(&$p,&$i,&$rows){
        $rows['all_lines'][0]['DETALL']='Another unrelated fiscal basis';
    }));
});
uc023AtomicCheck('a discount cannot be changed while header total is unchanged', static function():void {
    uc023AtomicReject(static fn()=>uc023AtomicRun(static function(&$p,&$i,&$rows){
        $rows['all_lines'][1]['TOTAL']='-4.43';
    }));
});
uc023AtomicCheck('a negative discount without approved fiscal owner remains invalid', static function():void {
    uc023AtomicReject(static fn()=>uc023AtomicRun(static function(&$p,&$i,&$rows){
        $p['invoice_payload']['lines'][1]['source_type']='INSCRIPCIO';
    }));
});
uc023AtomicCheck('fiscal discount quantity cannot be silently duplicated', static function():void {
    uc023AtomicReject(static fn()=>uc023AtomicRun(static function(&$p,&$i,&$rows){
        $rows['all_lines'][]=$rows['all_lines'][1];
    }));
});
uc023AtomicCheck('fiscal approval cannot change E1 to a new tax regime before writing', static function():void {
    uc023AtomicReject(static fn()=>uc023AtomicRun(static function(&$p,&$i,&$rows){$p['invoice_payload']['totals']['iva_regim']='STANDARD';}));
});
uc023AtomicCheck('approved discount may not change without changing total', static function():void {
    uc023AtomicReject(static fn()=>uc023AtomicRun(static function(&$p,&$i,&$rows){$p['invoice_payload']['totals']['discount']='3.00';}));
});
uc023AtomicCheck('fiscal E1 reason is mandatory in prepared snapshot', static function():void {
    uc023AtomicReject(static fn()=>uc023AtomicRun(static function(&$p,&$i,&$rows){unset($p['invoice_payload']['totals']['exemption_reason']);}));
});
uc023AtomicCheck('subcent amount in payload fails closed', static function():void {
    uc023AtomicReject(static fn()=>uc023AtomicRun(static function(&$p,&$i,&$rows){$p['invoice_payload']['totals']['total']='40.001';}));
});
printf("UC023 atomic postcondition: %d PASS / %d FAIL\n",$passed,$failed);
exit($failed===0 && $passed===100 ? 0 : 1);
