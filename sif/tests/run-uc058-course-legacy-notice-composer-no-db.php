<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'||count($argv)!==1)exit(2);
require dirname(__DIR__).'/src/autoload.php';
use Prisma\Sif\Service\CourseLegacyNoticeComposer;
use Prisma\Sif\Service\CourseLegacyNoticePolicy as Policy;
use Prisma\Sif\Service\CoursePaymentBillingRecipient;
use Prisma\Sif\Exception\SifException;
putenv('SIF_ENV=development');
putenv('SIF_COURSE_LEGACY_NOTICES_START_AT=2026-11-11 00:00:00');

final class ScopedComposerFakeDb extends PDO {
    public array $sources=[];
    public function __construct(){}
    public function prepare(string $query,array $options=[]):PDOStatement|false {
        if(!str_starts_with(ltrim($query),'SELECT ')||str_contains($query,'FOR UPDATE'))
            throw new RuntimeException('Non-read-only source');
        $type=match(true){
            str_contains($query,'FROM notification_outbox WHERE UUID_NOTIFICATION')=>'source',
            str_contains($query,'FROM redsys_payment_intent i')=>'receipt',
            str_contains($query,'FROM redsys_payment_intent WHERE DS_ORDER')=>'intent',
            str_contains($query,'FROM payment_allocation')=>'allocation',
            str_contains($query,'FROM redsys_notifications n')=>'denied',
            default=>throw new RuntimeException('Unknown lookup'),
        };
        if($type==='receipt' && (
            !str_contains($query,'BINARY n.DS_ORDER = BINARY i.DS_ORDER')
            || !str_contains($query,'BINARY l.DS_ORDER = BINARY i.DS_ORDER'))) {
            throw new RuntimeException('Accepted bank/fiscal joins are not binary');
        }
        if($type==='denied' &&
            !str_contains($query,'BINARY i.DS_ORDER = BINARY n.DS_ORDER')) {
            throw new RuntimeException('Denied original intent join is not binary');
        }
        return new ScopedComposerFakeStmt($this,$type);
    }
}
final class ScopedComposerFakeStmt extends PDOStatement {
    public function __construct(private ScopedComposerFakeDb $db,private string $scope){}
    public function execute(?array $params=null):bool {
        if(!is_array($params)||$params===[])throw new RuntimeException('Unbound source');
        return true;
    }
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$rest):array {
        if($mode!==PDO::FETCH_ASSOC)throw new RuntimeException('Wrong fetch mode');
        if($this->scope==='denied' && (($this->db->sources['denied'][0]['PAYMENTS']??0)>0
            || ($this->db->sources['denied'][0]['LINKS']??0)>0))return [];
        return $this->db->sources[$this->scope]??[];
    }
    public function errorCode():?string{return '00000';}
}
$order='123456789012';$invoice='aaaaaaaa-bbbb-4ccc-8ddd-eeeeeeeeeeee';
$payment='ffffffff-ffff-4aaa-8bbb-cccccccccccc';
$origin='11111111-2222-4333-8444-555555555555';
$snapshot=[
 'inscription'=>['ID'=>456,'IDPAG'=>123,'INSC CURS'=>'M','CORREU'=>'alumne@example.test',
  'CURS'=>'CODI_CONGELAT_BD','MES'=>'11','NOM'=>'Anna',
  'COGNOMS'=>'Prova','DNI'=>'12345678Z'],
 'payment'=>['idpag'=>123,'amount'=>'100.00'],'course'=>['NOM_CURS'=>'Curs prova'],
 'declared_payer'=>['source'=>'PAY_CHECKOUT_DECLARED','document'=>'98765432A'],
 'confirmed_billing'=>['email'=>'factura@example.test','name'=>'Receptor Fiscal'],
];
$original=[
 'source_type'=>'CURS','ds_order'=>$order,'idpag'=>123,'inscription_id'=>456,
 'course_title'=>'Curs prova','payment_amount'=>'100.00',
 'payment_status'=>'PAID','remaining_after'=>'0.00','num_visible'=>'A2026/100',
 'recipient_resolution'=>CoursePaymentBillingRecipient::RESOLUTION,
];
$merchantParameters=base64_encode(json_encode([
 'Ds_Order'=>$order,'Ds_Date'=>'18/11/2026','Ds_Hour'=>'09:49'
],JSON_THROW_ON_ERROR));
$bankRaw=json_encode(['redsys'=>['merchant_parameters'=>$merchantParameters]],JSON_THROW_ON_ERROR);
$db=new ScopedComposerFakeDb();
$db->sources=[
 'source'=>[[
  'IDEMPOTENCY_KEY'=>'NOTIFY|COURSE_PAYMENT_CONFIRMED|ORDER:'.$order,
  'TEMPLATE_CODE'=>'COURSE_PAYMENT_CONFIRMED','STATUS'=>'PENDING',
  'CREATED_AT'=>'2026-11-11 00:00:01',
  'PAYLOAD_JSON'=>json_encode($original,JSON_THROW_ON_ERROR),
  'RECIPIENT_HASH'=>hash('sha256','factura@example.test'),
  'UUID_FACTURA'=>$invoice,'UUID_PAYMENT'=>$payment,
 ]],
 'receipt'=>[[
  'IDPAG'=>123,'SOURCE_TYPE'=>'CURS','SOURCE_ID'=>456,
  'SNAPSHOT_JSON'=>json_encode($snapshot,JSON_THROW_ON_ERROR),
  'INTENT_CREATED_AT'=>'2026-11-11 00:00:02',
  'EXPECTED_AMOUNT'=>'100.00','BANK_STATUS'=>'VALIDATED',
  'SIGNATURE_VALID'=>1,'RESPONSE_CODE'=>'0000','BANK_AMOUNT'=>'100.00',
  'BANK_RAW'=>$bankRaw,'BANK_HASH'=>hash('sha256',$merchantParameters),
  'CHARGE_AT'=>'2026-11-18 09:49:00',
  'LINK_INVOICE'=>$invoice,'LINK_PAYMENT'=>$payment,'CHARGE_STATUS'=>'CONFIRMED',
  'TIPUS_MOVIMENT'=>'CHARGE','CHARGE_AMOUNT'=>'100.00','CHARGE_ORDER'=>'123456789012','CHARGE_IDPAG'=>123,
  'ESTAT_FACTURA'=>'ISSUED','NUM_VISIBLE'=>'A2026/100',
 ]],
 'intent'=>[[
  'IDPAG'=>123,'SOURCE_TYPE'=>'CURS','SOURCE_ID'=>456,
  'SNAPSHOT_JSON'=>json_encode($snapshot,JSON_THROW_ON_ERROR),
 ]],
 'allocation'=>[['UUID_FACTURA'=>$invoice]],
 'denied'=>[[
  'BANK_ID'=>44,'DS_ORDER'=>'123456789012',
  'BANK_STATUS'=>'ERROR','SIGNATURE_VALID'=>1,'RESPONSE_CODE'=>'0190',
  'BANK_AMOUNT'=>'100.00','IDPAG'=>123,'SOURCE_TYPE'=>'CURS','SOURCE_ID'=>456,
  'EXPECTED_AMOUNT'=>'100.00','SNAPSHOT_JSON'=>json_encode($snapshot,JSON_THROW_ON_ERROR),
  'INTENT_CREATED_AT'=>'2026-11-11 00:00:02',
  'INTENT_CURRENCY'=>'EUR','CURRENCY_CODE'=>'978',
  'TERMINAL'=>'1','INTENT_TERMINAL'=>'1',
  'PAYLOAD_HASH'=>str_repeat('a',64),
  'EVIDENCE_HASH'=>str_repeat('a',64),
  'EVIDENCE_STATUS'=>'CAPTURED','EVIDENCE_RESPONSE'=>'0190','EVIDENCE_AMOUNT'=>'100.00',
  'PAYMENTS'=>0,'LINKS'=>0,
 ]],
];
$base=[
 'STATUS'=>'PENDING','TEMPLATE_CODE'=>'COURSE_TPV_GESTIO','TEMPLATE_VERSION'=>'v1',
 'RECIPIENT_TYPE'=>'GESTIO','RECIPIENT_HASH'=>hash('sha256','gestio@prisma.cat'),
 'UUID_FACTURA'=>$invoice,'UUID_PAYMENT'=>$payment,'CORRELATION_ID'=>'REDSYS|'.$order,
 'IDEMPOTENCY_KEY'=>Policy::key('COURSE_TPV_GESTIO',$order),
 'PAYLOAD_JSON'=>json_encode(['source'=>'SIGNED_REDSYS_SIF','event'=>'ACCEPTED',
  'ds_order'=>$order,'recipient_role'=>'GESTIO','source_notification_uuid'=>$origin],JSON_THROW_ON_ERROR),
];
$composer=new CourseLegacyNoticeComposer();$checks=0;
$check=static function(bool $ok,string $name)use(&$checks):void{
 if(!$ok)throw new RuntimeException('FAIL '.$name);
 ++$checks;echo "PASS {$name}\n";
};
$reject=static function(callable $run,string $name)use($check):void{
 try{$run();}catch(SifException){$check(true,$name);return;}
 throw new RuntimeException('Expected rejection '.$name);
};
$prepared=$composer->prepare($db,$base);
$check($prepared['ready']===true&&$prepared['to']==='gestio@prisma.cat'
 &&$prepared['attachments']===[]&&str_contains($prepared['text'],'DNI: 12345678Z')
 &&str_contains($prepared['text'],'Resultat: 0000')
 &&str_contains($prepared['text'],'Data i hora: 18/11/2026 09:49:00')
 &&str_contains($prepared['text'],'Concepte: 98765432A | Curs prova')
 &&str_contains($prepared['html'],'background-color: #e8ecf5')
 &&str_contains($prepared['html'],'Departament de Formació')
 &&$prepared['subject']==='Pagament TPV: 12345678Z | CODI_CONGELAT_BD | '
    .$order.' | 2026-11-18 · GESTIO · PrisMa',
 'Staff receives original WEB blue ticket with signed bank result and fiscal separation');
$support=$base;
$support['TEMPLATE_CODE']='COURSE_TPV_SUPORT';
$support['RECIPIENT_TYPE']='SUPORT';
$support['RECIPIENT_HASH']=hash('sha256','suport.informatic@prisma.cat');
$support['IDEMPOTENCY_KEY']=Policy::key('COURSE_TPV_SUPORT',$order);
$supportPayload=json_decode($support['PAYLOAD_JSON'],true);
$supportPayload['recipient_role']='SUPORT';
$support['PAYLOAD_JSON']=json_encode($supportPayload,JSON_THROW_ON_ERROR);
$preparedSupport=$composer->prepare($db,$support);
$check($preparedSupport['to']==='suport.informatic@prisma.cat'
 &&$preparedSupport['text']===$prepared['text']
 &&$preparedSupport['html']===$prepared['html']
 &&$preparedSupport['subject']==='Pagament TPV: 12345678Z | CODI_CONGELAT_BD | '
   .$order.' | 2026-11-18 · SUPORT · PrisMa',
 'Gestio and Suport receive separate, identical original tickets with correct role suffixes');
$db->sources['receipt'][0]['BANK_HASH']=str_repeat('0',64);
$reject(static fn()=>$composer->prepare($db,$base),
 'Signed bank payload hash mismatch blocks original ticket');
$db->sources['receipt'][0]['BANK_HASH']=hash('sha256',$merchantParameters);
$db->sources['receipt'][0]['CHARGE_AT']='2026-11-18 09:49:01';
$reject(static fn()=>$composer->prepare($db,$base),
 'Confirmed CHARGE time must match signed bank time');
$db->sources['receipt'][0]['CHARGE_AT']='2026-11-18 09:49:00';
$bad=$base;$bad['RECIPIENT_HASH']=hash('sha256','other@example.test');
$reject(static fn()=>$composer->prepare($db,$bad),'Staff recipient hash cannot be redirected');
$db->sources['receipt'][0]['CHARGE_STATUS']='PENDING';
$reject(static fn()=>$composer->prepare($db,$base),'Unconfirmed CHARGE denied');
$db->sources['receipt'][0]['CHARGE_STATUS']='CONFIRMED';
$db->sources['receipt'][0]['CHARGE_ORDER']='123456789013';
$reject(static fn()=>$composer->prepare($db,$base),
 'Cross-order CHARGE cannot authorize internal notice');
$db->sources['receipt'][0]['CHARGE_ORDER']=$order;
$db->sources['receipt'][0]['BANK_AMOUNT']='99.00';
$reject(static fn()=>$composer->prepare($db,$base),
 'Original receipt amount must match signed Redsys amount');
$db->sources['receipt'][0]['BANK_AMOUNT']='100.00';
// The canonical buyer receipt and the bank intent must remain tied to the
// same immutable enrollment/IDPAG after the SMTP claim (not just at planning).
$wrongSnapshot=$snapshot;
$wrongSnapshot['inscription']['ID']=999;
$db->sources['receipt'][0]['SNAPSHOT_JSON']=json_encode($wrongSnapshot,JSON_THROW_ON_ERROR);
$reject(static fn()=>$composer->prepare($db,$base),
    'Different frozen inscription ID cannot authorize SMTP');
$wrongSnapshot=$snapshot;
$wrongSnapshot['payment']['idpag']=999;
$db->sources['receipt'][0]['SNAPSHOT_JSON']=json_encode($wrongSnapshot,JSON_THROW_ON_ERROR);
$reject(static fn()=>$composer->prepare($db,$base),
    'Different frozen IDPAG cannot authorize SMTP');
$db->sources['receipt'][0]['SNAPSHOT_JSON']=json_encode($snapshot,JSON_THROW_ON_ERROR);
$debt=$base;$debt['TEMPLATE_CODE']='COURSE_TPV_MOROSITAT';
$debt['RECIPIENT_TYPE']='SECRETARIA';
$debt['RECIPIENT_HASH']=hash('sha256','secretaria@prisma.cat');
$debt['IDEMPOTENCY_KEY']=Policy::key('COURSE_TPV_MOROSITAT',$order);
$debtPayload=json_decode($debt['PAYLOAD_JSON'],true);
$debtPayload['recipient_role']='SECRETARIA';
$debt['PAYLOAD_JSON']=json_encode($debtPayload,JSON_THROW_ON_ERROR);
$check(str_contains($composer->prepare($db,$debt)['text'],'liquidat'),
 'Secretaria notice only with frozen paid debt');
$db->sources['source'][0]['PAYLOAD_JSON']=json_encode(
  array_replace($original,['payment_status'=>'PARTIALLY_PAID','remaining_after'=>'10.00']),
  JSON_THROW_ON_ERROR);
$reject(static fn()=>$composer->prepare($db,$debt),'Unpaid debt cannot notify Secretaria');
$db->sources['source'][0]['PAYLOAD_JSON']=json_encode($original,JSON_THROW_ON_ERROR);
$declined=[
 'STATUS'=>'PENDING','TEMPLATE_CODE'=>'COURSE_TPV_DENEGAT_COMPRADOR','TEMPLATE_VERSION'=>'v1',
 'RECIPIENT_TYPE'=>'COMPRADOR','RECIPIENT_HASH'=>hash('sha256','alumne@example.test'),
 'UUID_FACTURA'=>null,'UUID_PAYMENT'=>null,'CORRELATION_ID'=>'REDSYS|'.$order,
 'IDEMPOTENCY_KEY'=>Policy::key('COURSE_TPV_DENEGAT_COMPRADOR',$order),
 'PAYLOAD_JSON'=>json_encode(['source'=>'SIGNED_REDSYS_SIF','event'=>'DENIED',
   'ds_order'=>$order,'recipient_role'=>'COMPRADOR','source_bank_id'=>44],JSON_THROW_ON_ERROR),
];
$out=$composer->prepare($db,$declined);
$check($out['ready']===true&&$out['to']==='alumne@example.test'
 &&$out['attachments']===[]
 &&$out['subject']==='Pagament denegat - CODI_CONGELAT_BD - '.$order
 &&($out['dev_qa_banner']??null)==='ORIGINAL_PAYMENT'
 &&str_contains($out['text'],'Denegat 0190')
 &&str_contains($out['html'],'Departament de Formació')
 &&str_contains($out['html'],'firma/instagram.png')
 &&str_contains($out['html'],'pagament segur'),
 'Signed denial restores the original buyer subject, payment wording and corporate signature');
$db->sources['denied'][0]['RESPONSE_CODE']='9998';
$db->sources['denied'][0]['EVIDENCE_RESPONSE']='9998';
$reject(static fn()=>$composer->prepare($db,$declined),
    'Intermediate 3DS status never sends payment-denied email');
$db->sources['denied'][0]['RESPONSE_CODE']='0190';
$db->sources['denied'][0]['EVIDENCE_RESPONSE']='0190';
$db->sources['denied'][0]['PAYMENTS']=1;
$reject(static fn()=>$composer->prepare($db,$declined),
 'No rejection mail if actual CHARGE exists');
$db->sources['denied'][0]['PAYMENTS']=0;
$db->sources['denied'][0]['SIGNATURE_VALID']=0;
$reject(static fn()=>$composer->prepare($db,$declined),
 'Unsigned refusal cannot mail buyer');
// Migration cutoff is checked again immediately before SMTP, not only at planning.
$db->sources['source'][0]['CREATED_AT']='2026-11-10 23:59:59';
$reject(static fn()=>$composer->prepare($db,$base),
    'Recovered canonical outbox created before migration cutoff cannot send');
$db->sources['source'][0]['CREATED_AT']='2026-11-11 00:00:01';
$db->sources['receipt'][0]['INTENT_CREATED_AT']='2026-11-10 23:59:59';
$reject(static fn()=>$composer->prepare($db,$base),
    'Late recovered old original payment intent cannot send staff mail');
$db->sources['receipt'][0]['INTENT_CREATED_AT']='2026-11-11 00:00:02';
$db->sources['denied'][0]['SIGNATURE_VALID']=1;
$db->sources['denied'][0]['INTENT_CREATED_AT']='2026-11-10 23:59:59';
$reject(static fn()=>$composer->prepare($db,$declined),
    'Historic signed rejection cannot re-send buyer mail');
$db->sources['denied'][0]['INTENT_CREATED_AT']='2026-11-11 00:00:02';
putenv('SIF_COURSE_LEGACY_NOTICES_START_AT');
$reject(static fn()=>$composer->prepare($db,$base),
    'Missing cutoff blocks even an otherwise valid mail');
putenv('SIF_COURSE_LEGACY_NOTICES_START_AT=2026-11-11 00:00:00');
echo "UC058 scoped mail composer {$checks} checks PASS, synthetic PDO\n";
