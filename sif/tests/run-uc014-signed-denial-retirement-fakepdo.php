<?php

declare(strict_types=1);

/** Test the real signed-denial retirement transaction with strict fake PDO. */
if (PHP_SAPI !== 'cli' || count($argv ?? []) !== 1) exit(2);
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Service\SignedDeniedCourseIntentRetirement;
use Prisma\Sif\Service\SignedDeniedCourseIntentProof;
use Prisma\Sif\Exception\SifException;

final class FinalRefusalTxnDb extends \PDO
{
    public array $intent;
    public array $operation;
    public ?array $retired = null;
    public array $journal;
    public array $notification;
    public array $money = [];
    public array $rivals = [];
    public array $apLedger = [];
    public int $writes = 0;
    public array $audit = [];
    public bool $failAudit = false;
    public bool $tx = false;
    public bool $lockHeld = true;
    public string $schema = 'sif_dev';
    public bool $failOperationUpdate = false;
    private array $saved = [];

    public function __construct()
    {
        $order = '123456789012';
        $uuid = '11111111-2222-4333-8444-555555555555';
        $operation = 'aaaaaaaa-bbbb-4ccc-8ddd-eeeeeeeeeeee';
        $snapshot = json_encode([
            'inscription' => ['ID' => 456, 'CURS' => 'CODE_FROZEN'],
            'payment' => ['idpag' => 123],
            'operation' => ['uuid' => $operation],
        ], JSON_THROW_ON_ERROR);
        $this->intent = [
            'UUID_INTENT' => $uuid, 'DS_ORDER' => $order,
            'SOURCE_TYPE' => 'CURS', 'SOURCE_ID' => '456', 'IDPAG' => 123,
            'STATUS' => 'PENDING', 'EXPECTED_AMOUNT' => '100.00',
            'CURRENCY' => 'EUR', 'TERMINAL' => '1',
            'SNAPSHOT_JSON' => $snapshot, 'EXPIRES_AT' => '2026-11-17 00:00:00',
        ];
        $this->operation = [
            'UUID_OPERATION' => $operation, 'UUID_INTENT' => $uuid,
            'STATUS' => 'INTENT_CREATED', 'UUID_FACTURA' => null,
            'UUID_PAYMENT' => null, 'SOURCE_TYPE' => 'CURS_PAYMENT',
            'PRODUCT_TYPE' => 'CURS', 'PRODUCT_CODE' => 'CODE_FROZEN',
            'CLASSIFICATION' => 'BILLABLE', 'CURRENCY' => 'EUR',
            'NET_AMOUNT' => '100.00',
            'SOURCE_ID' => 'ID_INSC:456|IDPAG:123|PAID_BEFORE:0',
            'IDEMPOTENCY_KEY' => 'UC014|CURS_PAYMENT|ID_INSC:456|IDPAG:123|PAID_BEFORE:0',
        ];
        $this->notification = [[
            'ID' => 9, 'DS_ORDER' => $order, 'STATUS' => 'ERROR',
            'SIGNATURE_VALID' => 1, 'RESPONSE_CODE' => '0190',
            'IMPORT' => '100.00', 'CURRENCY_CODE' => '978',
            'TERMINAL' => '1', 'PAYLOAD_HASH' => str_repeat('a', 64),
        ]];
        $this->journal = [[
            'DS_ORDER' => $order, 'PAYLOAD_HASH' => str_repeat('a', 64),
            'STATUS' => 'CAPTURED', 'RESPONSE_CODE' => '0190', 'IMPORT' => '100.00',
        ]];
    }
    public function inTransaction(): bool { return $this->tx; }
    public function query(string $query, ?int $fetchMode = null, mixed ...$args): \PDOStatement|false
    {
        if (trim($query) !== 'SELECT DATABASE()') throw new \LogicException('Unexpected schema query');
        return new FinalRefusalTxnStmt($this, 'schema');
    }
    public function beginTransaction(): bool
    {
        if ($this->tx) throw new \LogicException('Nested transaction');
        $this->saved = [$this->intent,$this->operation,$this->retired,$this->writes,$this->audit];
        $this->tx = true;
        return true;
    }
    public function commit(): bool { $this->tx = false; $this->saved=[]; return true; }
    public function rollBack(): bool
    {
        [$this->intent,$this->operation,$this->retired,$this->writes,$this->audit] = $this->saved;
        $this->tx = false;
        return true;
    }
    public function prepare(string $sql, array $options = []): \PDOStatement|false
    {
        $norm = preg_replace('/\s+/', ' ', trim($sql));
        if (str_starts_with($norm, 'SELECT IS_USED_LOCK')) $kind='source-lock';
        elseif (str_starts_with($norm, 'SELECT GET_LOCK')) $kind='order-lock';
        elseif (str_starts_with($norm, 'SELECT RELEASE_LOCK')) $kind='unlock';
        elseif (str_starts_with($norm, 'SELECT i.UUID_INTENT, i.DS_ORDER')) $kind='candidate';
        elseif (str_starts_with($norm, 'SELECT i.DS_ORDER, i.IDPAG, i.SOURCE_TYPE')) $kind='ap-ledger';
        elseif (str_starts_with($norm, 'SELECT SOURCE_ID FROM enrollment_payment_flow_lock')) $kind='enrollment';
        elseif (str_starts_with($norm, 'SELECT * FROM redsys_payment_intent')) $kind='intent';
        elseif (str_starts_with($norm, 'SELECT * FROM commercial_operation')) $kind='operation';
        elseif (str_starts_with($norm, 'SELECT UUID_OPERATION FROM commercial_operation')) $kind='owners';
        elseif (str_starts_with($norm, 'SELECT i.UUID_INTENT')) $kind='rivals';
        elseif (str_contains($norm, 'FROM redsys_notifications n')) $kind='notification';
        elseif (str_contains($norm, 'FROM redsys_signed_callback_evidence e')) $kind='journal';
        elseif (str_contains($norm, 'FROM payment_transaction')) $kind='payment_transaction';
        elseif (str_contains($norm, 'FROM payment_external_receipt_claim')) $kind='claim';
        elseif (str_contains($norm, 'FROM redsys_callback_queue')) $kind='queue';
        elseif (str_contains($norm, 'FROM course_payment_fiscal_link')) $kind='fiscal';
        elseif (str_starts_with($norm, 'INSERT INTO redsys_verified_intent_retirement')) $kind='insert';
        elseif (str_starts_with($norm, 'INSERT INTO operational_event')) $kind='audit';
        elseif (str_starts_with($norm, 'UPDATE redsys_payment_intent SET STATUS')) $kind='cancel';
        elseif (str_starts_with($norm, 'UPDATE commercial_operation SET UUID_INTENT')) $kind='reopen';
        else throw new \LogicException('Unexpected synthetic SQL ' . $norm);
        if (in_array($kind, ['intent','operation','notification','journal','enrollment','rivals','owners'], true)
            && !str_contains($norm, 'FOR UPDATE')) {
            throw new \LogicException('Critical bank source read not locked');
        }
        return new FinalRefusalTxnStmt($this, $kind);
    }
}
final class FinalRefusalTxnStmt extends \PDOStatement
{
    private array $rows = [];
    private int $affected = 0;
    private array $params = [];
    public function __construct(private FinalRefusalTxnDb $db, private string $kind) {}
    public function execute(?array $params = null): bool
    {
        $this->params = $params ?? [];
        $d=$this->db;
        $this->affected = 0;
        $this->rows = match($this->kind) {
            'source-lock' => [[$d->lockHeld ? 19 : null,19]],
            'order-lock','unlock' => [[1]],
            'candidate' => $d->intent['STATUS'] === 'PENDING'
                && $d->notification[0]['STATUS'] === 'ERROR'
                && $d->operation['STATUS'] === 'INTENT_CREATED'
                ? [['UUID_INTENT'=>$d->intent['UUID_INTENT'],'DS_ORDER'=>$d->intent['DS_ORDER']]] : [],
            'enrollment' => [['456']],
            'intent' => [$d->intent],
            'operation' => [$d->operation],
            'owners' => [['UUID_OPERATION' => $d->operation['UUID_OPERATION']]],
            'rivals' => $d->rivals,
            'ap-ledger' => $d->apLedger,
            'notification' => $d->notification,
            'journal' => $d->journal,
            'payment_transaction' => $d->money['payment_transaction'] ?? [],
            'claim' => $d->money['claim'] ?? [],
            'queue' => $d->money['queue'] ?? [],
            'fiscal' => $d->money['fiscal'] ?? [],
            default => [],
        };
        if ($this->kind==='insert') {
            if (!$d->tx || count($this->params)!==11) throw new \LogicException('Unbound proof insert');
            $cols=['UUID_INTENT','DS_ORDER','UUID_OPERATION','IDPAG','SOURCE_TYPE',
                'SOURCE_ID','SNAPSHOT_SHA256','BANK_REFERENCE','BANK_EVIDENCE_SHA256',
                'BANK_VERIFIED_AT','VERIFIED_BY'];
            $d->retired=array_combine($cols,$this->params);
            $this->affected=1;++$d->writes;
        } elseif ($this->kind==='audit') {
            if ($d->failAudit) throw new \RuntimeException('Synthetic audit failure');
            if (!$d->tx || count($this->params)!==20) throw new \LogicException('Unbound operational audit');
            $d->audit[]=$this->params;
            $this->affected=1;++$d->writes;
        } elseif ($this->kind==='cancel') {
            if ($d->intent['STATUS'] === 'PENDING'
                && $this->params === [$d->intent['UUID_INTENT']]) {
                $d->intent['STATUS']='CANCELLED';
                $this->affected=1;++$d->writes;
            }
        } elseif ($this->kind==='reopen') {
            if (!$d->failOperationUpdate && $d->operation['STATUS'] === 'INTENT_CREATED'
                && $d->operation['UUID_INTENT'] === $this->params[1]) {
                $d->operation['UUID_INTENT']=null;
                $d->operation['STATUS']='READY_FOR_PAYMENT';
                $this->affected=1;++$d->writes;
            }
        }
        return true;
    }
    public function fetch(int $mode = \PDO::FETCH_DEFAULT, int $cursorOrientation = \PDO::FETCH_ORI_NEXT,
        int $cursorOffset = 0): mixed { return array_shift($this->rows) ?: false; }
    public function fetchAll(int $mode = \PDO::FETCH_DEFAULT, mixed ...$args): array
    { return $this->rows; }
    public function fetchColumn(int $column = 0): mixed
    {
        if ($this->kind === 'schema') return $this->db->schema;
        $row=array_shift($this->rows);
        if ($row===null) return false;
        return array_values($row)[$column] ?? false;
    }
    public function rowCount(): int { return $this->affected; }
    public function errorCode(): ?string { return '00000'; }
}
putenv('SIF_ENV=development');
$service=new SignedDeniedCourseIntentRetirement();
$count=0;
$assert=static function(bool $ok,string $label)use(&$count):void{
    if(!$ok)throw new \RuntimeException('FAIL '.$label);
    echo 'PASS '.$label.PHP_EOL;++$count;
};
$mustReject=static function(\Closure $fn,string $label)use($assert):void{
    try{$fn();}catch(SifException){$assert(true,$label);return;}
    throw new \RuntimeException('Expected fail-closed bank denial: '.$label);
};
// Real DEV incident regression: signed 9915 (payer cancelled) is a final,
// unpaid bank order and must reach the immutable retirement ledger. No money.
$db=new FinalRefusalTxnDb();
$db->notification[0]['RESPONSE_CODE']='9915';
$db->journal[0]['RESPONSE_CODE']='9915';
$assert($service->reconcile($db,123,456)===true
    && $db->retired['VERIFIED_BY']===SignedDeniedCourseIntentProof::VERIFIED_BY
    && $db->intent['STATUS']==='CANCELLED'
    && $db->operation['UUID_INTENT']===null
    && $db->writes===3,
    '9915 signed cancellation retires exactly one unpaid order before next checkout');
$db=new FinalRefusalTxnDb();
$assert($service->reconcile($db,123,456)===true,'signed final denial can reopen one commercial operation');
$assert($db->intent['STATUS']==='CANCELLED'
    && $db->operation['STATUS']==='READY_FOR_PAYMENT'
    && $db->operation['UUID_INTENT']===null
    && $db->writes===3,'atomic retirement inserts immutable proof, cancels only old intent and detaches operation');
$assert($db->retired['BANK_EVIDENCE_SHA256']===str_repeat('a',64)
    && $db->retired['VERIFIED_BY']===SignedDeniedCourseIntentProof::VERIFIED_BY
    && $db->retired['BANK_REFERENCE']==='SIGNED_REDSYS_DENIAL:123456789012',
    'frozen bank journal is identified separately from manual no-callback retirement');
$assert($service->reconcile($db,123,456)===false && $db->writes===3,
    'repeated retry cannot retire or reissue the same refused order twice');
// A previous, independently confirmed instalment is NOT a charge against
// the DENIED bank order. The original commercial event explicitly includes
// PAID_BEFORE:5000 and its attempted receipt is only the remaining 100.00.
$db=new FinalRefusalTxnDb();
$previousSnapshot=json_decode($db->intent['SNAPSHOT_JSON'],true,512,JSON_THROW_ON_ERROR);
$previousSnapshot['inscription']['A_PAGAR']='150.00';
$previousSnapshot['inscription']['PAGAMENT']='50.00';
$previousSnapshot['payment']['paid_before']='50.00';
$previousSnapshot['payment']['requested_amount']='100.00';
$db->intent['SNAPSHOT_JSON']=json_encode($previousSnapshot,JSON_THROW_ON_ERROR);
$db->operation['SOURCE_ID']='ID_INSC:456|IDPAG:123|PAID_BEFORE:5000';
$db->operation['IDEMPOTENCY_KEY']='UC014|CURS_PAYMENT|ID_INSC:456|IDPAG:123|PAID_BEFORE:5000';
// The unrelated successful DS_ORDER is not returned by the SQL's rival
// predicate; only a different unresolved or unconfirmed order is a rival.
$db->rivals=[];
$assert($service->reconcile($db,123,456)===true
    && $db->operation['STATUS']==='READY_FOR_PAYMENT'
    && $db->intent['STATUS']==='CANCELLED',
    'a prior CONFIRMED 50.00 installment does not block retirement of the DENIED 100.00 attempt');
$assert($previousSnapshot['inscription']['A_PAGAR']==='150.00'
    && $previousSnapshot['inscription']['PAGAMENT']==='50.00'
    && $db->retired['SOURCE_ID']==='456'
    && $db->retired['SNAPSHOT_SHA256']===hash('sha256',$db->intent['SNAPSHOT_JSON']),
    'the unpaid final 100.00 retains frozen prior-paid balance and immutable bank evidence');
// Operator preview uses the same bank proof without any mutation.
$db=new FinalRefusalTxnDb();
$assert($service->reconcile($db,123,456,'123456789012',true)===true
    && $db->writes===0 && $db->intent['STATUS']==='PENDING'
    && $db->retired===null,'exact-order preview never writes');
$db=new FinalRefusalTxnDb();
$mustReject(static fn()=>$service->reconcile($db,123,456,'999999999999',false,'owner-test'),
    'operator cannot retire another order from the same enrollment');
$db=new FinalRefusalTxnDb();
$assert($service->reconcile($db,123,456,'123456789012',false,'owner-test')===true
    && $db->writes===4 && count($db->audit)===1
    && $db->audit[0][15]==='owner-test','operator identity audited inside same commit');
$db=new FinalRefusalTxnDb();$db->failAudit=true;
try{
    $service->reconcile($db,123,456,'123456789012',false,'owner-test');
    throw new \LogicException('Expected synthetic audit failure');
}catch(\RuntimeException $error){
    if($error->getMessage()!=='Synthetic audit failure')throw $error;
}
$assert($db->writes===0 && $db->retired===null && $db->intent['STATUS']==='PENDING',
    'operator audit failure rolls back retirement');
// UC020 regression: enrollment identity is not a UC014 receipt identity.
$apFixture=static function(string $amount='60.00'):FinalRefusalTxnDb{
    $db=new FinalRefusalTxnDb();
    $db->intent['EXPECTED_AMOUNT']=$amount;
    $snapshot=json_decode($db->intent['SNAPSHOT_JSON'],true,512,JSON_THROW_ON_ERROR);
    $snapshot['inscription']['IDPAG']=123;
    $snapshot['inscription']['A_PAGAR']='60.00';
    $snapshot['payment']+=['contract_total'=>'60.00','amount'=>$amount,
        'paid_before'=>'0.00','fractional'=>$amount!=='60.00'];
    $snapshot['discount']=['origin'=>'ALUMNE_PRISMA'];
    $db->intent['SNAPSHOT_JSON']=json_encode($snapshot,JSON_THROW_ON_ERROR);
    $db->operation['SOURCE_TYPE']='CURS';
    $db->operation['OPERATION_TYPE']='ENROLLMENT';
    $db->operation['CLASSIFICATION_REASON']='ALUMNE_PRISMA_VALIDATED';
    $db->operation['SOURCE_ID']='456';
    $db->operation['IDEMPOTENCY_KEY']='UC020|ALUMNE_PRISMA|INSCRIPCIO:456';
    $db->operation['NET_AMOUNT']='60.00';
    $db->notification[0]['RESPONSE_CODE']=$db->journal[0]['RESPONSE_CODE']='9754';
    $db->notification[0]['IMPORT']=$db->journal[0]['IMPORT']=$amount;
    return $db;
};
$db=$apFixture();
$assert($service->reconcile($db,123,456)===true
    && $db->intent['STATUS']==='CANCELLED'
    && $db->operation['STATUS']==='READY_FOR_PAYMENT'
    && $db->operation['UUID_INTENT']===null && $db->writes===3
    && $db->operation['IDEMPOTENCY_KEY']==='UC020|ALUMNE_PRISMA|INSCRIPCIO:456',
    'UC020 signed 9754 retires original full unpaid attempt without changing enrollment identity');
$db=$apFixture('20.00');
$assert($service->reconcile($db,123,456)===true
    && $db->operation['NET_AMOUNT']==='60.00' && $db->writes===3,
    'UC020 first partial receipt is distinct from frozen enrollment total');
$db=$apFixture();
$db->operation['IDEMPOTENCY_KEY']='UC020|ALUMNE_PRISMA|INSCRIPCIO:457';
$mustReject(static fn()=>$service->reconcile($db,123,456),'UC020 different enrollment owner rejected');
$assert($db->writes===0,'UC020 foreign identity causes no writes');
$db=$apFixture('70.00');
$mustReject(static fn()=>$service->reconcile($db,123,456),'UC020 receipt above frozen contract rejected');
$db=$apFixture();
$db->money['claim']=[['ID'=>1]];
$mustReject(static fn()=>$service->reconcile($db,123,456),'UC020 receipt claim still blocks retirement');
$db=$apFixture();
$db->operation['UUID_FACTURA']='existing-invoice';
$mustReject(static fn()=>$service->reconcile($db,123,456),'UC020 operation with fiscal pointer cannot reopen primary');
// The downstream AP bank ledger must not reject the preserved signed KO.
$reflection=new ReflectionClass(\Prisma\Sif\Service\PrismaStudentCourseCheckoutService::class);
$apService=$reflection->newInstanceWithoutConstructor();
$ledger=$reflection->getMethod('assertNoUnsettledIntent');
$ledger->setAccessible(true);
$db=$apFixture();
$db->apLedger=[[
    'IDPAG'=>123,'DS_ORDER'=>'123456789012','SOURCE_TYPE'=>'CURS',
    'INTENT_STATUS'=>'CANCELLED','NOTIFICATION_ID'=>9,
    'NOTIFICATION_STATUS'=>'ERROR','NOTIFICATION_SIGNATURE_VALID'=>1,
    'VERIFIED_RETIRED_UUID'=>$db->intent['UUID_INTENT'],
    'RETIREMENT_VERIFIED_BY'=>SignedDeniedCourseIntentProof::VERIFIED_BY,
    'CONFIRMED_RECEIPTS'=>0,
]];
// The production caller has already revalidated the complete signed proof.
$ledger->invoke($apService,$db,456,123,'999999999999');
$assert(true,'AP ledger permits a revalidated retired signed KO with notification retained');
$db->apLedger[0]['RETIREMENT_VERIFIED_BY']='OPERATOR';
$mustReject(static fn()=>$ledger->invoke($apService,$db,456,123,'999999999999'),
    'AP ledger rejects manual retirement with a bank notification');
$db->apLedger[0]['RETIREMENT_VERIFIED_BY']=SignedDeniedCourseIntentProof::VERIFIED_BY;
$db->apLedger[0]['NOTIFICATION_STATUS']='VALIDATED';
$mustReject(static fn()=>$ledger->invoke($apService,$db,456,123,'999999999999'),
    'AP ledger rejects a late successful notification on retired intent');
$db->apLedger[0]['NOTIFICATION_STATUS']='ERROR';
$db->apLedger[0]['CONFIRMED_RECEIPTS']=1;
$mustReject(static fn()=>$ledger->invoke($apService,$db,456,123,'999999999999'),
    'AP ledger rejects a confirmed receipt on retired intent');
$db=new FinalRefusalTxnDb();$db->notification[0]['SIGNATURE_VALID']=0;
$mustReject(static fn()=>$service->reconcile($db,123,456),'unsigned bank refusal never reopens commercial operation');
$assert($db->writes===0 && $db->intent['STATUS']==='PENDING' && $db->retired===null,
    'invalid signed status rolls back every fiscal and bank transition');
$db=new FinalRefusalTxnDb();$db->money['payment_transaction']=[['ID'=>1]];
$mustReject(static fn()=>$service->reconcile($db,123,456),'recorded payment makes refused-order retry ineligible');
$db=new FinalRefusalTxnDb();$db->rivals=[['UUID_INTENT'=>'different']];
$mustReject(static fn()=>$service->reconcile($db,123,456),'second unsettled bank order blocks all renewals');
$db=new FinalRefusalTxnDb();$db->failOperationUpdate=true;
$mustReject(static fn()=>$service->reconcile($db,123,456),'inconsistent commercial CAS rolls back proof and cancel');
$assert($db->writes===0 && $db->retired===null && $db->intent['STATUS']==='PENDING',
    'failed post-evidence operation release leaves DB logically unchanged');
$db=new FinalRefusalTxnDb();$db->lockHeld=false;
$mustReject(static fn()=>$service->reconcile($db,123,456),'caller must own existing CURS source named lock');
$db=new FinalRefusalTxnDb();$db->schema='factures';
$mustReject(static fn()=>$service->reconcile($db,123,456),'wrong SIF schema cannot reopen a bank attempt');
putenv('SIF_ENV=production');
$db=new FinalRefusalTxnDb();
$assert($service->reconcile($db,123,456)===false && $db->writes===0,
    'PRE/PROD remain unchanged and cannot automatically reopen a bank order');
echo "UC014 atomic refused bank recovery {$count} PASS (synthetic PDO)\n";
