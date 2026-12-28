<?php
declare(strict_types=1);
require dirname(__DIR__).'/src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\ManualIndependentPendingPaymentScope;
use Prisma\Sif\Service\ManualIndependentTransferService as Transfer;

function demand(bool $ok,string $label):void {if(!$ok)throw new RuntimeException('FAIL '.$label);}
function rejected(callable $fn,int $code):void {
    try{$fn();}catch(SifException $e){demand($e->getCode()===$code,'expected rejection');return;}
    throw new RuntimeException('Invalid transfer accepted');
}
$invoice='11111111-1111-4111-8111-111111111111';
$command='22222222-2222-4222-8222-222222222222';
$uuid='33333333-3333-4333-8333-333333333333';
$draft=['bank'=>'BBVA','reference'=>'TEST-REF-001','date'=>'2025-01-02','amount'=>'25.00'];
$p=Transfer::payload($invoice,$command,$draft);
demand($p['idempotency_key']==='INTRANET|PAGAMENT|COMMAND:'.$command,'canonical UC002 key');
demand($p['method']==='TRANSFERENCIA'&&$p['movement_type']==='CHARGE'&&$p['source_channel']==='INTRANET','canonical movement');
demand($p['allocations']===[['uuid_factura'=>$invoice,'allocation_type'=>'INVOICE_PAYMENT','amount'=>'25.00']],'one exact original allocation');
foreach(['idpag','enrollment_allocations','ds_order','provider_ref','bank_reviewed'] as $field)demand(!array_key_exists($field,$p),'no academic or PSP alias or fabricated review: '.$field);
foreach([
    ['bank'=>'OTHER'],['reference'=>''],['reference'=>' TEST'],['reference'=>"TEST\n"],['reference'=>str_repeat('a',121)],
    ['date'=>'2025-02-29'],['date'=>'2999-01-01'],['amount'=>'0.00'],['amount'=>'25.001'],['amount'=>'-25.00'],
    ['amount'=>25],['allocation'=>[]],
] as $change)rejected(fn()=>Transfer::payload($invoice,$command,array_replace($draft,$change)),422);
rejected(fn()=>Transfer::payload($invoice,'not-uuid',$draft),422);
demand(!Transfer::enabled(['env'=>'production']),'never production');
rejected(fn()=>ManualIndependentPendingPaymentScope::withBankReviewAudit([],$p),409);
$a=ManualIndependentPendingPaymentScope::withBankReviewAudit(['payment_audit_changeset'=>['existing'=>true]],$p+['bank_reviewed'=>true]);
demand($a['payment_audit_changeset']['existing']===true,'preserves prior audit');
$review=$a['payment_audit_changeset']['manual_independent_review'];
demand($review['attestation_source']==='HUMAN_BANK_VIEWED'&&$review['uuid_factura']===$invoice
    &&$review['reference_sha256']===hash('sha256',$draft['reference']),'review audit and exact fingerprint; no raw reference');

// PDO doubles test only the read-only, actor-bound terminal proof. No SQL
// connection, actual payment, flag manipulation or fiscal side effects.
final class TransferProofStatement extends PDOStatement
{
    private array $rows=[];
    public function __construct(private TransferProofDb $db,private string $sql){}
    public function execute(?array $params=null):bool{
        if(str_contains($this->sql,'FROM payment_transaction WHERE IDEMPOTENCY_KEY = ?')){
            demand($params===[$this->db->key],'original payment key');
            $this->rows=$this->db->payment?[$this->db->payment]:[];
        }elseif(str_contains($this->sql,'FROM payment_allocation WHERE UUID_PAYMENT=? FOR UPDATE')){
            demand($params===[$this->db->payment['UUID_PAYMENT']],'original allocations');
            $this->rows=$this->db->allocations;
        }else throw new RuntimeException('Unexpected SQL: '.$this->sql);
        return true;
    }
    public function fetch(int $mode=PDO::FETCH_DEFAULT,int $cursorOrientation=PDO::FETCH_ORI_NEXT,int $cursorOffset=0):mixed{return $this->rows[0]??false;}
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array{return $this->rows;}
    public function closeCursor():bool{return true;}
}
final class TransferProofDb extends PDO
{
    public function __construct(public string $key,public ?array $payment,public array $allocations){}
    public function prepare(string $query,array $options=[]):PDOStatement|false{return new TransferProofStatement($this,$query);}
}
$fingerprint=(new ReflectionMethod(Transfer::class,'fingerprint'))->invoke(null,$p,'operator','60.00');
$proof=['invoice_uuid'=>$invoice,'uuid_payment'=>$uuid,'num_visible'=>'A2026/125','amount'=>'25.00',
    'outstanding'=>'60.00','remaining'=>'35.00','fingerprint'=>$fingerprint,'date'=>$draft['date'],
    'bank'=>$draft['bank'],'reference_sha256'=>hash('sha256',$draft['reference'])];
$event=['ACTOR_ID'=>'operator','RESULT'=>'COMMITTED','CHANGESET_JSON'=>json_encode($proof,JSON_THROW_ON_ERROR)];
$payment=['UUID_PAYMENT'=>$uuid,'TIPUS_MOVIMENT'=>'CHARGE','METODE'=>'TRANSFERENCIA','SOURCE_CHANNEL'=>'INTRANET',
    'ESTAT'=>'CONFIRMED','IDPAG'=>null,'IMPORT'=>'25.00','REFERENCIA_BANCARIA'=>$draft['reference'],
    'BANK_NAME'=>$draft['bank'],'DATA_MOVIMENT'=>$draft['date'].' 00:00:00'];
$allocation=['UUID_FACTURA'=>$invoice,'IMPORT_ASSIGNAT'=>'25.00','TIPUS_ASSIGNACIO'=>'INVOICE_PAYMENT'];
$db=new TransferProofDb($p['idempotency_key'],$payment,[$allocation]);
$recover=(new ReflectionMethod(Transfer::class,'recovered'));
$read=fn($e,$actor='operator',$fp=null,$payload=null)=>$recover->invoke(null,$db,$e,$invoice,$command,$actor,$fp,$payload);
$r=$read($event);
demand($r['status']==='TRANSFER_COMMITTED'&&$r['uuid_payment']===$uuid&&$r['remaining']==='35.00','original committed receipt');
demand($read($event,'operator',$fingerprint,$p)['idempotency_reused']===true,'same payload replay');
rejected(fn()=>$read($event,'other'),409);
rejected(fn()=>$read($event,'operator',$fingerprint,array_replace($p,['amount'=>'26.00'])),409);
$db->allocations=[array_replace($allocation,['IMPORT_ASSIGNAT'=>'12.00'])];
rejected(fn()=>$read($event),409);
$db->allocations=[$allocation,$allocation];
rejected(fn()=>$read($event),409);
$db->payment=null;
rejected(fn()=>$read($event),409);
$closed=['ACTOR_ID'=>'operator','RESULT'=>'CLOSED','CHANGESET_JSON'=>json_encode(['invoice_uuid'=>$invoice])];
demand($read($closed)['status']==='TRANSFER_CLOSED','closed terminal prevents delayed confirmation');
$db->payment=$payment;
rejected(fn()=>$read($closed),409);
echo "PASS independent transfer payload, attestation, original receipt replay and closed terminal (no DB)\n";
