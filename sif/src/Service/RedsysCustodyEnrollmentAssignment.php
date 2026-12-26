<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Repository\InvoiceDocumentSnapshotRepository;

/** Apply the exact bank balance of an original custody receipt (including
 * signed irrevocable prior returns) to the original ordinary enrollment and
 * its existing before-payment invoice. WEB zero is recovered through the
 * shared PREPARE/ACK, not by an independent unjournaled write. */
final class RedsysCustodyEnrollmentAssignment
{
    private function __construct(private PDO $db,private PDO $web,private string $order,
        private array $previous,private array $signed,private array $account) {}

    private static function need(bool $ok):void
    {if(!$ok)throw new \DomainException('FAC044 enrollment custody requires reconciliation');}

    private static function rows(PDO $db,string $sql,array $args):array
    {
        $q=$db->prepare($sql);
        if(!$q||!$q->execute($args))throw new \RuntimeException('FAC044 enrollment authority unavailable');
        return $q->fetchAll(PDO::FETCH_ASSOC);
    }

    private static function id(mixed $v):int
    {
        self::need((is_int($v)||is_string($v))&&preg_match('/^[1-9][0-9]{0,9}$/D',(string)$v)===1&&(int)$v<=2147483647);
        return (int)$v;
    }

    private static function cents(mixed $v):int
    {
        self::need(is_string($v)&&preg_match('/^(?:0|[1-9][0-9]{0,9})\.[0-9]{2}$/D',$v)===1);
        return (int)str_replace('.','',$v);
    }

    public static function assertAssignment(array $old,array $signed):void
    {
        $gross=$old['amount_cents']??null;$balance=$old['bank_balance_cents']??null;
        $decision=$signed['decision']??null;
        self::need(is_int($gross)&&is_int($balance)&&$gross>0&&$balance>0&&$balance<=$gross
            &&($signed['amount_cents']??null)===$gross&&($signed['bank_balance_cents']??null)===$balance
            &&($signed['receipt_sha256']??null)===($old['receipt_sha256']??null)
            &&CourseReceiptOwnershipJournal::uuid($signed['uuid_payment']??null)
            &&($old['payments']['charge']??null)===$signed['uuid_payment']);
        if($decision==='CUSTODY_ASSIGN_ENROLLMENT_INVOICE'){
            self::need($gross===$balance&&($old['return_cents']??null)===0&&($old['returns']??null)===[]);
        }else{
            self::need($decision==='CUSTODY_ASSIGN_ENROLLMENT_REMAINDER'&&$balance<$gross
                &&($old['return_cents']??null)===$gross-$balance&&($signed['return_cents']??null)===$gross-$balance
                &&($signed['returns_sha256']??null)===RedsysCustodyGiftAssignment::returnsDigest($old));
        }
    }

    public static function scope(array $intent,array $snapshot):array
    {
        $i=$snapshot['inscription']??null;$p=$snapshot['payment']??null;
        self::need(is_array($i)&&is_array($p)&&($intent['SOURCE_TYPE']??null)==='CURS'
            &&($intent['CURRENCY']??null)==='EUR'&&CourseReceiptOwnershipJournal::uuid($intent['UUID_INTENT']??null)
            &&CourseReceiptOwnershipJournal::uuid($p['before_payment_invoice_uuid']??null));
        $id=self::id($intent['SOURCE_ID']??null);$idpag=self::id($intent['IDPAG']??null);
        $amount=self::cents($intent['EXPECTED_AMOUNT']??null);
        $contract=self::cents($p['contract_total']??$i['A_PAGAR']??null);
        self::need(self::id($i['ID']??null)===$id&&self::id($i['IDPAG']??null)===$idpag
            &&self::id($p['idpag']??null)===$idpag&&self::cents($p['amount']??null)===$amount
            &&self::cents($p['paid_before']??null)===0&&$amount>0&&$amount<=$contract
            &&self::cents($i['A_PAGAR']??null)===$contract&&is_array($snapshot['confirmed_billing']??null));
        foreach(['ANY','MES','CURS'] as $k)self::need(is_scalar($i[$k]??null)&&(string)$i[$k]!=='');
        return ['id'=>$id,'idpag'=>$idpag,'amount_cents'=>$amount,'contract_cents'=>$contract,
            'invoice_uuid'=>$p['before_payment_invoice_uuid'],'edition'=>(string)$i['ANY'].':'.(string)$i['MES'].':'.(string)$i['CURS']];
    }

    public static function accountDigest(array $a):string
    {
        $w=$a['web']??null;
        self::need(is_array($w)&&count($w)===3&&array_key_exists('paid_date',$w));
        $a['web']=['paid_cents'=>$w['paid_cents']??null,'state'=>$w['state']??null,'paid_date'=>$w['paid_date']];
        return RedsysCustodyGiftAssignment::digest($a);
    }

    private static function intent(PDO $db,string $order,bool $lock):array
    {
        $rows=self::rows($db,'SELECT UUID_INTENT,SOURCE_TYPE,SOURCE_ID,IDPAG,EXPECTED_AMOUNT,CURRENCY,SNAPSHOT_JSON
            FROM redsys_payment_intent WHERE BINARY DS_ORDER=BINARY ? LIMIT 2'.($lock?' FOR UPDATE':''),[$order]);
        self::need(count($rows)===1);
        $snapshot=json_decode($rows[0]['SNAPSHOT_JSON'],true,32,JSON_THROW_ON_ERROR);
        return [$rows[0],$snapshot,self::scope($rows[0],$snapshot)];
    }

    private static function webBaseline(PDO $web,array $scope):array
    {
        self::need($web->inTransaction());
        $rows=self::rows($web,'SELECT ID,IDPAG,TIPUS_INSC,A_PAGAR,PAGAMENT,DATA_BAIXA,`INSC CURS` AS state,`DATA PAG` AS paid_date,`ANY`,MES,CURS
            FROM inscripcions WHERE IDPAG=? ORDER BY ID LIMIT 2 FOR UPDATE',[$scope['idpag']]);
        self::need(count($rows)===1);
        $r=$rows[0];
        self::need(self::id($r['ID'])===$scope['id']&&self::id($r['IDPAG'])===$scope['idpag']
            &&in_array($r['TIPUS_INSC'],[null,'','I'],true)&&in_array($r['state'],['0','1','M'],true)
            &&in_array((string)$r['DATA_BAIXA'],['','0000-00-00','0000-00-00 00:00:00'],true)
            &&self::cents($r['A_PAGAR'])===$scope['contract_cents']&&in_array(self::cents($r['PAGAMENT']),[0,$scope['amount_cents']],true)
            &&(self::cents($r['PAGAMENT'])===0?in_array($r['paid_date'],[null,''],true):($scope['contract_cents']!==$scope['amount_cents']||($r['state']!=='M'&&is_string($r['paid_date'])
                &&preg_match('/^\d{4}-\d{2}-\d{2}/D',$r['paid_date'])===1&&!str_starts_with($r['paid_date'],'0000-'))))
            &&$scope['edition']===(string)$r['ANY'].':'.(string)$r['MES'].':'.(string)$r['CURS']);
        return ['paid_cents'=>self::cents($r['PAGAMENT']),'state'=>$r['state'],'paid_date'=>$r['paid_date']];
    }

    private static function account(PDO $db,PDO $web,string $order,array $old):array
    {
        [$intent,$snapshot,$scope]=self::intent($db,$order,true);
        self::need(ManualLinkedRuntime::fenceEnabled()&&$db!==$web);
        CourseReceiptOwnershipJournal::assertEvidenceWebConnection($web);
        foreach ([
            [$db,TransitionalProjectionIngress::lockName($scope['id'])],
            [$db,\Prisma\Sif\Repository\EditionCancellationManifestRepository::editionLock($scope['edition'])],
            [$web,CrossChannelEnrollmentLease::names([$scope['id']])[0]],
        ] as [$session,$name]) {
            $r=self::rows($session,'SELECT IS_USED_LOCK(?)=CONNECTION_ID() AS owned',[$name]);
            self::need(count($r)===1&&(int)$r[0]['owned']===1);
        }
        (new TransitionalEnrollmentPaymentProjection())->assertNoPending($db,[$scope['id']]);
        $baseline=self::webBaseline($web,$scope);
        $invoice=$scope['invoice_uuid'];$id=$scope['id'];$idpag=$scope['idpag'];
        self::need($old['bank_balance_cents']===$scope['amount_cents']);
        $guard=new CourseBeforePaymentCollectionGuard();
        self::need($guard->resolve($db,$id,$scope['contract_cents'],0,$scope['amount_cents'],$snapshot['confirmed_billing'])===$invoice);
        $rels=self::rows($db,'SELECT SOURCE_TYPE,SOURCE_ID,RELATION_TYPE,IDPAG,DS_ORDER FROM fact_rels WHERE UUID_FACTURA=? FOR UPDATE',[$invoice]);
        self::need(count($rels)===1&&$rels[0]['SOURCE_TYPE']==='INSCRIPCIO'&&(string)$rels[0]['SOURCE_ID']===(string)$id
            &&$rels[0]['RELATION_TYPE']==='ORIGIN'&&(string)$rels[0]['IDPAG']===(string)$idpag&&$rels[0]['DS_ORDER']===null);
        $lines=self::rows($db,'SELECT ID,TOTAL,SOURCE_TYPE,SOURCE_ID FROM factura_linia WHERE UUID_FACTURA=? FOR UPDATE',[$invoice]);
        self::need(count($lines)===1&&$lines[0]['SOURCE_TYPE']==='INSCRIPCIO'&&(string)$lines[0]['SOURCE_ID']===(string)$id
            &&self::cents($lines[0]['TOTAL'])===$scope['contract_cents']);
        $line=self::id($lines[0]['ID']);
        foreach([
            ['SELECT 1 FROM factura_rectificacio WHERE UUID_FACTURA_RECTIFICADA=? LIMIT 1 FOR UPDATE',[$invoice]],
            ['SELECT 1 FROM payment_allocation WHERE UUID_FACTURA=? LIMIT 1 FOR UPDATE',[$invoice]],
            ['SELECT 1 FROM payment_transaction WHERE IDPAG=? LIMIT 1 FOR UPDATE',[$idpag]],
            ['SELECT 1 FROM enrollment_fund_movement WHERE UUID_FACTURA=? OR ID_INSC_DESTI=? OR ID_INSC_ORIGEN=? LIMIT 1 FOR UPDATE',[$invoice,$id,$id]],
            ["SELECT 1 FROM fact_rels WHERE SOURCE_TYPE='INSCRIPCIO' AND SOURCE_ID=? AND UUID_FACTURA<>? LIMIT 1 FOR UPDATE",[$id,$invoice]],
        ] as [$sql,$args])self::need(self::rows($db,$sql,$args)===[]);
        InvoicePaymentReservationGuard::assertAvailable($db,$invoice);
        $frozen=(new InvoiceDocumentSnapshotRepository())->loadFrozen($db,$invoice);
        $fr=$frozen['payload']['relations']??null;
        self::need(is_array($fr)&&count($fr)===1&&is_array($fr[0]));
        $fr=array_change_key_case($fr[0],CASE_UPPER);
        self::need(($fr['SOURCE_TYPE']??null)==='INSCRIPCIO'&&(string)($fr['SOURCE_ID']??'')===(string)$id
            &&($fr['RELATION_TYPE']??null)==='ORIGIN'&&(string)($fr['IDPAG']??'')===(string)$idpag
            &&($fr['DS_ORDER']??null)===null&&self::cents($frozen['payload']['totals']['total']??null)===$scope['contract_cents']);
        return $scope+['schema'=>'FAC044_CUSTODY_ENROLLMENT_ACCOUNT_V1','invoice_hash'=>$frozen['record']['hash'],
            'intent_uuid'=>$intent['UUID_INTENT'],'intent_sha256'=>hash('sha256',$intent['SNAPSHOT_JSON']),
            'line_id'=>$line,'payment_uuid'=>$old['payments']['charge'],'amount'=>$intent['EXPECTED_AMOUNT'],'web'=>$baseline];
    }

    /** Initial attribution under both locks; any WEB effect is recovered
     * only after its immutable PREPARE has committed with the original root. */
    public static function run(PDO $db,PDO $web,string $order,bool $apply):array
    {
        self::need(RedsysUnallocatedReceiptOwner::enabled()&&ManualLinkedRuntime::fenceEnabled());
        RedsysUnallocatedReceiptOwner::identity($order);
        $lock=RedsysOrderCriticalSection::acquire($db,$order);
        try {
            [,$snapshot,$scope]=self::intent($db,$order,false);
            return CourseCancellationIngressFence::withIdpag($db,$web,$scope['idpag'],
                static function()use($db,$web,$order,$scope,$apply):array {
                    $pending=self::pendingProjection($db,$order);
                    if($pending!==null){
                        if(!$apply)return ['status'=>'ENROLLMENT_PROJECTION_PENDING','case_id'=>$pending['case_id']];
                        return self::recoverProjection($db,$web,$order,$scope,$pending);
                    }
                    $result=TransitionalProjectionIngress::runOrdinaryScope($db,$web,[$scope['id']],
                        static function(callable $checkpoint)use($db,$web,$order,$scope,$apply):array {
                            self::need($web->beginTransaction()&&$db->beginTransaction());
                            (new TransitionalEnrollmentPaymentProjection())->assertNoPending($db,[$scope['id']]);
                            [,, $locked]=self::intent($db,$order,true);self::need($locked===$scope);
                            $result=(new PendingRefundCases($db))->applyCustodyEnrollment($web,$order,$apply);
                            $checkpoint();
                            if($apply)self::need($db->commit());else self::need($db->rollBack());
                            self::need($web->rollBack());
                            return $result;
                        });
                    if($apply&&$result['status']==='ENROLLMENT_PROJECTION_PENDING'){
                        $pending=self::pendingProjection($db,$order);
                        self::need($pending!==null);
                        return self::recoverProjection($db,$web,$order,$scope,$pending);
                    }
                    return $result;
                },[['inscription'=>$snapshot['inscription']]]);
        } finally {RedsysOrderCriticalSection::release($db,$lock);}
    }

    public static function prepare(PDO $db,PDO $web,string $order,array $old,bool $apply):array|self
    {
        $ctx=RedsysCustodyBalance::existingContext($db,$order);
        self::need($ctx!==null&&$ctx['journal']===$old&&RedsysCustodyBalance::verify($db,$order,$old)
            &&$old['bank_balance_cents']>0);
        $a=self::account($db,$web,$order,$old);
        $digest=self::accountDigest($a);
        if(!$apply)return $a+['assignment_sha256'=>$digest,'custody_fingerprint'=>$ctx['fingerprint']];
        $signed=RedsysReceiptDisposition::published($order,$ctx['fingerprint']);
        self::need(is_array($signed));self::assertAssignment($old,$signed);
        self::need($signed['invoice_uuid']===$a['invoice_uuid']&&hash_equals($signed['assignment_sha256'],$digest));
        return new self($db,$web,$order,$old,$signed,$a);
    }

    public function command(PDO $db):array
    {
        self::need($db===$this->db&&RedsysCustodyBalance::verify($db,$this->order,$this->previous)
            &&self::account($db,$this->web,$this->order,$this->previous)===$this->account);
        return $this->account;
    }

    public function order():string {return $this->order;}

    public function event(string $root):array
    {
        self::need(CourseReceiptOwnershipJournal::uuid($root));
        return ['schema'=>'FAC044_CUSTODY_ENROLLMENT_ASSIGNMENT_V1','ds_order'=>$this->order,'previous'=>$this->previous,
            'account'=>$this->account,'disposition'=>$this->signed,'root_uuid'=>$root];
    }

    public static function audit(string $order):array
    {
        return ['request_id'=>'FAC044|CUSTODY|'.$order,'source_environment'=>'DEV','source_channel'=>'PAY',
            'actor_type'=>'SYSTEM','actor_id'=>RedsysUnallocatedReceiptOwner::ACTOR,'reason_code'=>'CUSTODY_ENROLLMENT'];
    }

    /** The shared journal is bound to the exact case event, not to an arbitrary
     * positive ledger root. Only the original order owner can recover it. */
    public static function projectionProof(PDO $db,string $case):array
    {
        self::need($db->inTransaction());
        $r=self::rows($db,"SELECT c.case_id,c.state,c.requested_cents,c.authorized_cents,c.confirmed_cents,c.reserved_cents,
            e.allocation_json FROM pending_refund_case c JOIN pending_refund_event e ON e.case_id=c.case_id AND e.version=c.version
            WHERE c.case_id=? AND c.state='FISCAL_REVIEW' AND e.action_name='custody_enrollment_projection_pending' LIMIT 2 FOR UPDATE",[$case]);
        self::need(count($r)===1&&(int)$r[0]['requested_cents']===0&&(int)$r[0]['authorized_cents']===0
            &&(int)$r[0]['confirmed_cents']===0&&(int)$r[0]['reserved_cents']===0);
        $e=json_decode($r[0]['allocation_json'],true,32,JSON_THROW_ON_ERROR);
        $order=$e['ds_order']??'';
        self::need(is_string($order)&&RedsysUnallocatedReceiptOwner::identity($order)['case_id']===$case
            &&($e['account']['web']['paid_cents']??null)===0&&self::verify($db,$order,$e));
        self::need((int)self::rows($db,'SELECT IS_USED_LOCK(?)=CONNECTION_ID() AS owned',
            ['sif:redsys:order:'.substr(hash('sha256',$order),0,40)])[0]['owned']===1);
        [$intent,,$scope]=self::intent($db,$order,true);
        $a=$e['account'];
        foreach($scope as $k=>$v)self::need(($a[$k]??null)===$v);
        self::need($a['intent_uuid']===$intent['UUID_INTENT']&&$a['intent_sha256']===hash('sha256',$intent['SNAPSHOT_JSON']));
        $f=(new InvoiceDocumentSnapshotRepository())->loadFrozen($db,$a['invoice_uuid']);
        self::need($a['invoice_hash']===$f['record']['hash']);
        self::need(self::rows($db,'SELECT 1 FROM factura_rectificacio WHERE UUID_FACTURA_RECTIFICADA=? LIMIT 1 FOR UPDATE',[$a['invoice_uuid']])===[]);
        return ['case_id'=>$case,'event'=>$e];
    }

    private static function pendingProjection(PDO $db,string $order):?array
    {
        $case=RedsysUnallocatedReceiptOwner::identity($order)['case_id'];
        $r=self::rows($db,"SELECT e.allocation_json FROM pending_refund_case c
            JOIN pending_refund_event e ON e.case_id=c.case_id AND e.version=c.version
            WHERE c.case_id=? AND c.state='FISCAL_REVIEW' AND e.action_name='custody_enrollment_projection_pending' LIMIT 2",[$case]);
        if($r===[])return null;
        self::need(count($r)===1);
        $e=json_decode($r[0]['allocation_json'],true,32,JSON_THROW_ON_ERROR);
        return ['case_id'=>$case,'operation'=>hash('sha256',json_encode(['CUSTODY_CHARGE',[$e['root_uuid']]],JSON_THROW_ON_ERROR))];
    }

    private static function recoveryLease(PDO $db,PDO $web,array $scope,string $order):bool
    {
        foreach([[$db,'sif:redsys:order:'.substr(hash('sha256',$order),0,40)],[$db,\Prisma\Sif\Repository\EditionCancellationManifestRepository::editionLock($scope['edition'])],
            [$web,CrossChannelEnrollmentLease::names([$scope['id']])[0]]] as [$session,$name]){
            if((int)self::rows($session,'SELECT IS_USED_LOCK(?)=CONNECTION_ID() AS owned',[$name])[0]['owned']!==1)return false;
        }
        return ManualLinkedRuntime::fenceEnabled()&&RedsysUnallocatedReceiptOwner::enabled();
    }

    private static function recoverProjection(PDO $db,PDO $web,string $order,array $scope,array $pending):array
    {
        $projector=new TransitionalEnrollmentPaymentProjection();
        $lease=static fn(PDO $sif,PDO $w,array $plan):bool=>self::recoveryLease($sif,$w,$scope,$order)
            &&($plan['custody_case_id']??null)===$pending['case_id']
            &&$plan['rows']===[['enrollment_id'=>$scope['id'],'idpag'=>$scope['idpag'],'before_cents'=>0,'after_cents'=>$scope['amount_cents']]];
        $recover=$projector->recover($db,$web,$pending['operation'],self::audit($order),$lease,null,$lease);
        self::need(($recover['status']??null)==='ACKNOWLEDGED');
        // A crash after ACK but before closing the case is safe: never book again.
        self::need($db->beginTransaction());
        try{
            (new PendingRefundCases($db))->ackCustodyEnrollment($order,$pending['operation']);
            self::need($db->commit());
        }finally{if($db->inTransaction())$db->rollBack();}
        return ['status'=>'DISPOSITION_LINKED','case_id'=>$pending['case_id']];
    }

    /** Validate locked WEB old or exact target state, including lifecycle,
     * contract, date and edition. The ACK retry cannot infer a new baseline. */
    public static function assertRecoveryWeb(PDO $web,array $proof,array $plan):void
    {
        $a=$proof['event']['account'];$before=$a['web'];
        CourseReceiptOwnershipJournal::assertEvidenceWebConnection($web);
        $current=self::webBaseline($web,$a);
        $date=$proof['event']['previous']['capture_date'];
        if($current['paid_cents']===0){ksort($current);ksort($before);self::need($current===$before);return;}
        self::need($current['paid_cents']===$a['amount_cents']);
        $full=$a['amount_cents']===$a['contract_cents'];
        self::need($current['state']===($full&&$before['state']==='M'?'1':$before['state']));
        Uc002WebPaymentDatePostcondition::assert($before['paid_date'],$current['paid_date'],$full,$date);
    }

    public static function verifyFinal(PDO $db,string $order,array $event):bool
    {
        if(!self::verify($db,$order,$event))return false;
        $a=$event['account'];$before=$a['web']['paid_cents']??null;
        if($before===$a['amount_cents'])return !array_key_exists('projection_operation',$event);
        if($before!==0)return false;
        $plan=TransitionalEnrollmentPaymentProjection::plan('CUSTODY_CHARGE',[
            ['movement_uuid'=>$event['root_uuid'],'origin'=>null,'destination'=>$a['id'],'cents'=>$a['amount_cents']]],
            [$a['id']=>['idpag'=>$a['idpag'],'before_cents'=>0]],RedsysUnallocatedReceiptOwner::identity($order)['case_id']);
        if(($event['projection_operation']??null)!==$plan['operation'])return false;
        $journal=(new TransitionalEnrollmentPaymentProjection())->load($db,$plan['operation']);
        return $journal!==null&&$journal['acknowledged']===true&&$journal['plan']===$plan;
    }

    public static function verify(PDO $db,string $order,array $event):bool
    {
        if(($event['schema']??null)!=='FAC044_CUSTODY_ENROLLMENT_ASSIGNMENT_V1'||($event['ds_order']??null)!==$order
            ||!is_array($event['account']??null)||!is_array($event['previous']??null)||!is_array($event['disposition']??null)
            ||!CourseReceiptOwnershipJournal::uuid($event['root_uuid']??null))return false;
        $a=$event['account'];$d=$event['disposition'];self::assertAssignment($event['previous'],$d);
        if(($d['assignment_sha256']??null)!==self::accountDigest($a)||($d['invoice_uuid']??null)!==($a['invoice_uuid']??null)
            ||($d['uuid_payment']??null)!==($a['payment_uuid']??null)||self::cents($a['amount']??null)!==$d['bank_balance_cents'])return false;
        return RedsysCustodyBalance::verify($db,$order,$event['previous'],false,
            ['UUID_FACTURA'=>$a['invoice_uuid'],'IMPORT_ASSIGNAT'=>$a['amount'],'TIPUS_ASSIGNACIO'=>'INVOICE_PAYMENT'],
            ['UUID_MOVEMENT'=>$event['root_uuid'],'UUID_FACTURA'=>$a['invoice_uuid'],'ID_FACTURA_LINIA'=>(string)$a['line_id'],
                'ID_INSC_DESTI'=>(string)$a['id'],'IMPORT'=>$a['amount']]);
    }
}
