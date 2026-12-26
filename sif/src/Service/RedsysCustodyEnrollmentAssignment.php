<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Repository\InvoiceDocumentSnapshotRepository;

/** Apply an already captured, unreturned custody receipt to the exact
 * original ordinary enrollment and its existing before-payment invoice.
 * WEB must already reflect the accredited payment; never overwrite it here. */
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
        self::need(($old['return_cents']??null)===0&&($old['returns']??null)===[]
            &&is_int($old['amount_cents']??null)&&$old['amount_cents']>0
            &&($old['bank_balance_cents']??null)===$old['amount_cents']
            &&($signed['decision']??null)==='CUSTODY_ASSIGN_ENROLLMENT_INVOICE'
            &&($signed['amount_cents']??null)===$old['amount_cents']
            &&($signed['bank_balance_cents']??null)===$old['amount_cents']
            &&($signed['receipt_sha256']??null)===($old['receipt_sha256']??null)
            &&CourseReceiptOwnershipJournal::uuid($signed['uuid_payment']??null)
            &&($old['payments']['charge']??null)===$signed['uuid_payment']);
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
            &&self::cents($r['A_PAGAR'])===$scope['contract_cents']&&self::cents($r['PAGAMENT'])===$scope['amount_cents']
            &&($scope['contract_cents']!==$scope['amount_cents']||($r['state']!=='M'&&is_string($r['paid_date'])
                &&preg_match('/^\d{4}-\d{2}-\d{2}/D',$r['paid_date'])===1&&!str_starts_with($r['paid_date'],'0000-')))
            &&$scope['edition']===(string)$r['ANY'].':'.(string)$r['MES'].':'.(string)$r['CURS']);
        return ['paid_cents'=>$scope['amount_cents'],'state'=>$r['state'],'paid_date'=>$r['paid_date']];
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
        self::need($old['amount_cents']===$scope['amount_cents']&&$old['bank_balance_cents']===$scope['amount_cents']);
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

    /** All locks are acquired before opening the two transactions. The WEB
     * transaction is only a locking read and never commits a monetary change. */
    public static function run(PDO $db,PDO $web,string $order,bool $apply):array
    {
        self::need(RedsysUnallocatedReceiptOwner::enabled()&&ManualLinkedRuntime::fenceEnabled());
        RedsysUnallocatedReceiptOwner::identity($order);
        $lock=RedsysOrderCriticalSection::acquire($db,$order);
        try {
            [,$snapshot,$scope]=self::intent($db,$order,false);
            return CourseCancellationIngressFence::withIdpag($db,$web,$scope['idpag'],
                static function()use($db,$web,$order,$scope,$apply):array {
                    return TransitionalProjectionIngress::runOrdinaryScope($db,$web,[$scope['id']],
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
                },[['inscription'=>$snapshot['inscription']]]);
        } finally {RedsysOrderCriticalSection::release($db,$lock);}
    }

    public static function prepare(PDO $db,PDO $web,string $order,array $old,bool $apply):array|self
    {
        $ctx=RedsysCustodyBalance::existingContext($db,$order);
        self::need($ctx!==null&&$ctx['journal']===$old&&RedsysCustodyBalance::verify($db,$order,$old)
            &&$old['return_cents']===0&&$old['returns']===[]);
        $a=self::account($db,$web,$order,$old);
        $digest=RedsysCustodyGiftAssignment::digest($a);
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

    public function event(string $root):array
    {
        self::need(CourseReceiptOwnershipJournal::uuid($root));
        return ['schema'=>'FAC044_CUSTODY_ENROLLMENT_ASSIGNMENT_V1','ds_order'=>$this->order,'previous'=>$this->previous,
            'account'=>$this->account,'disposition'=>$this->signed,'root_uuid'=>$root];
    }

    public static function verify(PDO $db,string $order,array $event):bool
    {
        if(($event['schema']??null)!=='FAC044_CUSTODY_ENROLLMENT_ASSIGNMENT_V1'||($event['ds_order']??null)!==$order
            ||!is_array($event['account']??null)||!is_array($event['previous']??null)||!is_array($event['disposition']??null)
            ||!CourseReceiptOwnershipJournal::uuid($event['root_uuid']??null))return false;
        $a=$event['account'];$d=$event['disposition'];self::assertAssignment($event['previous'],$d);
        if(($d['assignment_sha256']??null)!==RedsysCustodyGiftAssignment::digest($a)||($d['invoice_uuid']??null)!==($a['invoice_uuid']??null)
            ||($d['uuid_payment']??null)!==($a['payment_uuid']??null)||self::cents($a['amount']??null)!==$d['amount_cents'])return false;
        return RedsysCustodyBalance::verify($db,$order,$event['previous'],false,
            ['UUID_FACTURA'=>$a['invoice_uuid'],'IMPORT_ASSIGNAT'=>$a['amount'],'TIPUS_ASSIGNACIO'=>'INVOICE_PAYMENT'],
            ['UUID_MOVEMENT'=>$event['root_uuid'],'UUID_FACTURA'=>$a['invoice_uuid'],'ID_FACTURA_LINIA'=>(string)$a['line_id'],
                'ID_INSC_DESTI'=>(string)$a['id'],'IMPORT'=>$a['amount']]);
    }
}
