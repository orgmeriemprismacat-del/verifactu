<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Domain\CreditCompensationReceiptIdentity;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\InvoiceDocumentSnapshotRepository;
use Prisma\Sif\Repository\SifAuditEventRepository;
use Prisma\Sif\Repository\UsocFinancingCaseRepository;

/** UC086 independent fiscal targets. A line allocation is NOT an enrollment lot.
 * Proof is append-only, committed with the payment and the credit debit. */
final class IndependentInvoiceCompensationOwner
{
    private const RESOURCE='INDEPENDENT_COMPENSATION';
    private const ACTION='INDEPENDENT_COMPENSATION_APPLIED';
    private static ?array $active=null;

    private static function need(bool $ok):void
    {
        if(!$ok)throw SifException::conflict('Independent compensation requires exact fiscal and economic ownership');
    }
    private static function cents(mixed $v):int{return Uc004MultilineEconomicPlan::cents($v);}
    private static function signed(mixed $v):int
    {
        return is_string($v)&&str_starts_with($v,'-')?-self::cents(substr($v,1)):self::cents($v);
    }
    private static function norm(mixed $v):string{return strtoupper((string)preg_replace('/[\s.\-]/u','',(string)$v));}
    private static function rows(PDO $db,string $sql,array $args):array{return InvoicePaymentLinkService::rows($db,$sql,$args);}
    private static function hash(array $v):string{return (new PayloadIdempotencyValidator())->calculateHash($v);}

    /** Discovery before acquiring FLOW locks. Caller selection is not evidence. */
    public static function candidate(PDO $db,string $uuid,array $input,bool $nativeSource):?array
    {
        if(!UsocEntityRefundOwner::selected()&&!isset($input['target_invoice_line_id']))return null;
        $entity=UsocEntityInvoiceLinkScope::discover($db,$uuid);
        $rel=self::rows($db,"SELECT SOURCE_ID FROM fact_rels WHERE UUID_FACTURA=? AND RELATION_TYPE='USOC_ENTITY'",[$uuid]);
        if($entity!==null||$rel!==[]){
            self::need($entity!==null&&count($rel)===1&&(int)$rel[0]['SOURCE_ID']===(int)$entity['ID_INSC']);
            return ['kind'=>'USOC_ENTITY','ids'=>[(int)$entity['ID_INSC']],'case'=>$entity];
        }
        if(!isset($input['target_invoice_line_id'])&&(!$nativeSource||isset($input['target_enrollment_id'])))return null;
        $lines=self::rows($db,'SELECT SOURCE_TYPE,SOURCE_ID,TOTAL FROM factura_linia WHERE UUID_FACTURA=? ORDER BY ORDRE',[$uuid]);
        $free=false;$ids=[];
        foreach($lines as $l){
            if(in_array($l['SOURCE_TYPE'],[null,'','FREE'],true)&&$l['SOURCE_ID']===null&&self::signed($l['TOTAL'])>0)$free=true;
            if($l['SOURCE_TYPE']==='INSCRIPCIO')$ids[]=(int)$l['SOURCE_ID'];
        }
        if(!$free&&!isset($input['target_invoice_line_id']))return null;
        $ids=array_values(array_unique($ids));sort($ids,SORT_NUMERIC);
        return ['kind'=>'FREE_LINE','ids'=>$ids,'case'=>null];
    }

    /** Compare every materialized line with its immutable ordinal and amount.
     * Unknown lines/discount ownership and orphan commercial anchors are not
     * derived from an invoice header or from the payer's NIF. */
    public static function topology(PDO $db,string $uuid):array
    {
        $invoice=InvoicePaymentLinkService::one($db,'SELECT * FROM factura WHERE UUID_FACTURA=? FOR UPDATE',[$uuid]);
        self::need(is_array($invoice)&&$invoice['TIPUS_FACTURA']==='F1'&&$invoice['TIPUS_SERIE']==='A');
        $f=(new InvoiceDocumentSnapshotRepository())->loadFrozen($db,$uuid);
        $lines=self::rows($db,'SELECT ID,ORDRE,SOURCE_TYPE,SOURCE_ID,TOTAL FROM factura_linia WHERE UUID_FACTURA=? ORDER BY ORDRE FOR UPDATE',[$uuid]);
        $signed=$f['payload']['lines']??null;
        $nif=self::norm($f['payload']['billing']['nif']??'');
        self::need($nif!==''&&$nif===self::norm($invoice['BILLING_NIF_CIF'])&&is_array($signed)&&count($signed)===count($lines)&&count($lines)>0&&count($lines)<=200);
        $indexed=[];$sum=0;
        foreach($lines as $i=>$l){
            $s=$signed[$i];$n=self::signed($l['TOTAL']);
            self::need((int)$l['ORDRE']===$i+1&&($s['source_type']??null)===$l['SOURCE_TYPE']
                &&(string)($s['source_id']??'')===(string)($l['SOURCE_ID']??'')&&self::signed($s['total']??null)===$n);
            $indexed[(int)$l['ID']]=['source'=>$l['SOURCE_TYPE'],'id'=>$l['SOURCE_ID']===null?null:(int)$l['SOURCE_ID'],'cents'=>$n];
            $sum+=$n;
        }
        self::need($sum>0&&$sum===self::cents($invoice['TOTAL'])&&$sum===self::cents($f['payload']['totals']['total']??null));
        return ['uuid'=>$uuid,'hash'=>$f['record']['hash'],'nif'=>$nif,'total'=>$sum,'lines'=>$indexed,'invoice'=>$invoice,'frozen'=>$f['payload']];
    }

    private static function target(PDO $db,array $top,string $kind,?int $line,?string $caseId):array
    {
        $uuid=$top['uuid'];$lines=$top['lines'];$rels=self::rows($db,'SELECT SOURCE_TYPE,SOURCE_ID,IDPAG,RELATION_TYPE,VISIBLE_ALUMNE FROM fact_rels WHERE UUID_FACTURA=? FOR UPDATE',[$uuid]);
        $signed=$top['frozen']['relations']??null;
        self::need(is_array($signed));
        if($kind==='USOC_ENTITY'){
            $case=(new UsocFinancingCaseRepository(new UuidGenerator()))->findByEntityInvoice($db,$uuid,true);
            self::need($case!==null&&$case['UUID_CASE']===$caseId&&count($lines)===1&&count($rels)===1&&count($signed)===1
                &&UsocEntityInvoiceLinkScope::matchesRelation($rels[0],(int)$case['ID_INSC'],(int)$case['IDPAG'])
                &&UsocEntityInvoiceLinkScope::matchesRelation(array_change_key_case($signed[0],CASE_UPPER),(int)$case['ID_INSC'],(int)$case['IDPAG'])
                &&self::cents($case['ENTITY_AMOUNT'])===$top['total']);
            $only=array_key_first($lines);
            self::need(($line===null||$line===$only)&&$lines[$only]['source']==='INSCRIPCIO'&&$lines[$only]['id']===(int)$case['ID_INSC']);
            return ['kind'=>$kind,'line'=>$only,'case'=>$caseId,'due'=>$top['total']];
        }
        self::need($kind==='FREE_LINE'&&$caseId===null);
        $free=[];$members=[];
        foreach($lines as $id=>$l){
            if(in_array($l['source'],[null,'','FREE'],true)&&$l['id']===null&&$l['cents']>0)$free[$id]=$l;
            elseif($l['source']==='INSCRIPCIO'&&$l['id']>0)$members[$l['id']]=true;
            else self::need(false);
        }
        // A linked specialist or a free discount with unknown recipient needs
        // its own signed allocation contract, not an inferred pro-rata split.
        self::need(self::rows($db,'SELECT l.UUID_LINE FROM operation_line_invoice_link l JOIN factura_linia f ON f.ID=l.FACTURA_LINE_ID WHERE f.UUID_FACTURA=? FOR UPDATE',[$uuid])===[]);
        foreach(array_merge($rels,array_map(static fn($r)=>array_change_key_case($r,CASE_UPPER),$signed)) as $r)
            self::need($r['SOURCE_TYPE']==='INSCRIPCIO'&&$r['RELATION_TYPE']==='ORIGIN'&&isset($members[(int)$r['SOURCE_ID']]));
        if($line===null&&count($free)===1)$line=array_key_first($free);
        self::need($line!==null&&isset($free[$line]));
        return ['kind'=>$kind,'line'=>$line,'case'=>null,'due'=>$free[$line]['cents']];
    }

    /** Read previously committed line proof. Does not recurse through the
     * funding credit: the monetary lineage reader verifies its backing once. */
    public static function verifyApplication(PDO $db,array $p,array $credit,array $alloc):?array
    {
        $pay=$p['UUID_PAYMENT'];
        $events=self::rows($db,"SELECT CHANGESET_JSON,AFTER_HASH FROM sif_audit_event WHERE RESOURCE_TYPE=? AND RESOURCE_ID=? AND ACTION=? AND RESULT='SUCCEEDED' FOR UPDATE",[self::RESOURCE,$pay,self::ACTION]);
        if($events===[])return self::historical($db,$p,$credit,$alloc);
        self::need(count($events)===1&&count($alloc)===1);
        $data=json_decode($events[0]['CHANGESET_JSON'],true,32,JSON_THROW_ON_ERROR);
        $record=$data['application']??null;
        self::need(($data['version']??null)===1&&is_array($record)&&hash_equals((string)$events[0]['AFTER_HASH'],self::hash($record))
            &&($record['payment']??null)===$pay&&($record['credit']??null)===$credit['UUID_CREDIT']
            &&is_array($record['receipts']??null)
            &&($record['owner']??null)===Uc004MultilineCreditOwner::approvedCreditOwner($db,$credit,$record['receipts'])
            &&is_string($record['owner']??null)
            &&($p['TIPUS_MOVIMENT']??null)==='COMPENSATION'&&$p['ESTAT']==='CONFIRMED'&&$p['METODE']==='COMPENSACIO'&&$p['IDPAG']===null
            &&CreditCompensationReceiptIdentity::matches($p,$credit['UUID_CREDIT'])
            &&($record['invoice']??null)===$alloc[0]['UUID_FACTURA']&&$alloc[0]['TIPUS_ASSIGNACIO']==='CREDIT_COMPENSATION'
            &&($record['cents']??null)===self::cents($p['IMPORT'])&&$record['cents']>0&&$record['cents']===self::cents($alloc[0]['IMPORT_ASSIGNAT']));
        $top=self::topology($db,$record['invoice']);
        $target=self::target($db,$top,$record['kind'],$record['line'],$record['case']);
        self::need($record['hash']===$top['hash']&&$top['nif']===self::norm($credit['HOLDER_NIF_CIF'])&&$record['cents']<=$target['due']
            &&($target['kind']!=='USOC_ENTITY'||$credit['HOLDER_TYPE']==='ENTITY')
            &&self::rows($db,'SELECT UUID_MOVEMENT FROM enrollment_fund_movement WHERE UUID_PAYMENT=? FOR UPDATE',[$pay])===[]);
        return $record;
    }

    /** Old UC086 terminal with no line proof: only a single immutable positive
     * independent F1 line has a unique historical attribution. No INSERT or
     * inference from a shared IDPAG. Multi-line historical receipts remain review. */
    private static function historical(PDO $db,array $p,array $credit,array $alloc):?array
    {
        if(!UsocEntityRefundOwner::selected()||!ManualLinkedRuntime::fenceEnabled())return null;
        if(count($alloc)!==1||($p['IDPAG']??null)!==null||!preg_match('/^UC029\|RIGHT\|([a-f0-9]{64})$/D',(string)($credit['IDEMPOTENCY_KEY']??''),$m))return null;
        $event=self::historicalAction($db,$p['UUID_PAYMENT']);
        if($event===null||$event['uuid_credit']!==$credit['UUID_CREDIT']||$event['uuid_factura']!==$alloc[0]['UUID_FACTURA'])return null;
        $case=InvoicePaymentLinkService::one($db,"SELECT CHANGESET_JSON FROM sif_audit_event WHERE RESOURCE_TYPE='CREDIT_CREATION_CASE' AND RESOURCE_ID=? AND ACTION='CREDIT_CREATION_COMPLETED' AND RESULT='SUCCEEDED' FOR UPDATE",[$m[1]]);
        if(!$case)return null;
        $receipts=json_decode($case['CHANGESET_JSON'],true,64,JSON_THROW_ON_ERROR)['case']['ownership_approval']['source_payment_uuids']??null;
        if(!is_array($receipts))return null;
        $owner=Uc004MultilineCreditOwner::approvedCreditOwner($db,$credit,$receipts);
        if($owner===null)return null;
        $top=self::topology($db,$event['uuid_factura']);
        if(count($top['lines'])!==1)return null;
        $entity=UsocEntityInvoiceLinkScope::discover($db,$top['uuid']);
        $kind=$entity===null?'FREE_LINE':'USOC_ENTITY';
        $target=self::target($db,$top,$kind,null,$entity['UUID_CASE']??null);
        $n=self::cents($p['IMPORT']);
        self::need($p['TIPUS_MOVIMENT']==='COMPENSATION'&&$p['ESTAT']==='CONFIRMED'&&$p['METODE']==='COMPENSACIO'
            &&CreditCompensationReceiptIdentity::matches($p,$credit['UUID_CREDIT'])
            &&$alloc[0]['TIPUS_ASSIGNACIO']==='CREDIT_COMPENSATION'&&$n>0&&$n<=$target['due']&&$n===self::cents($alloc[0]['IMPORT_ASSIGNAT'])
            &&$top['nif']===self::norm($credit['HOLDER_NIF_CIF'])&&($entity===null||$credit['HOLDER_TYPE']==='ENTITY')
            &&self::rows($db,'SELECT UUID_MOVEMENT FROM enrollment_fund_movement WHERE UUID_PAYMENT=? FOR UPDATE',[$p['UUID_PAYMENT']])===[]);
        sort($receipts,SORT_STRING);
        return ['payment'=>$p['UUID_PAYMENT'],'credit'=>$credit['UUID_CREDIT'],'invoice'=>$top['uuid'],'hash'=>$top['hash'],
            'kind'=>$kind,'case'=>$target['case'],'line'=>$target['line'],'owner'=>$owner,'cents'=>$n,'receipts'=>$receipts];
    }

    private static function historicalAction(PDO $db,string $pay):?array
    {
        $rows=self::rows($db,"SELECT ACTOR_ID,CHANGESET_JSON,PAYMENT_IDEMPOTENCY_KEY,REQUEST_ID,CORRELATION_ID FROM payment_action_event
            WHERE UUID_PAYMENT=? AND ACTION='LINK_COMPENSATION' AND RESULT='SUCCEEDED' AND IS_TERMINAL=1 AND ACTOR_TYPE='HUMAN' FOR UPDATE",[$pay]);
        if(count($rows)!==1||empty($rows[0]['ACTOR_ID']))return null;
        $event=json_decode($rows[0]['CHANGESET_JSON'],true,32,JSON_THROW_ON_ERROR);
        $payment=InvoicePaymentLinkService::one($db,'SELECT IDEMPOTENCY_KEY FROM payment_transaction WHERE UUID_PAYMENT=? FOR UPDATE',[$pay]);
        if(!$payment||$payment['IDEMPOTENCY_KEY']!==$rows[0]['PAYMENT_IDEMPOTENCY_KEY']
            ||($event['operation']??null)!=='CREDIT_COMPENSATION'||!is_string($event['uuid_credit']??null)||!is_string($event['uuid_factura']??null)
            ||!array_key_exists('target_enrollment_id',$event)||$event['target_enrollment_id']!==null||isset($event['target_invoice_line_id'])
            ||($event['_uc086']['version']??null)!==1||empty($event['_uc086']['request_event_uuid']))return null;
        $request=self::rows($db,"SELECT ACTOR_ID,REQUEST_ID,CORRELATION_ID,PAYMENT_IDEMPOTENCY_KEY FROM payment_action_event
            WHERE UUID_EVENT=? AND ACTION='LINK_COMPENSATION' AND RESULT='REQUESTED' AND IS_TERMINAL=0 AND ACTOR_TYPE='HUMAN' FOR UPDATE",
            [$event['_uc086']['request_event_uuid']]);
        if(count($request)!==1||$request[0]['ACTOR_ID']!==$rows[0]['ACTOR_ID']||$request[0]['REQUEST_ID']!==$rows[0]['REQUEST_ID']
            ||$request[0]['CORRELATION_ID']!==$rows[0]['CORRELATION_ID']||$request[0]['PAYMENT_IDEMPOTENCY_KEY']!==$rows[0]['PAYMENT_IDEMPOTENCY_KEY'])return null;
        return $event;
    }

    public static function prior(PDO $db,string $pay):array
    {
        $rows=self::rows($db,"SELECT CHANGESET_JSON FROM sif_audit_event WHERE RESOURCE_TYPE=? AND RESOURCE_ID=? AND ACTION=? AND RESULT='SUCCEEDED' FOR UPDATE",[self::RESOURCE,$pay,self::ACTION]);
        self::need(count($rows)<=1);
        $data=$rows===[]?null:json_decode($rows[0]['CHANGESET_JSON'],true,32,JSON_THROW_ON_ERROR);
        $creditId=$data['application']['credit']??null;
        if($rows===[])$creditId=self::historicalAction($db,$pay)['uuid_credit']??null;
        self::need(is_string($creditId));
        $credit=InvoicePaymentLinkService::one($db,'SELECT * FROM credit_balance WHERE UUID_CREDIT=? FOR UPDATE',[$creditId]);
        $p=InvoicePaymentLinkService::one($db,'SELECT * FROM payment_transaction WHERE UUID_PAYMENT=? FOR UPDATE',[$pay]);
        self::need($credit!==null&&$p!==null);
        $record=self::verifyApplication($db,$p,$credit,self::rows($db,'SELECT * FROM payment_allocation WHERE UUID_PAYMENT=? FOR UPDATE',[$pay]));
        self::need($record!==null);
        return $record;
    }

    public static function prepare(PDO $db,array $invoice,array $credit,array $payload,array $candidate,?PDO $web,bool $replay):array
    {
        self::need($db->inTransaction()&&UsocEntityRefundOwner::selected()&&ManualLinkedRuntime::fenceEnabled()
            &&!isset($payload['target_enrollment_id'])&&($payload['allocations'][0]['allocation_type']??null)==='CREDIT_COMPENSATION'
            &&in_array($credit['HOLDER_TYPE'],['PERSON','ENTITY'],true)&&!empty($credit['HOLDER_NIF_CIF']));
        TransitionalBusinessRuntime::assertDatabase($db,'sif');
        $uuid=$invoice['UUID_FACTURA'];$top=self::topology($db,$uuid);
        $case=$candidate['case'];$target=self::target($db,$top,$candidate['kind'],$payload['target_invoice_line_id']??null,$case['UUID_CASE']??null);
        self::need($top['nif']===self::norm($credit['HOLDER_NIF_CIF'])&&($case===null||$credit['HOLDER_TYPE']==='ENTITY'));
        $source=RefundRegistrationMonetaryLineage::inspectHistoricalCredit($db,$credit);
        $owner=Uc004MultilineCreditOwner::approvedCreditOwner($db,$credit,$source['original_receipts']);
        self::need($owner!==null);
        if($replay)return $target+['uuid'=>$uuid,'owner'=>$owner,'hash'=>$top['hash'],'pending'=>0,'entries'=>[],'receipts'=>$source['original_receipts']];
        self::need($invoice['ESTAT_FACTURA']==='ISSUED'&&self::rows($db,'SELECT UUID_FACTURA_RECTIFICADA FROM factura_rectificacio WHERE UUID_FACTURA_RECTIFICADA=? FOR UPDATE',[$uuid])===[]);
        InvoicePaymentReservationGuard::assertAvailable($db,$uuid);
        $nativeSource=Uc004MultilineCreditOwner::locked($db,(string)$credit['UUID_FACTURA_ORIGEN']);
        if($nativeSource!==null)Uc004MultilineWebProjection::assertSharedAcknowledged($db,$nativeSource);
        if($candidate['ids']!==[])(new TransitionalEnrollmentPaymentProjection())->assertNoPending($db,$candidate['ids']);
        $entries=[];$paid=0;
        if($case!==null){
            self::need($web!==null);
            TransitionalBusinessRuntime::assertDatabase($web,'web');
            $scope=UsocEntityInvoiceLinkScope::readLocked($db,$web,$uuid,$case);
            $paid=$target['due']-(int)$scope['pending_cents'];
            $entries=['scope'=>$scope,'receipts'=>self::rows($db,'SELECT p.UUID_PAYMENT,p.PAYLOAD_HASH,p.ESTAT,p.TIPUS_MOVIMENT,a.IMPORT_ASSIGNAT,a.TIPUS_ASSIGNACIO
                FROM payment_allocation a JOIN payment_transaction p ON p.UUID_PAYMENT=a.UUID_PAYMENT WHERE a.UUID_FACTURA=? ORDER BY a.ID FOR UPDATE',[$uuid])];
            foreach($entries['receipts'] as $entry)if($entry['TIPUS_MOVIMENT']==='COMPENSATION')
                $entries['proofs'][$entry['UUID_PAYMENT']]=self::prior($db,$entry['UUID_PAYMENT']);
        }else{
            foreach(self::rows($db,'SELECT p.*,a.IMPORT_ASSIGNAT,a.TIPUS_ASSIGNACIO,a.ID AS ALLOCATION_ID,
                (SELECT COUNT(*) FROM payment_allocation b WHERE b.UUID_PAYMENT=p.UUID_PAYMENT) AS ALLOCATION_COUNT
                FROM payment_allocation a JOIN payment_transaction p ON p.UUID_PAYMENT=a.UUID_PAYMENT WHERE a.UUID_FACTURA=? ORDER BY a.ID FOR UPDATE',[$uuid]) as $p){
                $n=self::cents($p['IMPORT_ASSIGNAT']);
                self::need($p['ESTAT']==='CONFIRMED'&&$n>0);
                $lots=self::rows($db,'SELECT * FROM enrollment_fund_movement WHERE UUID_PAYMENT=? ORDER BY ID FOR UPDATE',[$p['UUID_PAYMENT']]);
                if($lots!==[]){
                    // An already posted member receipt is not a free-line
                    // payment. Require the complete original fiscal graph.
                    $local=0;
                    foreach($lots as $lot){
                        self::need(in_array($p['TIPUS_MOVIMENT'],['CHARGE','COMPENSATION'],true));
                        $graph=RefundRegistrationMonetaryLineage::inspectExternalHistoricalRoot($db,$lot);
                        $p['member_proofs'][$lot['UUID_MOVEMENT']]=self::hash($graph);
                        if($lot['UUID_FACTURA']!==$uuid)continue;
                        $line=$top['lines'][(int)$lot['ID_FACTURA_LINIA']]??null;
                        self::need($line!==null&&$line['source']==='INSCRIPCIO'&&$line['id']===(int)$lot['ID_INSC_DESTI']
                            &&$line['cents']>0&&$lot['UUID_OPERATION']===null);
                        $local+=self::cents($lot['IMPORT']);
                    }
                    self::need($local===$n);
                }elseif($p['TIPUS_MOVIMENT']==='COMPENSATION'){
                    $proof=self::prior($db,$p['UUID_PAYMENT']);
                    self::need($proof['invoice']===$uuid&&$proof['kind']==='FREE_LINE'&&$proof['cents']===$n);
                    $p['independent_proof']=$proof;
                    if($proof['line']===$target['line'])$paid+=$n;
                }else{
                    // The single fully independent line is the only case
                    // where a header-level cash receipt proves line ownership.
                    self::need(count($top['lines'])===1&&$p['IDPAG']===null&&(int)$p['ALLOCATION_COUNT']===1
                        &&$n===self::cents($p['IMPORT'])&&$p['TIPUS_MOVIMENT']==='CHARGE'&&$p['TIPUS_ASSIGNACIO']==='INVOICE_PAYMENT'
                        &&self::rows($db,'SELECT UUID_MOVEMENT FROM enrollment_fund_movement WHERE UUID_PAYMENT=? FOR UPDATE',[$p['UUID_PAYMENT']])===[]);
                    $paid+=$n;
                }
                $entries[]=$p;
            }
        }
        $amount=self::cents($payload['amount']);$pending=$target['due']-$paid;
        self::need($amount>0&&$pending>=$amount);
        return $target+['uuid'=>$uuid,'owner'=>$owner,'hash'=>$top['hash'],'pending'=>$pending,'entries'=>$entries,'receipts'=>$source['original_receipts']];
    }

    public static function withApplication(PDO $db,array $scope,array $payload,array $credit,callable $persist):array
    {
        self::need(self::$active===null);self::$active=[$db,$scope['uuid'],$payload['idempotency_key']];
        try{
            $result=$persist();
            $pay=$result['uuid_payment'];$record=['payment'=>$pay,'credit'=>$credit['UUID_CREDIT'],'invoice'=>$scope['uuid'],
                'hash'=>$scope['hash'],'kind'=>$scope['kind'],'case'=>$scope['case'],'line'=>$scope['line'],'owner'=>$scope['owner'],'cents'=>self::cents($payload['amount']),'receipts'=>$scope['receipts']];
            if($result['idempotency_reused']){
                self::need(self::hash(self::prior($db,$pay))===self::hash($record));
            }else{
                (new SifAuditEventRepository())->append($db,['request_id'=>$pay,'correlation_id'=>$payload['correlation_id']??$pay,
                    'action'=>self::ACTION,'result'=>'SUCCEEDED','resource_type'=>self::RESOURCE,'resource_id'=>$pay,
                    'source_environment'=>TransitionalBusinessRuntime::auditEnvironment(),'source_channel'=>'INTRANET','actor_type'=>'SYSTEM',
                    'after_hash'=>self::hash($record),'changeset'=>['version'=>1,'application'=>$record]]);
                self::need(self::hash(self::prior($db,$pay))===self::hash($record));
                if($scope['kind']==='USOC_ENTITY'){
                    $cases=new UsocFinancingCaseRepository(new UuidGenerator());
                    $case=$cases->findByEntityInvoice($db,$scope['uuid'],true);
                    $result['usoc_case']=(new UsocCaseReconciler($cases))->reconcile($db,(int)$case['ID_INSC'],(int)$case['IDPAG']);
                }
            }
            return $result+['independent_target'=>['kind'=>$scope['kind'],'line'=>$scope['line'],'case'=>$scope['case']]];
        }finally{self::$active=null;}
    }

    /** Do not let a generic writer bypass the entity quota or explicit line owner. */
    public static function assertRoute(PDO $db,array $payload):void
    {
        if(Fac044UsocEntityTransfer::owns($db,$payload))return;
        // Direct repository writers also pass here, including external receipts
        // that bypass PaymentService. Only guard existing reassignments.
        UsocEntityRefundOwner::assertRoute($db,$payload,reassignedOnly:true);
        if(($payload['movement_type']??null)!=='COMPENSATION'||(!UsocEntityRefundOwner::selected()&&!isset($payload['target_invoice_line_id'])))return;
        foreach($payload['allocations']??[] as $a){
            $uuid=$a['uuid_factura'];
            if(isset($payload['target_invoice_line_id'])||UsocEntityInvoiceLinkScope::discover($db,$uuid)!==null
                ||self::rows($db,"SELECT SOURCE_ID FROM fact_rels WHERE UUID_FACTURA=? AND RELATION_TYPE='USOC_ENTITY'",[$uuid])!==[])
                self::need(self::$active===[$db,$uuid,$payload['idempotency_key']]&&count($payload['allocations'])===1);
        }
    }
}
