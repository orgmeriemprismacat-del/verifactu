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
        $paid=self::cents($p['paid_before']??null);
        self::need(self::id($i['ID']??null)===$id&&self::id($i['IDPAG']??null)===$idpag
            &&self::id($p['idpag']??null)===$idpag&&self::cents($p['amount']??null)===$amount
            &&$paid>=0&&$amount>0&&$amount<=$contract-$paid
            &&self::cents($i['A_PAGAR']??null)===$contract&&is_array($snapshot['confirmed_billing']??null));
        foreach(['ANY','MES','CURS'] as $k)self::need(is_scalar($i[$k]??null)&&(string)$i[$k]!=='');
        return ['id'=>$id,'idpag'=>$idpag,'amount_cents'=>$amount,'contract_cents'=>$contract,
            'invoice_uuid'=>$p['before_payment_invoice_uuid'],'edition'=>(string)$i['ANY'].':'.(string)$i['MES'].':'.(string)$i['CURS']]
            +($paid>0?['paid_before_cents'=>$paid]:[]);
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
        $r=$rows[0];$paid=self::paidBefore($scope);$target=$paid+$scope['amount_cents'];
        self::need(self::id($r['ID'])===$scope['id']&&self::id($r['IDPAG'])===$scope['idpag']
            &&in_array($r['TIPUS_INSC'],[null,'','I'],true)&&in_array($r['state'],['0','1','M'],true)
            &&in_array((string)$r['DATA_BAIXA'],['','0000-00-00','0000-00-00 00:00:00'],true)
            &&self::cents($r['A_PAGAR'])===$scope['contract_cents']&&in_array(self::cents($r['PAGAMENT']),[$paid,$target],true)
            &&(self::cents($r['PAGAMENT'])===0?in_array($r['paid_date'],[null,''],true):($scope['contract_cents']!==self::cents($r['PAGAMENT'])||($r['state']!=='M'&&is_string($r['paid_date'])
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
        
        if(RedsysCustodyEnrollmentPriorScope::needed($db,$scope)){
            $proof=RedsysCustodyEnrollmentPriorScope::read($db,$scope+['payment_uuid'=>$old['payments']['charge']],null,$snapshot['confirmed_billing']);
            return $scope+['schema'=>'FAC044_CUSTODY_ENROLLMENT_ACCOUNT_V1','invoice_hash'=>$proof['invoice_hash'],
                'intent_uuid'=>$intent['UUID_INTENT'],'intent_sha256'=>hash('sha256',$intent['SNAPSHOT_JSON']),
                'line_id'=>$proof['line_id'],'payment_uuid'=>$old['payments']['charge'],'amount'=>$intent['EXPECTED_AMOUNT'],'web'=>$baseline,
                'prior_sha256'=>$proof['prior_sha256'],'prior_scope_schema'=>$proof['schema']];
        }
        $rels=self::rows($db,'SELECT SOURCE_TYPE,SOURCE_ID,RELATION_TYPE,IDPAG,DS_ORDER FROM fact_rels WHERE UUID_FACTURA=? FOR UPDATE',[$invoice]);
        self::need(count($rels)===1&&$rels[0]['SOURCE_TYPE']==='INSCRIPCIO'&&(string)$rels[0]['SOURCE_ID']===(string)$id
            &&$rels[0]['RELATION_TYPE']==='ORIGIN'&&(string)$rels[0]['IDPAG']===(string)$idpag&&$rels[0]['DS_ORDER']===null);
        $lines=self::rows($db,'SELECT ID,TOTAL,DESC_IMPORT,SOURCE_TYPE,SOURCE_ID FROM factura_linia WHERE UUID_FACTURA=? ORDER BY ORDRE FOR UPDATE',[$invoice]);
        $line=self::productLine($lines,$id,$scope['contract_cents']);
        foreach([
            ['SELECT 1 FROM factura_rectificacio WHERE UUID_FACTURA_RECTIFICADA=? LIMIT 1 FOR UPDATE',[$invoice]],
            ["SELECT 1 FROM fact_rels WHERE SOURCE_TYPE='INSCRIPCIO' AND SOURCE_ID=? AND UUID_FACTURA<>? LIMIT 1 FOR UPDATE",[$id,$invoice]],
        ] as [$sql,$args])self::need(self::rows($db,$sql,$args)===[]);
        $returns=null;
        $prior=self::priorDigest($db,$scope+['line_id'=>$line,'payment_uuid'=>$old['payments']['charge']],null,$returns);
        $guard=new CourseBeforePaymentCollectionGuard();
        self::need($guard->resolve($db,$id,$scope['contract_cents'],self::paidBefore($scope),$scope['amount_cents'],$snapshot['confirmed_billing'],$returns)===$invoice);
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
            'line_id'=>$line,'payment_uuid'=>$old['payments']['charge'],'amount'=>$intent['EXPECTED_AMOUNT'],'web'=>$baseline]
            +($prior!==null?['prior_sha256'=>$prior]:[]);
    }

    /** Same explicit discount-line shape as the native prior-invoice guard.
     * Always allocate to the unique commercial product; never to a discount. */
    public static function productLine(array $lines,int $id,int $contract):int
    {
        self::need(count($lines)>=1&&count($lines)<=21&&$contract>0);
        $line=null;$total=0;
        foreach($lines as $r){
            $raw=$r['TOTAL']??null;
            self::need(is_string($raw)&&preg_match('/^-?(?:0|[1-9][0-9]{0,9})\.[0-9]{2}$/D',$raw)===1);
            $value=\Prisma\Sif\Domain\DecimalAmount::cents($raw);
            $type=trim((string)($r['SOURCE_TYPE']??''));
            $source=trim((string)($r['SOURCE_ID']??''));
            if($type==='INSCRIPCIO'&&$source===(string)$id){
                self::need($line===null&&$value>0);
                $line=self::id($r['ID']);
            }else{
                self::need($type===''&&$source===''&&$value<0&&self::cents($r['DESC_IMPORT']??null)===-$value);
            }
            $total+=$value;
        }
        self::need($line!==null&&$total===$contract);
        return $line;
    }

    /** Absent field preserves the original zero-baseline signed contract. */
    public static function paidBefore(array $scope):int
    {
        $paid=$scope['paid_before_cents']??0;
        self::need(is_int($paid)&&$paid>=0);
        return $paid;
    }

    /** Explicit preexisting ordinary CHARGE graph, with one direct allocation
     * and unconsumed, canonically attributed physical roots per receipt on the same enrollment and frozen F1.
     * Do not turn another receipt, credit, unproved historical lot or net-zero history
     * into an inferred starting balance. The new custody receipt is excluded
     * only at its explicitly verified post-effect identities. */
    private static function priorDigest(PDO $db,array $scope,?string $newRoot,?RedsysCustodyReturnedPriorGraph &$returns=null):?string
    {
        self::need($db->inTransaction());
        $id=$scope['id'];$invoice=$scope['invoice_uuid'];$line=$scope['line_id'];$idpag=$scope['idpag'];
        $payment=$scope['payment_uuid'];$expected=self::paidBefore($scope);
        if ($expected===0) {
            self::need(self::rows($db,'SELECT 1 FROM payment_allocation WHERE UUID_FACTURA=? AND UUID_PAYMENT<>? LIMIT 1 FOR UPDATE',[$invoice,$payment])===[]
                &&self::rows($db,'SELECT 1 FROM payment_transaction WHERE IDPAG=? LIMIT 1 FOR UPDATE',[$idpag])===[]
                &&self::rows($db,'SELECT 1 FROM enrollment_fund_movement WHERE
                    (UUID_FACTURA=? OR ID_INSC_DESTI=? OR ID_INSC_ORIGEN=?) AND UUID_MOVEMENT<>? LIMIT 1 FOR UPDATE',[$invoice,$id,$id,$newRoot??''])===[]);
            return null;
        }
        $moves=self::rows($db,"SELECT UUID_MOVEMENT,UUID_PAYMENT,UUID_FACTURA,ID_FACTURA_LINIA,
            ID_INSC_ORIGEN,ID_INSC_DESTI,MOVEMENT_TYPE,IMPORT,CURRENCY,UUID_CREDIT,REVERSES_UUID_MOVEMENT,
            SOURCE_UUID_FACTURA,DESTINATION_UUID_FACTURA FROM enrollment_fund_movement
            WHERE (UUID_FACTURA=? OR ID_INSC_ORIGEN=? OR ID_INSC_DESTI=?) AND UUID_MOVEMENT<>?
            ORDER BY UUID_MOVEMENT LIMIT 257 FOR UPDATE",[$invoice,$id,$id,$newRoot??'']);
        $allocs=self::rows($db,'SELECT UUID_PAYMENT,IMPORT_ASSIGNAT,TIPUS_ASSIGNACIO FROM payment_allocation
            WHERE UUID_FACTURA=? AND UUID_PAYMENT<>? ORDER BY UUID_PAYMENT,ID LIMIT 257 FOR UPDATE',[$invoice,$payment]);
        $receipts=self::rows($db,'SELECT UUID_PAYMENT FROM payment_transaction WHERE IDPAG=? AND UUID_PAYMENT<>?
            ORDER BY UUID_PAYMENT LIMIT 257 FOR UPDATE',[$idpag,$payment]);
        self::need(count($moves)<=256&&count($allocs)<=256&&count($receipts)<=256);
        if(in_array('REFUND_EXIT',array_column($moves,'MOVEMENT_TYPE'),true)){
            $proof=RedsysCustodyReturnedPriorGraph::read($db,$scope,$newRoot);
            $returns=$proof;
            return $proof->digest();
        }
        $groups=[];$byPay=[];$sum=0;
        foreach($moves as $m){
            $uuid=$m['UUID_PAYMENT'];$root=$m['UUID_MOVEMENT'];$n=self::cents($m['IMPORT']);
            self::need(CourseReceiptOwnershipJournal::uuid($uuid)&&CourseReceiptOwnershipJournal::uuid($root)
                &&$uuid!==$payment&&!isset($groups[$uuid][$root])&&$n>0&&$n<=$expected-$sum
                &&$m['MOVEMENT_TYPE']==='EXTERNAL_ALLOCATION'
                &&(($m['UUID_FACTURA']===null&&$m['ID_FACTURA_LINIA']===null)
                    ||($m['UUID_FACTURA']===$invoice&&(int)$m['ID_FACTURA_LINIA']===$line))
                &&(int)$m['ID_INSC_DESTI']===$id&&$m['ID_INSC_ORIGEN']===null&&$m['UUID_CREDIT']===null
                &&$m['REVERSES_UUID_MOVEMENT']===null&&$m['SOURCE_UUID_FACTURA']===null
                &&$m['DESTINATION_UUID_FACTURA']===null&&$m['CURRENCY']==='EUR');
            self::need(self::rows($db,'SELECT UUID_MOVEMENT FROM enrollment_fund_movement_provenance WHERE
                UUID_SOURCE_MOVEMENT=? OR UUID_MOVEMENT=? LIMIT 1 FOR UPDATE',[$root,$root])===[]);
            self::need(self::rows($db,'SELECT UUID_MOVEMENT FROM enrollment_fund_movement WHERE REVERSES_UUID_MOVEMENT=? LIMIT 1 FOR UPDATE',[$root])===[]);
            $groups[$uuid][$root]=$m;$sum+=$n;
        }
        foreach($groups as $uuid=>$group){
            ksort($group,SORT_STRING);
            $n=array_sum(array_map(static fn(array $m):int=>self::cents($m['IMPORT']),$group));
            $r=self::rows($db,'SELECT UUID_PAYMENT,IDPAG,TIPUS_MOVIMENT,ESTAT,IMPORT,PAYLOAD_HASH
                FROM payment_transaction WHERE UUID_PAYMENT=? FOR UPDATE',[$uuid]);
            self::need(count($r)===1&&(int)$r[0]['IDPAG']===$idpag&&$r[0]['TIPUS_MOVIMENT']==='CHARGE'
                &&$r[0]['ESTAT']==='CONFIRMED'&&self::cents($r[0]['IMPORT'])===$n);
            $assign=self::rows($db,'SELECT UUID_FACTURA,IMPORT_ASSIGNAT,TIPUS_ASSIGNACIO FROM payment_allocation
                WHERE UUID_PAYMENT=? LIMIT 2 FOR UPDATE',[$uuid]);
            self::need(count($assign)===1&&$assign[0]['UUID_FACTURA']===$invoice
                &&self::cents($assign[0]['IMPORT_ASSIGNAT'])===$n
                &&in_array($assign[0]['TIPUS_ASSIGNACIO'],['INVOICE_PAYMENT','INSTALLMENT_PAYMENT'],true));
            $raw=self::rows($db,'SELECT UUID_MOVEMENT FROM enrollment_fund_movement WHERE UUID_PAYMENT=? ORDER BY UUID_MOVEMENT LIMIT 257 FOR UPDATE',[$uuid]);
            self::need(array_column($raw,'UUID_MOVEMENT')===array_keys($group));
            $canonical=(new PaymentFundAttributionIntegrityGuard())->assertCompleteCharge($db,$uuid);
            self::need($canonical['invoice_count']===1&&$canonical['lot_count']===count($group));
            $m=reset($group);
            if(count($group)===1&&$m['UUID_FACTURA']===$invoice){
                // Byte-for-byte compatibility with the previous single-root proof.
                $byPay[$uuid]=['movement'=>$m,'receipt'=>$r[0],'assignment'=>$assign[0]];
            }else{
                $logical=(new \Prisma\Sif\Repository\EnrollmentFundMovementRepository(new \Prisma\Sif\Domain\UuidGenerator()))
                    ->findLogicalExternalAllocationsForPayment($db,$uuid,true);
                $projection=self::priorLogicalGraph($group,$logical,$uuid,$invoice,$line,$id);
                $byPay[$uuid]=['movements'=>$group,'logical'=>$projection,'receipt'=>$r[0],'assignment'=>$assign[0]];
            }
        }
        ksort($byPay,SORT_STRING);
        self::need($sum===$expected&&array_keys($byPay)===array_column($receipts,'UUID_PAYMENT')
            &&array_keys($byPay)===array_column($allocs,'UUID_PAYMENT'));
        return $expected===0?null:hash('sha256',json_encode($byPay,JSON_THROW_ON_ERROR));
    }

    /** Validate exact physical-to-logical attribution. Synthetic split
     * lots and consumption remain outside this single-invoice owner. */
    public static function priorLogicalGraph(array $raw,array $logical,string $payment,string $invoice,int $line,int $id):array
    {
        $out=[];
        foreach($logical as $m){
            $root=$m['UUID_MOVEMENT']??null;
            self::need(is_string($root)&&isset($raw[$root])&&!isset($out[$root])
                &&$m['UUID_PAYMENT']===$payment&&$m['UUID_FACTURA']===$invoice&&(int)$m['ID_FACTURA_LINIA']===$line
                &&(int)$m['ID_INSC_DESTI']===$id&&$m['MOVEMENT_TYPE']==='EXTERNAL_ALLOCATION'&&$m['CURRENCY']==='EUR'
                &&self::cents($m['IMPORT'])===self::cents($raw[$root]['IMPORT']));
            $out[$root]=$m;
        }
        ksort($out,SORT_STRING);ksort($raw,SORT_STRING);
        self::need($out!==[]&&array_keys($out)===array_keys($raw));
        return $out;
    }

    public static function assertPrior(PDO $db,array $account,string $root):void
    {
        if(RedsysCustodyEnrollmentPriorScope::supported($account['prior_scope_schema']??null)){
            $proof=RedsysCustodyEnrollmentPriorScope::read($db,$account,$root);
            self::need($proof['schema']===$account['prior_scope_schema']&&$proof['prior_sha256']===$account['prior_sha256']&&$proof['line_id']===$account['line_id']
                &&$proof['invoice_hash']===$account['invoice_hash']);
            return;
        }
        self::need(!array_key_exists('prior_scope_schema',$account));
        self::need(self::priorDigest($db,$account,$root)===($account['prior_sha256']??null));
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
            &&($e['account']['web']['paid_cents']??null)===self::paidBefore($e['account'])&&self::verify($db,$order,$e));
        self::need((int)self::rows($db,'SELECT IS_USED_LOCK(?)=CONNECTION_ID() AS owned',
            ['sif:redsys:order:'.substr(hash('sha256',$order),0,40)])[0]['owned']===1);
        [$intent,,$scope]=self::intent($db,$order,true);
        $a=$e['account'];
        foreach($scope as $k=>$v)self::need(($a[$k]??null)===$v);
        self::need($a['intent_uuid']===$intent['UUID_INTENT']&&$a['intent_sha256']===hash('sha256',$intent['SNAPSHOT_JSON']));
        $f=(new InvoiceDocumentSnapshotRepository())->loadFrozen($db,$a['invoice_uuid']);
        self::need($a['invoice_hash']===$f['record']['hash']);
        self::need(self::rows($db,'SELECT 1 FROM factura_rectificacio WHERE UUID_FACTURA_RECTIFICADA=? LIMIT 1 FOR UPDATE',[$a['invoice_uuid']])===[]);
        self::assertPrior($db,$a,$e['root_uuid']);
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
            &&$plan['rows']===[['enrollment_id'=>$scope['id'],'idpag'=>$scope['idpag'],'before_cents'=>self::paidBefore($scope),'after_cents'=>self::paidBefore($scope)+$scope['amount_cents']]];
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
        if($current['paid_cents']===self::paidBefore($a)){ksort($current);ksort($before);self::need($current===$before);return;}
        self::need($current['paid_cents']===self::paidBefore($a)+$a['amount_cents']);
        $full=$current['paid_cents']===$a['contract_cents'];
        self::need($current['state']===($full&&$before['state']==='M'?'1':$before['state']));
        Uc002WebPaymentDatePostcondition::assert($before['paid_date'],$current['paid_date'],$full,$date);
    }

    public static function verifyFinal(PDO $db,string $order,array $event):bool
    {
        if(!self::verify($db,$order,$event))return false;
        $a=$event['account'];$before=$a['web']['paid_cents']??null;
        if($before===self::paidBefore($a)+$a['amount_cents'])return !array_key_exists('projection_operation',$event);
        if($before!==self::paidBefore($a))return false;
        $plan=TransitionalEnrollmentPaymentProjection::plan('CUSTODY_CHARGE',[
            ['movement_uuid'=>$event['root_uuid'],'origin'=>null,'destination'=>$a['id'],'cents'=>$a['amount_cents']]],
            [$a['id']=>['idpag'=>$a['idpag'],'before_cents'=>self::paidBefore($a)]],RedsysUnallocatedReceiptOwner::identity($order)['case_id']);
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
        $paid=self::paidBefore($a);
        self::need(is_int($a['amount_cents']??null)&&$a['amount_cents']>0
            &&is_int($a['contract_cents']??null)&&$a['amount_cents']<=$a['contract_cents']-$paid
            &&in_array($a['web']['paid_cents']??null,[$paid,$paid+$a['amount_cents']],true)
            &&($paid>0?CourseReceiptOwnershipJournal::sha($a['prior_sha256']??null):!array_key_exists('prior_sha256',$a)));
        if(($d['assignment_sha256']??null)!==self::accountDigest($a)||($d['invoice_uuid']??null)!==($a['invoice_uuid']??null)
            ||($d['uuid_payment']??null)!==($a['payment_uuid']??null)||self::cents($a['amount']??null)!==$d['bank_balance_cents'])return false;
        return RedsysCustodyBalance::verify($db,$order,$event['previous'],false,
            ['UUID_FACTURA'=>$a['invoice_uuid'],'IMPORT_ASSIGNAT'=>$a['amount'],'TIPUS_ASSIGNACIO'=>'INVOICE_PAYMENT'],
            ['UUID_MOVEMENT'=>$event['root_uuid'],'UUID_FACTURA'=>$a['invoice_uuid'],'ID_FACTURA_LINIA'=>(string)$a['line_id'],
                'ID_INSC_DESTI'=>(string)$a['id'],'IMPORT'=>$a['amount']]);
    }
}
