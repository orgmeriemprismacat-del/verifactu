<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') { http_response_code(404); exit(2); }
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Service\ManualFirstFractionTrustedReceiptGate;
use Prisma\Sif\Exception\SifException;

final class Uc023EvidenceFakeStatement extends PDOStatement
{
    private array $rows = [];
    public function __construct(private Uc023EvidenceFakePdo $db, private string $sql) {}
    public function execute(?array $params = null): bool
    {
        $params ??= [];
        $this->rows = [];
        $this->db->queries[] = ['sql' => $this->sql, 'params' => $params];
        $original = 'BANK-RECEIPT-0001';
        if (str_contains($this->sql, 'FROM payment_external_receipt_claim')) {
            if (!str_contains($this->sql, 'FOR UPDATE')
                || !in_array('BANK_REFERENCE|' . $original, $params, true)
                || !in_array('BANK_REF|' . $original, $params, true)) {
                throw new RuntimeException('Canonical external claim was not checked under locks');
            }
            if ($this->db->claimed) {
                $this->rows = [$this->db->existingReceipt()];
            }
        } elseif (str_contains($this->sql, 'FROM payment_transaction')) {
            if (!str_contains($this->sql, 'REFERENCIA_BANCARIA = ?')
                || !str_contains($this->sql, 'FOR UPDATE')
                || $params !== [$original]) {
                throw new RuntimeException('Historic external reference was not checked under locks');
            }
            if ($this->db->historical) {
                $this->rows = [$this->db->existingReceipt()];
            }
        } elseif (str_contains($this->sql, 'FROM factura WHERE IDEMPOTENCY_KEY = ?')) {
            $fiscalKey = 'SIF|ISSUE|IDPAG:15|RECEIPT:' . hash('sha256', $original);
            if (!str_contains($this->sql, 'FOR UPDATE') || $params !== [$fiscalKey]) {
                throw new RuntimeException('Existing fiscal invoice was not checked under locks');
            }
            if ($this->db->existingFiscalKey) {
                $this->rows = [['UUID_FACTURA' => '44444444-4444-4444-8444-444444444444']];
            }
        } else {
            throw new RuntimeException('Unexpected SIF SQL in evidence gate');
        }
        return true;
    }
    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        return $this->rows;
    }
    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
    {
        return $this->rows[0] ?? false;
    }
}

final class Uc023EvidenceFakePdo extends PDO
{
    public array $queries = [];
    public function __construct(
        public bool $active = true,
        public bool $claimed = false,
        public bool $historical = false,
        public bool $existingFiscalKey = false
    ) {}
    public function inTransaction(): bool { return $this->active; }
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        return new Uc023EvidenceFakeStatement($this, $query);
    }
    public function existingReceipt(): array
    {
        return [
            'UUID_PAYMENT' => '33333333-3333-4333-8333-333333333333',
            'REFERENCIA_BANCARIA' => 'BANK-RECEIPT-0001',
            'ESTAT' => 'CONFIRMED',
            'TIPUS_MOVIMENT' => 'CHARGE',
        ];
    }
}

function uc023FirstFixture(): array
{
    $reference = 'BANK-RECEIPT-0001';
    $uuid = '11111111-1111-4111-8111-111111111111';
    $key = 'SIF|ISSUE|IDPAG:15|RECEIPT:' . hash('sha256', $reference);
    $scope = [
        'inscription_id'=>10, 'idpag'=>15, 'uuid_operation'=>$uuid,
        'billing_nif'=>'B12345678', 'fiscal_classification'=>'ADVANCE',
        'fiscal_timing'=>'ON_RECEIPT', 'contract_total'=>'90.00', 'paid_before'=>'0.00',
        'contract_gross'=>'100.00','contract_discount'=>'10.00',
        'discount_components'=>[['origin'=>'ALUMNE_PRISMA','text'=>'Alumne PrisMa','amount'=>'6.00'],
            ['origin'=>'PROMO','text'=>'Promoció aprovada','amount'=>'4.00']],
    ];
    $receipt = [
        'status'=>'CONFIRMED', 'method'=>'TRANSFERENCIA', 'source_channel'=>'INTRANET',
        'reference'=>$reference, 'movement_date'=>'2026-10-17',
        'amount'=>'40.00', 'bank'=>'BANC',
    ];
    $invoice = [
        'type'=>'F1', 'source_channel'=>'INTRANET', 'uuid_operation'=>$uuid,
        'idempotency_key'=>$key, 'billing'=>['nif'=>'B12345678'],
        'totals'=>['total'=>'40.00'],
        'relations'=>[['source_type'=>'INSCRIPCIO','source_id'=>10,'idpag'=>15]],
        'course_receipt_existing_allocations'=>[],
        'payment'=>[
            'movement_type'=>'CHARGE', 'method'=>'TRANSFERENCIA',
            'source_channel'=>'INTRANET', 'reference'=>$reference, 'bank'=>'BANC',
            'movement_date'=>'2026-10-17', 'idpag'=>15,
            'allocation_type'=>'INSTALLMENT_PAYMENT',
            'idempotency_key'=>'PAYMENT|'.$key, 'amount'=>'40.00',
        ],
        'lines'=>[
            ['source_type'=>'INSCRIPCIO','source_id'=>10,'total'=>'45.00'],
            ['source_type'=>null,'source_id'=>null,'total'=>'-5.00','discount_amount'=>'5.00'],
        ],
    ];
    $evidence = [
        'status'=>'CONFIRMED', 'provenance'=>'BANK_RECONCILIATION',
        'inscription_id'=>10,'idpag'=>15,'reference'=>$reference,
        'uuid_operation'=>$uuid,
        'method'=>'TRANSFERENCIA','movement_date'=>'2026-10-17',
        'amount'=>'40.00','bank'=>'BANC',
        'evidence_sha256'=>hash('sha256', 'PRIVATE_SOURCE_BYTES'),
        'evidence_id'=>'22222222-2222-4222-8222-222222222222',
    ];
    return [$scope,$receipt,[],$invoice,$evidence];
}

function uc023EvidenceRun(
    array $f,
    bool $active = true,
    ?array $stored = null,
    bool $claimed = false,
    bool $historical = false,
    bool $existingFiscalKey = false
): array
{
    [$scope,$receipt,$coverage,$invoice,$evidence] = $f;
    $reader = static function (PDO $db, int $id, string $reference) use ($evidence,$stored): ?array {
        if (!$db->inTransaction() || $id !== 10 || $reference !== 'BANK-RECEIPT-0001') {
            throw new RuntimeException('Unsafe read');
        }
        return $stored ?? $evidence;
    };
    return (new ManualFirstFractionTrustedReceiptGate($reader))->prepare(
        new Uc023EvidenceFakePdo($active,$claimed,$historical,$existingFiscalKey),$scope,$receipt,$coverage,$invoice
    );
}

function uc023FrozenRun(array $fixture, bool $claimed = false): array
{
    [$scope,$receipt,,$unused,$evidence] = $fixture;
    $loader = static function (PDO $db, int $id, string $reference) use ($evidence): array {
        if (!$db->inTransaction() || $id !== 10 || $reference !== 'BANK-RECEIPT-0001') {
            throw new RuntimeException('Untrusted evidence source');
        }
        return $evidence;
    };
    return (new ManualFirstFractionTrustedReceiptGate($loader))->prepareFromFrozenScope(
        new Uc023EvidenceFakePdo(true, $claimed), $scope, $receipt
    );
}

function uc023ApprovedFiscalFixture(): array
{
    return [
        'origin'=>'SIF_FROZEN_APPROVED',
        'uuid_operation'=>'11111111-1111-4111-8111-111111111111',
        'inscription_id'=>10, 'idpag'=>15, 'created_by'=>'authenticated-fiscal-actor',
        'billing'=>['name'=>'Alumne verificat','nif'=>'B12345678','address'=>'Adreça fiscal',
            'cp'=>'08001','city'=>'Barcelona','country'=>'ES'],
        'product'=>['concept'=>'Curs fiscal verificat',
            'detail'=>"Operació exempta d'IVA segons l'article 20.Uno.9 de la Llei 37/1992."],
        'tax'=>['iva_regim'=>'EXEMPT','exemption_reason'=>'E1',
            'iva_pct'=>'0.00','iva_import'=>'0.00','legal_basis'=>'LIVA_20_UNO_9'],
    ];
}
function uc023ApprovedRun(array $f, array $tax): array
{
    [$scope,$receipt,,$unused,$evidence]=$f;
    $reader = static function(PDO $db, int $id, string $reference) use($evidence): array {
        if (!$db->inTransaction() || $id!==10 || $reference!=='BANK-RECEIPT-0001') {
            throw new RuntimeException('Untrusted evidence source');
        }
        return $evidence;
    };
    return (new ManualFirstFractionTrustedReceiptGate($reader))
        ->prepareApprovedFiscalFromFrozenScope(
            new Uc023EvidenceFakePdo(), $scope, $receipt, $tax
        );
}

$passed=0; $failed=0;
function uc023Case(string $label, callable $fn): void {
    global $passed,$failed;
    try { if ($fn() !== true) throw new RuntimeException('Assertion failed'); ++$passed; echo "[PASS] $label\n"; }
    catch (Throwable $e) { ++$failed; echo "[FAIL] $label: ".$e->getMessage()."\n"; }
}
function uc023Reject(callable $fn): bool {
    try {$fn();return false;}catch(SifException|LogicException){return true;}
}

uc023Case('trusted evidence prepares but does not issue F1 or CHARGE', static function (): bool {
    $plan=uc023EvidenceRun(uc023FirstFixture());
    return $plan['status']==='PREPARED_AWAITING_ATOMIC_MANUAL_ISSUER'
        && $plan['requires_atomic_issuer']===true
        && $plan['has_issued_invoice']===false
        && $plan['has_registered_charge']===false
        && $plan['has_written_funds']===false
        && $plan['new_invoice_amount']==='40.00'
        && $plan['fiscal_classification']==='ADVANCE';
});
uc023Case('transaction is mandatory', static fn(): bool =>
    uc023Reject(static fn() => uc023EvidenceRun(uc023FirstFixture(), false)));
uc023Case('absent source cannot authorize invoice', static function(): bool {
    $f=uc023FirstFixture();return uc023Reject(static fn()=>uc023EvidenceRun($f,true,[]));
});
foreach ([
    'unverified source'=>['status','PENDING'],
    'client origin not accepted'=>['provenance','BROWSER_FORM'],
    'foreign matrícula'=>['inscription_id',11],
    'different IDPAG'=>['idpag',16],
    'foreign commercial operation'=>['uuid_operation','33333333-3333-4333-8333-333333333333'],
    'missing commercial operation'=>['uuid_operation',null],
    'different reference'=>['reference','SOME-OTHER-RECEIPT'],
    'different amount'=>['amount','40.01'],
    'different bank'=>['bank','UNKNOWN'],
    'wrong method'=>['method','REDSYS'],
    'invalid evidence SHA'=>['evidence_sha256','untraceable'],
    'missing evidence ID'=>['evidence_id',''],
] as $label=>$change) {
    uc023Case($label, static function () use($change): bool {
        $f=uc023FirstFixture();
        $e=$f[4];$e[$change[0]]=$change[1];
        return uc023Reject(static fn()=>uc023EvidenceRun($f,true,$e));
    });
}
// A manual source must never be translated into a fake Redsys DS_ORDER.
foreach ([
    'trusted scope DS_ORDER'=>['scope','ds_order','R-FAKE-ORDER'],
    'fiscal invoice draft DS_ORDER'=>['invoice','DS_ORDER','R-FAKE-ORDER'],
    'manual receipt DS_ORDER'=>['receipt','ds_order','R-FAKE-ORDER'],
    'manual receipt uppercase DS_ORDER'=>['receipt','DS_ORDER','R-FAKE-ORDER'],
    'fiscal payment DS_ORDER alias'=>['payment','dsOrder','R-FAKE-ORDER'],
    'fiscal origin DS_ORDER'=>['relation','ds_order','R-FAKE-ORDER'],
    'trusted evidence DS_ORDER'=>['evidence','DS_ORDER','R-FAKE-ORDER'],
] as $label=>$change) {
    uc023Case($label . ' is refused', static function () use ($change): bool {
        $f=uc023FirstFixture();
        [$where,$key,$value]=$change;
        if ($where==='scope') $f[0][$key]=$value;
        if ($where==='invoice') $f[3][$key]=$value;
        if ($where==='receipt') $f[1][$key]=$value;
        if ($where==='payment') $f[3]['payment'][$key]=$value;
        if ($where==='relation') $f[3]['relations'][0][$key]=$value;
        if ($where==='evidence') $f[4][$key]=$value;
        return uc023Reject(static fn()=>uc023EvidenceRun($f));
    });
}
uc023Case('existing external receipt claim blocks another fiscal F1', static function(): bool {
    return uc023Reject(static fn() =>
        uc023EvidenceRun(uc023FirstFixture(), true, null, true, false));
});
uc023Case('historical bank reference blocks another fiscal F1', static function(): bool {
    return uc023Reject(static fn() =>
        uc023EvidenceRun(uc023FirstFixture(), true, null, false, true));
});
uc023Case('existing fiscal invoice idempotency blocks a second F1', static function(): bool {
    return uc023Reject(static fn() =>
        uc023EvidenceRun(uc023FirstFixture(), true, null, false, false, true));
});
uc023Case('frozen first F1 40/90 splits commercial discounts exactly', static function (): bool {
    $result=uc023FrozenRun(uc023FirstFixture());
    $draft=$result['candidate_invoice'];
    if ($result['status']!=='PREPARED_AWAITING_ATOMIC_MANUAL_ISSUER'
        || $result['has_issued_invoice']!==false
        || $result['has_registered_charge']!==false
        || $draft['totals']['total']!=='40.00'
        || $draft['frozen_discount_share']!=='4.44'
        || $draft['lines'][0]['total']!=='44.44'
        || count($draft['lines'])!==3
        || $draft['payment']['amount']!=='40.00') return false;
    $discount=0;
    foreach (array_slice($draft['lines'],1) as $line) {
        if ($line['source_type']!==null || $line['source_id']!==null) return false;
        $discount += (int) str_replace('.','',$line['discount_amount']);
    }
    return $discount===444;
});
uc023Case('zero frozen discount produces a single enrolled line', static function (): bool {
    $f=uc023FirstFixture();
    $f[0]['contract_gross']='90.00';
    $f[0]['contract_discount']='0.00';
    $f[0]['discount_components']=[];
    $draft=uc023FrozenRun($f)['candidate_invoice'];
    return count($draft['lines'])===1 && $draft['lines'][0]['total']==='40.00';
});
uc023Case('frozen commercial discount cannot be changed by the builder', static function (): bool {
    $f=uc023FirstFixture();$f[0]['discount_components'][0]['amount']='5.00';
    return uc023Reject(static fn()=>uc023FrozenRun($f));
});
uc023Case('frozen candidate refuses a different enrolled participant', static function (): bool {
    $f=uc023FirstFixture();$f[0]['inscription_id']=11;
    return uc023Reject(static fn()=>uc023FrozenRun($f));
});
uc023Case('previous external claim blocks even a prepared frozen draft', static function (): bool {
    return uc023Reject(static fn()=>uc023FrozenRun(uc023FirstFixture(), true));
});
uc023Case('frozen manual candidate cannot smuggle a Redsys order', static function (): bool {
    $f=uc023FirstFixture();$f[1]['DS_ORDER']='FAKE-REDSYS';
    return uc023Reject(static fn()=>uc023FrozenRun($f));
});
uc023Case('approved E1 fiscal payload retains one product, discounts and no issuer GO', static function():bool{
    $result=uc023ApprovedRun(uc023FirstFixture(),uc023ApprovedFiscalFixture());
    $payload=$result['invoice_payload'];
    return $result['status']==='VALIDATED_FISCAL_PAYLOAD_NOT_ISSUED'
        && $result['requires_atomic_issuer']===true
        && ($payload['totals']['total']??null)==='40.00'
        && ($payload['totals']['import_base']??null)==='44.44'
        && ($payload['totals']['discount']??null)==='4.44'
        && count($payload['lines'])===3
        && ($payload['lines'][0]['source_id']??null)===10
        && array_key_exists('course_receipt_existing_allocations',$payload);
});
uc023Case('fiscal tax change after receipt validation fails closed', static function():bool{
    $f=uc023ApprovedFiscalFixture();$f['tax']['iva_regim']='GENERAL';
    return uc023Reject(static fn()=>uc023ApprovedRun(uc023FirstFixture(),$f));
});
uc023Case('payer change after receipt validation fails closed', static function():bool{
    $f=uc023ApprovedFiscalFixture();$f['billing']['nif']='B00000000';
    return uc023Reject(static fn()=>uc023ApprovedRun(uc023FirstFixture(),$f));
});
uc023Case('unconfirmed bank evidence cannot be wrapped in approved fiscal data', static function():bool{
    $f=uc023FirstFixture();$f[4]['status']='PENDING';
    return uc023Reject(static fn()=>uc023ApprovedRun($f,uc023ApprovedFiscalFixture()));
});
uc023Case('null and blank DS_ORDER do not masquerade as bank evidence', static function (): bool {
    $f=uc023FirstFixture();
    $f[1]['ds_order']=null;
    $f[3]['payment']['dsOrder']='';
    $f[3]['relations'][0]['DS_ORDER']=null;
    $f[4]['ds_order']='';
    return uc023EvidenceRun($f)['status']==='PREPARED_AWAITING_ATOMIC_MANUAL_ISSUER';
});

uc023Case('prior covered invoice requires specialist, never first F1', static function(): bool {
    $f=uc023FirstFixture();
    $f[2]=[['uuid_factura'=>'22222222-2222-4222-8222-222222222222','covered_amount'=>'20.00']];
    return uc023Reject(static fn()=>uc023EvidenceRun($f));
});
uc023Case('historic paid balance cannot become fresh first invoice', static function(): bool {
    $f=uc023FirstFixture();$f[0]['paid_before']='5.00';
    return uc023Reject(static fn()=>uc023EvidenceRun($f));
});
uc023Case('fiscal amount mismatch denied by existing preflight', static function(): bool {
    $f=uc023FirstFixture();$f[3]['totals']['total']='90.00';
    return uc023Reject(static fn()=>uc023EvidenceRun($f));
});
echo "UC023 first manual trusted receipt: {$passed} passed / {$failed} failed\n";
exit($failed===0 && $passed===39 ? 0 : 1);
