<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Domain\DecimalAmount;
use Prisma\Sif\Domain\PaymentStatusCalculator;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Repository\InvoiceDocumentSnapshotRepository;
use Prisma\Sif\Repository\LegacyUsocSnapshotRepository;
use Prisma\Sif\Repository\PaymentRepository;
use Prisma\Sif\Repository\SifAuditEventRepository;
use Prisma\Sif\Repository\UsocFinancingCaseRepository;

/** First student quota funded by the signed FAC044 fiscal transfer, not by
 * a new bank/card receipt. The entity share is never part of this account.
 * One dedicated fiscal document per signed contribution, one aggregate financing case. */
final class Fac044UsocStudentTransfer
{
    private const PREFIX='FAC044|USOC_STUDENT_F1|';
    private const PAYMENT='FAC044|USOC_STUDENT_APPLY|';
    private const ALLOCATION='FAC044_USOC_STUDENT';
    private const RESOURCE='FAC044_USOC_STUDENT_TRANSFER';
    private static ?array $issuing=null;
    private static ?array $applying=null;

    private static function need(bool $ok):void
    {if(!$ok)throw new \DomainException('REVIEW: first USOC student transfer requires exact approved quota and original funds');}
    private static function digest(array $v):string{return TransitionalCourseChangeEventBinding::digest($v);}
    private static function rows(PDO $db,string $sql,array $args):array{return RefundRegistrationSql::rows($db,$sql,$args);}
    private static function norm(mixed $v):string{return strtoupper((string)preg_replace('/[\s.\-]+/u','',trim((string)$v)));}
    public static function isKey(mixed $key):bool{return is_string($key)&&str_starts_with(strtoupper(trim($key)),self::PREFIX);}
    public static function key(string $request,string $slot):string{return self::PREFIX.$request.'|'.substr(hash('sha256',$slot),0,32);}
    private static function paymentKey(string $request):string{return self::PAYMENT.hash('sha256',$request);}
    private static function cases():UsocFinancingCaseRepository{return new UsocFinancingCaseRepository(new UuidGenerator());}

    /** Positive WEB quote reread under the shared FLOW/WEB fence. Existing
     * unrelated F1s, intents, historical collections and cases fail closed. */
    public static function quote(PDO $db,PDO $web,int $id,array $baseline,?string $request):?array
    {
        if(($baseline['shared_family']['owner']??null)!=='USOC')return null;
        self::need($db->inTransaction()&&$web->inTransaction()&&($request===null||CourseReceiptOwnershipJournal::uuid($request)));
        $idpag=$baseline['idpag'];
        $case=self::cases()->findByInscriptionAndIdpag($db,$id,$idpag,true);
        if($case!==null)return null;
        $before=$baseline['before_cents'];
        $snapshot=(new LegacyUsocSnapshotRepository())->loadApprovedStudent($web,$idpag,$id);
        $i=$snapshot['inscription'];$u=$snapshot['usoc'];
        self::need(DecimalAmount::cents($i['PAGAMENT']??'0.00')===$before&&empty($i['FACTURA_RELACIONADA'])
            &&DecimalAmount::cents($u['student_amount'])>0&&DecimalAmount::cents($u['entity_amount'])>0);
        self::need(self::rows($db,'SELECT UUID_CASE FROM usoc_financing_case WHERE ID_INSC=? OR IDPAG=? LIMIT 1 FOR UPDATE',[$id,$idpag])===[]
            &&self::rows($db,'SELECT UUID_PAYMENT FROM payment_transaction WHERE IDPAG=? LIMIT 1 FOR UPDATE',[$idpag])===[]
            &&self::rows($db,"SELECT UUID_INTENT FROM redsys_payment_intent WHERE IDPAG=? OR (SOURCE_TYPE IN ('CURS','USOC_ALUMNE') AND SOURCE_ID=?) LIMIT 1 FOR UPDATE",[$idpag,(string)$id])===[]
            &&!ManualUsocStudentInstallment::familyExists($db,$id,$idpag));
        $payload=(new LegacyUsocInvoicePayloadBuilder())->buildStudentPayload($snapshot);
        $rel=$payload['relations'][0];$rel['relation_type']='ORIGIN';
        unset($rel['factura_relacionada']);
        $q=['id'=>$id,'idpag'=>$idpag,'student_cents'=>DecimalAmount::cents($u['student_amount']),
            'entity_cents'=>DecimalAmount::cents($u['entity_amount']),'quote_sha256'=>self::digest($u),
            'edition'=>$baseline['shared_family']['members'][$id],
            'holder_sha256'=>hash('sha256',self::norm($i['DNI'])),
            'line'=>$payload['lines'][0],'totals'=>$payload['totals'],'relation'=>$rel];
        $found=self::documents($db,$q);
        if($found===[]){
            // Native empty installment ledger rejects commercial or fiscal
            // leftovers even if WEB has not yet been projected.
            $observed=ManualUsocStudentInstallment::observe($db,$web,$id,true);
            self::need($observed['ledger']['paid']==='0.00'&&$observed['ledger']['invoices']===[]);
        }
        [$paid,$prior,$moves]=self::ledger($db,$q,$found,true);
        self::need($before===$paid&&$paid<$q['student_cents']&&count($prior)<64);
        if($request===null)self::need(count($found)===count($prior));
        $actual=array_column(self::rows($db,'SELECT UUID_MOVEMENT FROM enrollment_fund_movement WHERE ID_INSC_ORIGEN=? OR ID_INSC_DESTI=? ORDER BY UUID_MOVEMENT FOR UPDATE',[$id,$id]),'UUID_MOVEMENT');
        self::need($moves===$actual);
        if($prior!==[])$q['prior']=$prior;
        return $q;
    }

    private static function documents(PDO $db,array $q):array
    {
        return array_column(self::rows($db,"SELECT f.UUID_FACTURA FROM factura f WHERE
            EXISTS(SELECT 1 FROM fact_rels r WHERE r.UUID_FACTURA=f.UUID_FACTURA AND
                (r.IDPAG=? OR (r.SOURCE_TYPE='INSCRIPCIO' AND r.SOURCE_ID=?)))
            OR EXISTS(SELECT 1 FROM factura_linia l WHERE l.UUID_FACTURA=f.UUID_FACTURA AND l.SOURCE_TYPE='INSCRIPCIO' AND l.SOURCE_ID=?)
            ORDER BY f.UUID_FACTURA LIMIT 101 FOR UPDATE",[$q['idpag'],(string)$q['id'],(string)$q['id']]),'UUID_FACTURA');
    }

    /** Rebuild every installment from the signed scope, its payment and the
     * physical lots. Pending siblings must still match the exact issuer set. */
    private static function ledger(PDO $db,array $q,array $docs,bool $ack):array
    {
        self::need(count($docs)<=100);
        unset($q['prior']);
        $paid=0;$prior=[];$moves=[];
        foreach($docs as $doc){
            $rows=self::rows($db,'SELECT IDEMPOTENCY_KEY,TOTAL,ESTAT_FACTURA,ESTAT_COBRAMENT FROM factura WHERE UUID_FACTURA=? FOR UPDATE',[$doc]);
            self::need(count($rows)===1&&self::isKey($rows[0]['IDEMPOTENCY_KEY'])&&$rows[0]['ESTAT_FACTURA']==='ISSUED'
                &&self::rows($db,'SELECT UUID_FACTURA_RECTIFICATIVA FROM factura_rectificacio WHERE UUID_FACTURA_RECTIFICADA=? LIMIT 1 FOR UPDATE',[$doc])===[]);
            $b=self::proof($db,$doc);
            if($b===null){
                self::need($rows[0]['ESTAT_COBRAMENT']==='PENDING');
                continue;
            }
            $original=$b['quote'];unset($original['prior']);
            self::need(self::digest($original)===self::digest($q)&&$rows[0]['ESTAT_COBRAMENT']==='PAID'
                &&str_starts_with($rows[0]['IDEMPOTENCY_KEY'],self::PREFIX.$b['request'].'|')
                &&DecimalAmount::cents($rows[0]['TOTAL'])===$b['paid_cents']
                &&array_column(self::rows($db,'SELECT UUID_PAYMENT FROM payment_allocation WHERE UUID_FACTURA=? FOR UPDATE',[$doc]),'UUID_PAYMENT')===[$b['payment']]);
            if($ack){
                if(isset($b['batch'])){
                    $v=StudentWalletMultiOriginTransfer::verified($db,$b['batch'],$b['actor']);
                    self::need(isset($v['children_by_request'][$b['request']])&&$v['destination']===$q['id']);
                    $state=(new TransitionalEnrollmentPaymentProjection())->load($db,$v['projection']['operation']);
                    self::need($state!==null&&$state['plan']===$v['projection']&&$state['acknowledged']);
                }else{
                    $status=StudentWalletDirectTransfer::status($db,$b['request'],$b['actor'],$b['origin'],$q['id']);
                    self::need(($status['status']??null)==='ACKNOWLEDGED');
                }
            }
            $paid+=$b['paid_cents'];$prior[$doc]=$b['paid_cents'];
            foreach($b['moves'] as $move){
                self::need(!isset($moves[$move])&&self::rows($db,'SELECT UUID_MOVEMENT FROM enrollment_fund_movement WHERE REVERSES_UUID_MOVEMENT=? LIMIT 1 FOR UPDATE',[$move])===[]);
                $moves[$move]=true;
            }
        }
        self::need($paid<=$q['student_cents']);
        $moves=array_keys($moves);sort($moves,SORT_STRING);
        return [$paid,$prior,$moves];
    }

    /** Preserve all native fiscal fields except the contribution amount. */
    public static function slice(array $q,int $amount):array
    {
        self::need($amount>0&&$amount<=$q['student_cents']-array_sum($q['prior']??[]));
        if($amount===$q['student_cents'])return $q;
        $value=DecimalAmount::format($amount);
        foreach(['unit_price','base','import_base','taxable_base','total'] as $k)$q['line'][$k]=$value;
        foreach(['import_base','taxable_base','total'] as $k)$q['totals'][$k]=$value;
        return $q;
    }

    /** Compare native line, exemption, total and visible enrollment relation;
     * billing details are signed by the fiscal owner, not inferred from NIF. */
    public static function assertPayload(array $v,array $q):void
    {
        self::need(($v['series']??null)==='A'&&($v['type']??null)==='F1'
            &&($v['source_channel']??null)==='INTRANET'
            &&hash_equals($q['holder_sha256'],hash('sha256',self::norm($v['billing']['nif']??null)))
            &&is_array($v['lines']??null)&&array_is_list($v['lines'])&&count($v['lines'])===1
            &&is_array($v['relations']??null)&&array_is_list($v['relations'])&&count($v['relations'])===1
            &&is_array($v['totals']??null));
        // Native validator/freeze can add metadata. Require the exact native
        // commercial line fields and reject additional fiscal line inputs.
        foreach(['line'=>$v['lines'][0],'totals'=>$v['totals'],'relation'=>$v['relations'][0]] as $key=>$actual){
            foreach($q[$key] as $field=>$value){
                self::need(array_key_exists($field,$actual)&&(string)$actual[$field]===(string)$value);
            }
        }
        self::need(array_diff(array_keys($v['lines'][0]),array_keys($q['line']))===[]
            &&array_diff(array_keys($v['totals']),array_keys($q['totals']))===[]
            &&array_diff(array_keys($v['relations'][0]),array_keys($q['relation']))===[]);
    }

    public static function assertPartition(array $a,array $scope):void
    {
        $q=$scope['terms']['first_usoc_student']??null;
        if($q===null)return;
        self::need(($scope['baseline'][$a['destination']]['shared_family']['owner']??null)==='USOC'
            &&$q['id']===$a['destination']&&$q['idpag']===$scope['baseline'][$a['destination']]['idpag']
            &&$scope['baseline'][$a['destination']]['before_cents']===array_sum($q['prior']??[])
            &&count(array_unique($a['destinations']))===1
            &&array_keys($a['parts'])===array_keys($scope['attributions'])
            &&array_diff_key($a['parts'],$a['destinations'])===[]
            &&array_diff_key($a['destinations'],$a['parts'])===[]);
        $slice=self::slice($q,array_sum($a['parts']));
        $originals=[];
        foreach($scope['attributions'] as $lot=>$root){
            self::need(!isset($root['historical_receipt_parts']));
            StudentWalletFiscalHandoff::assertSourceLot($lot,$root,$a['origin'],$a['parts'][$lot]);
            $originals[$root['current_invoice_uuid']]=true;
        }
        if($a['schema']===StudentWalletFiscalProducer::APPROVAL){
            $p=StudentWalletFiscalProducer::plan($a);
            self::need(count($p['replacements'])===1&&array_diff_key($p['corrections'],$originals)===[]
                &&array_diff_key($originals,$p['corrections'])===[]);
            self::assertPayload(reset($p['replacements']),$slice);
        }else self::need($a['schema']===StudentWalletFiscalHandoff::APPROVAL);
    }

    public static function assertPhysicalRoots(PDO $db,array $scope):void
    {
        if(!isset($scope['terms']['first_usoc_student']))return;
        foreach($scope['attributions'] as $lot=>$root){
            if(isset($root['incoming_transfer_uuid']))
                StudentWalletFamilyEvidence::assertFiscalArrival($db,$lot,$root,$scope['origin']);
            $r=self::rows($db,"SELECT m.UUID_PAYMENT,m.UUID_FACTURA,m.ID_FACTURA_LINIA,m.ID_INSC_DESTI,p.TIPUS_MOVIMENT,p.ESTAT
                FROM enrollment_fund_movement m JOIN payment_transaction p ON p.UUID_PAYMENT=m.UUID_PAYMENT
                WHERE m.UUID_MOVEMENT=? AND m.MOVEMENT_TYPE='EXTERNAL_ALLOCATION' AND m.UUID_CREDIT IS NULL FOR UPDATE",[$root['root_movement_uuid']]);
            self::need(count($r)===1&&$r[0]['UUID_PAYMENT']===$root['uuid_payment']&&$r[0]['UUID_FACTURA']===$root['uuid_factura']
                &&(int)$r[0]['ID_FACTURA_LINIA']===$root['line_id']&&(int)$r[0]['ID_INSC_DESTI']===$root['root_enrollment_id']
                &&$r[0]['TIPUS_MOVIMENT']==='CHARGE'&&$r[0]['ESTAT']==='CONFIRMED');
        }
    }

    public static function assertIssue(array $payload):void
    {
        if(self::isKey($payload['idempotency_key']??null))
            self::need(self::$issuing===[$payload['idempotency_key'],$payload['correlation_id']??null]);
    }

    /** Only the existing signed producer can invoke this after its checkpoint. */
    public static function issue(InvoiceService $service,array $payload):array
    {
        self::need(self::$issuing===null&&self::isKey($payload['idempotency_key']??null));
        self::$issuing=[$payload['idempotency_key'],$payload['correlation_id']];
        try{return $service->issueInvoice($payload);}
        finally{self::$issuing=null;}
    }

    public static function candidate(PDO $db,string $invoice,array $q,?string $request):void
    {
        $row=self::rows($db,'SELECT IDEMPOTENCY_KEY,TIPUS_SERIE,TIPUS_FACTURA,SOURCE_CHANNEL,ESTAT_FACTURA,ESTAT_COBRAMENT,TOTAL FROM factura WHERE UUID_FACTURA=? FOR UPDATE',[$invoice]);
        self::need(count($row)===1&&self::isKey($row[0]['IDEMPOTENCY_KEY'])&&($request===null||str_starts_with($row[0]['IDEMPOTENCY_KEY'],self::PREFIX.$request.'|'))
            &&$row[0]['SOURCE_CHANNEL']==='INTRANET'&&$row[0]['TIPUS_SERIE']==='A'&&$row[0]['TIPUS_FACTURA']==='F1'
            &&$row[0]['ESTAT_FACTURA']==='ISSUED'&&$row[0]['ESTAT_COBRAMENT']==='PENDING'
            &&self::rows($db,'SELECT UUID_PAYMENT FROM payment_allocation WHERE UUID_FACTURA=? LIMIT 1 FOR UPDATE',[$invoice])===[]);
        $q=self::slice($q,DecimalAmount::cents($row[0]['TOTAL']));
        $f=(new InvoiceDocumentSnapshotRepository())->loadFrozen($db,$invoice);
        $p=$f['payload'];
        // Projection of the native validated fields; frozen canonical
        // payload may include registration metadata absent in the request.
        self::assertPayload(['series'=>$row[0]['TIPUS_SERIE'],'type'=>$p['type'],'source_channel'=>'INTRANET','billing'=>$p['billing'],
            'lines'=>[array_intersect_key($p['lines'][0],$q['line'])],
            'totals'=>array_intersect_key($p['totals'],$q['totals']),
            'relations'=>[array_intersect_key($p['relations'][0],$q['relation'])]],$q);
        self::need(count($p['lines'])===1&&count($p['relations'])===1);
    }

    /** A transfer-funded fiscal target is not a new bank/card debt. */
    public static function assertNoDirectCollection(PDO $db,string $invoice):void
    {
        if(getenv('SIF_ENV')!=='development')return;
        $r=self::rows($db,'SELECT IDEMPOTENCY_KEY FROM factura WHERE UUID_FACTURA=?',[$invoice]);
        self::need(count($r)!==1||!self::isKey($r[0]['IDEMPOTENCY_KEY']));
    }

    /** Shared payment writer: reserved application key cannot be forged, and
     * a staged F1 cannot receive a generic bank receipt/compensation. */
    public static function assertPayment(PDO $db,array $payload):void
    {
        $key=strtoupper(trim((string)($payload['idempotency_key']??'')));
        $reserved=str_starts_with($key,self::PAYMENT);
        if($reserved)self::need(self::$applying!==null&&self::$applying[0]===$db&&self::$applying[1]===($payload['idempotency_key']??null));
        foreach($payload['allocations']??[] as $a)if(strtoupper(trim((string)($a['allocation_type']??'')))===self::ALLOCATION)self::need($reserved);
        if(getenv('SIF_ENV')!=='development'&&!$reserved)return;
        foreach($payload['allocations']??[] as $a){
            $invoice=$a['uuid_factura']??null;
            if(!is_string($invoice))continue;
            $r=self::rows($db,'SELECT IDEMPOTENCY_KEY FROM factura WHERE UUID_FACTURA=?',[$invoice]);
            if(count($r)!==1||!self::isKey($r[0]['IDEMPOTENCY_KEY']))continue;
            if(($payload['movement_type']??null)==='REFUND'){
                // No generic refund may spend uncommitted first-F1 funding.
                self::need(self::proof($db,$invoice)!==null);continue;
            }
            self::need($reserved&&self::$applying===[$db,$payload['idempotency_key'],$invoice]
                &&count($payload['allocations'])===1&&$payload['movement_type']==='COMPENSATION'
                &&$a['allocation_type']===self::ALLOCATION);
        }
    }

    /** Called only after the native wallet writer verified every physical
     * child. Invoice payment status + financing case + journal + PREPARE
     * share the owning SIF transaction; no independent money ingress. */
    public static function apply(PDO $db,array $a,array $fresh,array $moves,string $decision,array $audit):void
    {
        $q=$fresh['scope']['terms']['first_usoc_student']??null;
        if($q===null)return;
        self::need($db->inTransaction()&&self::$applying===null&&$moves!==[]);
        self::assertPartition($a,$fresh['scope']);
        $invoice=reset($a['destinations']);self::candidate($db,$invoice,$q,$a['request_id']);
        $key=self::paymentKey($a['request_id']);$amount=DecimalAmount::format(array_sum($a['parts']));
        $writer=new PaymentService(new TransactionRunner($db),new PaymentPayloadValidator(),new PaymentRepository(new UuidGenerator(),new PaymentStatusCalculator()));
        self::$applying=[$db,$key,$invoice];
        try{
            $result=$writer->registerPaymentInTransaction($db,[
                'idempotency_key'=>$key,'movement_type'=>'COMPENSATION','method'=>'COMPENSACIO','source_channel'=>'INTRANET',
                'amount'=>$amount,'movement_date'=>substr(CourseReceiptOwnershipJournal::clock($db),0,19),
                'allocations'=>[['uuid_factura'=>$invoice,'amount'=>$amount,'allocation_type'=>self::ALLOCATION]],
            ]);
        }finally{self::$applying=null;}
        self::need(($result['ok']??false)===true&&!($result['idempotency_reused']??true));
        sort($moves,SORT_STRING);
        $body=['request'=>$a['request_id'],'invoice'=>$invoice,'payment'=>$result['uuid_payment'],'moves'=>$moves,'quote'=>$q,'decision'=>$decision];
        (new SifAuditEventRepository())->append($db,['resource_type'=>self::RESOURCE,'resource_id'=>$invoice,'action'=>'FAC044_USOC_STUDENT_APPLIED',
            'result'=>'SUCCEEDED','correlation_id'=>'FAC044|FREE|'.$a['request_id'],'causation_id'=>$decision,
            'after_hash'=>self::digest($body),'changeset'=>$body]+$audit);
        self::need(self::proof($db,$invoice)!==null);
        $header=self::rows($db,'SELECT ESTAT_COBRAMENT FROM factura WHERE UUID_FACTURA=? FOR UPDATE',[$invoice]);
        self::need(count($header)===1&&$header[0]['ESTAT_COBRAMENT']==='PAID');
        $docs=self::documents($db,$q);
        [$paid,$prior]=self::ledger($db,$q,$docs,false);
        self::need(isset($prior[$invoice])&&$prior[$invoice]===array_sum($a['parts']));
        if($paid===$q['student_cents']){
            self::need(count($prior)===count($docs));
            self::cases()->recordStudentInvoice($db,$q['id'],$q['idpag'],array_key_first($prior),
                DecimalAmount::format($paid),DecimalAmount::format($q['entity_cents']),'FAC044|FREE|'.$a['request_id']);
        }
    }

    /** Immutable receipt proof: no synthetic CHARGE or credit. Original
     * roots are reread through the native durable scope verifier. */
    public static function proof(PDO $db,string $invoice):?array
    {
        self::need($db->inTransaction());
        $rows=self::rows($db,'SELECT CHANGESET_JSON,AFTER_HASH,CAUSATION_ID,CORRELATION_ID FROM sif_audit_event WHERE RESOURCE_TYPE=? AND RESOURCE_ID=? AND ACTION=? AND RESULT=? LIMIT 2 FOR UPDATE',
            [self::RESOURCE,$invoice,'FAC044_USOC_STUDENT_APPLIED','SUCCEEDED']);
        if($rows===[])return null;
        self::need(count($rows)===1);
        $b=json_decode($rows[0]['CHANGESET_JSON'],true,32,JSON_THROW_ON_ERROR);
        self::need(is_array($b)&&$rows[0]['AFTER_HASH']===self::digest($b)&&$b['invoice']===$invoice
            &&$rows[0]['CAUSATION_ID']===$b['decision']&&$rows[0]['CORRELATION_ID']==='FAC044|FREE|'.$b['request']);
        $owner=self::rows($db,"SELECT CHANGESET_JSON,AFTER_HASH FROM sif_audit_event WHERE UUID_EVENT=? AND RESOURCE_TYPE='FAC044_WALLET_TRANSFER' AND RESOURCE_ID=? AND ACTION='FAC044_FREE_SCOPE_VERIFIED' AND RESULT='SUCCESS' FOR UPDATE",[$b['decision'],$b['request']]);
        self::need(count($owner)===1);
        $body=json_decode($owner[0]['CHANGESET_JSON'],true,32,JSON_THROW_ON_ERROR);
        self::need($owner[0]['AFTER_HASH']===self::digest($body)&&is_array($body['first_usoc_student']??null)&&self::digest($body['first_usoc_student'])===self::digest($b['quote']));
        $plan=json_decode($body['manifest_json'],true,32,JSON_THROW_ON_ERROR);$q=$b['quote'];
        $contracts=TransitionalEnrollmentMultiInvoiceScopePlan::contracts($plan);
        self::need($contracts!==[]&&$plan['manifest']['payload']['id_insc_destination']===$q['id']);
        $sum=0;$roots=[];$moves=[];
        foreach($contracts as $contract)foreach($contract['children'] as $key=>$child){
            $m=self::rows($db,'SELECT UUID_MOVEMENT,ID_INSC_DESTI,DESTINATION_UUID_FACTURA,IMPORT,MOVEMENT_TYPE FROM enrollment_fund_movement WHERE IDEMPOTENCY_KEY=? FOR UPDATE',[$key]);
            self::need(count($m)===1&&(int)$m[0]['ID_INSC_DESTI']===$q['id']&&$m[0]['DESTINATION_UUID_FACTURA']===$invoice
                &&$m[0]['MOVEMENT_TYPE']==='INTERNAL_TRANSFER'&&DecimalAmount::cents($m[0]['IMPORT'])===array_sum($child['parts']));
            $uuid=$m[0]['UUID_MOVEMENT'];$moves[]=$uuid;$sum+=array_sum($child['parts']);
            foreach($child['parts'] as $lot=>$n){
                $p=self::rows($db,"SELECT IMPORT FROM enrollment_fund_movement_provenance WHERE UUID_MOVEMENT=? AND UUID_SOURCE_MOVEMENT=? AND RELATION_TYPE='CONSUMES' FOR UPDATE",[$uuid,$lot]);
                self::need(count($p)===1&&DecimalAmount::cents($p[0]['IMPORT'])===$n);
            }
        }
        foreach($plan['manifest']['groups'] as $group)foreach($group['proposal']['manifest']['lots'] as $lot){
            self::need($group['proposal']['manifest']['destination_invoice']===$invoice);
            $r=self::rows($db,"SELECT p.UUID_PAYMENT,m.UUID_FACTURA,m.ID_FACTURA_LINIA,m.ID_INSC_DESTI FROM payment_transaction p JOIN enrollment_fund_movement m ON m.UUID_PAYMENT=p.UUID_PAYMENT
                WHERE m.UUID_MOVEMENT=? AND m.MOVEMENT_TYPE='EXTERNAL_ALLOCATION' AND m.UUID_CREDIT IS NULL AND p.TIPUS_MOVIMENT='CHARGE' AND p.ESTAT='CONFIRMED' FOR UPDATE",[$lot['root_movement_uuid']]);
            self::need(count($r)===1&&$r[0]['UUID_PAYMENT']===$lot['uuid_payment']
                &&$r[0]['UUID_FACTURA']===$lot['original_invoice_uuid']
                &&(int)$r[0]['ID_FACTURA_LINIA']===$lot['original_line_id']
                &&(int)$r[0]['ID_INSC_DESTI']===$lot['root_enrollment_id']);
            $roots[$lot['uuid_payment']]=true;
        }
        sort($moves,SORT_STRING);self::need($moves===$b['moves']&&$sum>0&&$sum<=$q['student_cents']-array_sum($q['prior']??[]));
        $receipt=self::rows($db,'SELECT p.IDEMPOTENCY_KEY,p.TIPUS_MOVIMENT,p.METODE,p.ESTAT,p.IDPAG,p.IMPORT,a.UUID_FACTURA,a.IMPORT_ASSIGNAT,a.TIPUS_ASSIGNACIO FROM payment_transaction p JOIN payment_allocation a ON a.UUID_PAYMENT=p.UUID_PAYMENT WHERE p.UUID_PAYMENT=? FOR UPDATE',[$b['payment']]);
        self::need(count($receipt)===1&&$receipt[0]['IDEMPOTENCY_KEY']===self::paymentKey($b['request'])
            &&$receipt[0]['TIPUS_MOVIMENT']==='COMPENSATION'&&$receipt[0]['METODE']==='COMPENSACIO'&&$receipt[0]['ESTAT']==='CONFIRMED'
            &&$receipt[0]['IDPAG']===null&&$receipt[0]['UUID_FACTURA']===$invoice&&$receipt[0]['TIPUS_ASSIGNACIO']===self::ALLOCATION
            &&DecimalAmount::cents($receipt[0]['IMPORT'])===$sum&&DecimalAmount::cents($receipt[0]['IMPORT_ASSIGNAT'])===$sum
            &&self::rows($db,'SELECT UUID_MOVEMENT FROM enrollment_fund_movement WHERE UUID_PAYMENT=? LIMIT 1 FOR UPDATE',[$b['payment']])===[]);
        $receipts=array_keys($roots);sort($receipts,SORT_STRING);
        return $b+['paid_cents'=>$sum,'batch'=>$body['batch_request']??null,'receipts'=>$receipts,'actor'=>$body['actor_id'],'origin'=>$plan['manifest']['payload']['id_insc_origin']];
    }

    /** Look up the instalment that completed the obligation. The invoice on
     * the case can be an earlier instalment, so it is not a request locator. */
    public static function completion(PDO $db,array $case,string $actor):?array
    {
        self::need($db->inTransaction()&&CourseReceiptOwnershipJournal::actor($actor));
        $id=(int)$case['ID_INSC'];$idpag=(int)$case['IDPAG'];
        $header=self::rows($db,'SELECT IDEMPOTENCY_KEY FROM factura WHERE UUID_FACTURA=? FOR UPDATE',[$case['UUID_STUDENT_INVOICE']]);
        if(!self::isKey($header[0]['IDEMPOTENCY_KEY']??null))return null;
        $docs=self::documents($db,compact('id','idpag'));
        self::need(count($docs)<=100);
        $match=null;
        foreach($docs as $invoice){
            if($invoice===($case['UUID_ENTITY_INVOICE']??null))continue;
            $proof=self::proof($db,$invoice);
            if(!$proof||$proof['actor']!==$actor||isset($proof['batch']))continue;
            $quote=$proof['quote'];
            if($quote['id']!==$id||$quote['idpag']!==$idpag)continue;
            if($proof['paid_cents']+array_sum($quote['prior']??[])!==$quote['student_cents'])continue;
            self::need($match===null&&$quote['student_cents']===DecimalAmount::cents($case['STUDENT_AMOUNT']));
            $match=['origin'=>$proof['origin'],'request_id'=>$proof['request'],'student_cents'=>$proof['paid_cents']];
        }
        return $match;
    }

    public static function assertPaid(PDO $db,string $invoice,int $id,int $idpag,string $amount):void
    {
        if(!$db->inTransaction()){
            (new TransactionRunner($db))->run(static fn(PDO $tx)=>self::assertPaid($tx,$invoice,$id,$idpag,$amount));
            return;
        }
        (new \Prisma\Sif\Repository\EnrollmentPaymentFlowLockRepository())->lockInscription($db,$id);
        $b=self::proof($db,$invoice);
        self::need($b!==null&&$b['quote']['id']===$id&&$b['quote']['idpag']===$idpag&&$b['quote']['student_cents']===DecimalAmount::cents($amount));
        $case=self::cases()->findByInscriptionAndIdpag($db,$id,$idpag,true);
        self::need($case!==null&&$case['UUID_STUDENT_INVOICE']===$invoice
            &&DecimalAmount::cents($case['ENTITY_AMOUNT'])===$b['quote']['entity_cents']);
        $docs=array_values(array_diff(self::documents($db,$b['quote']),[$case['UUID_ENTITY_INVOICE']??'']));
        [$paid,$prior]=self::ledger($db,$b['quote'],$docs,true);
        self::need($paid===DecimalAmount::cents($amount)&&count($docs)===count($prior)&&isset($prior[$invoice])
            &&self::rows($db,'SELECT UUID_MOVEMENT FROM enrollment_fund_movement WHERE ID_INSC_ORIGEN=? LIMIT 1 FOR UPDATE',[$id])===[]);
    }
}
