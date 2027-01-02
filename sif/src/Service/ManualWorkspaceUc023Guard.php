<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\PaymentRepository;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Domain\PaymentStatusCalculator;

/** Exact first ordinary course, DEV only, bound to the workspace observation.
 * No writes to WEB. The shared FLOW/projection locks precede fiscal evidence.
 * Legacy direct writers must be excluded before release: cross-DB re-reads
 * are not a distributed transaction. */
final class ManualWorkspaceUc023Guard
{
    public function __construct(private readonly PDO $web,private readonly array $scope,
        private readonly array $collection,private readonly string $operation,
        private readonly ?Uc023ManualCommercialSnapshotProducer $producer=null) {}

    public function assertWeb():void
    {
        if(!SensitiveDiscountPaymentFence::transitionalProjectionFenceEnabled()
            ||$this->web->inTransaction()||$this->web->query('SELECT DATABASE()')->fetchColumn()!==ManualLinkedRuntime::schema('web'))
            throw SifException::unavailable('UC023 transitional WEB target/fence unavailable');
        $rows=self::rows($this->web,
            'SELECT ID,IDPAG,TIPUS_INSC,`INSC CURS` AS ESTAT,CAST(A_PAGAR AS CHAR) AS NET,
                    CAST(PAGAMENT AS CHAR) AS PAID,FACTURA_RELACIONADA
               FROM inscripcions WHERE IDPAG=? AND (`INSC CURS` IS NULL OR `INSC CURS` NOT IN (\'C\',\'X\') OR PAGAMENT IS NULL OR PAGAMENT<>0 OR COALESCE(TRIM(FACTURA_RELACIONADA),\'\') NOT IN (\'\',\'0\')) LIMIT 2',[$this->scope['idpag']]);
        $r=$rows[0]??[];
        if(count($rows)!==1||(string)($r['ID']??'')!==(string)$this->scope['member_ids'][0]
            ||($r['TIPUS_INSC']??null)!=='I'||!in_array((string)($r['ESTAT']??''),['0','1','M'],true)
            ||ManualLinkedSettlementPolicy::cents($r['NET']??null)!==ManualLinkedSettlementPolicy::cents($this->scope['net'])
            ||ManualLinkedSettlementPolicy::cents($r['PAID']??null)!==0
            ||!in_array(trim((string)($r['FACTURA_RELACIONADA']??'')),['','0'],true))
            throw SifException::conflict('UC023 WEB purchase changed or already has legacy coverage');
    }

    /** Invoked by the canonical atomic owner BEFORE approval/evidence locks. */
    public function beforeIssue(PDO $db,array $frozenScope,array $receipt,bool $staging=false):void
    {
        if(!$db->inTransaction()||($frozenScope['uuid_operation']??null)!==$this->operation
            ||($frozenScope['inscription_id']??null)!==$this->scope['member_ids'][0]
            ||($frozenScope['idpag']??null)!==$this->scope['idpag']
            ||($frozenScope['contract_total']??null)!==$this->scope['net']
            ||($receipt['reference']??null)!==$this->collection['reference']
            ||($receipt['amount']??null)!==$this->collection['amount']
            ||($receipt['bank']??null)!==$this->collection['bank']
            ||($receipt['movement_date']??null)!==$this->collection['date'])
            throw SifException::conflict('UC023 workspace command changed');
        $id=$this->scope['member_ids'][0];$idpag=$this->scope['idpag'];
        (new TransitionalEnrollmentPaymentProjection())->assertNoPending($db,[$id]);
        TransitionalProjectionIngress::assertNoForeignOwner($db,$id);
        $this->assertWeb();
        if($this->producer?->isHistorical()!==true&&($this->producer?->pendingSet()??[])===[])Uc023ManualCommercialSnapshotProducer::assertNoIntent($db,$id,$idpag,true);
        $this->producer?->assertSourceUnchanged($db,$this->web);
        // Lock ALL existing fiscal/monetary origins, even orphaned legacy
        // line relations and unallocated receipts. First installment only.
        foreach([
            ["SELECT UUID_FACTURA FROM fact_rels WHERE (SOURCE_TYPE IN ('INSCRIPCIO','ENROLLMENT','CURS','COURSE') AND SOURCE_ID=?) OR IDPAG=? LIMIT 1 FOR UPDATE",[(string)$id,$idpag]],
            ["SELECT UUID_FACTURA FROM factura_linia WHERE SOURCE_TYPE IN ('INSCRIPCIO','ENROLLMENT','CURS','COURSE') AND SOURCE_ID=? LIMIT 1 FOR UPDATE",[(string)$id]],
            ["SELECT UUID_FACTURA FROM invoice_before_payment_coverage WHERE SOURCE_TYPE='INSCRIPCIO' AND SOURCE_ID=? LIMIT 1 FOR UPDATE",[(string)$id]],
            ["SELECT UUID_FACTURA FROM commercial_course_invoice_coverage WHERE SOURCE_TYPE='CURS' AND SOURCE_ID=? LIMIT 1 FOR UPDATE",[(string)$id]],
            ["SELECT UUID_PAYMENT FROM payment_transaction WHERE IDPAG=? LIMIT 1 FOR UPDATE",[$idpag]],
            ["SELECT UUID_PAYMENT FROM enrollment_fund_movement WHERE ID_INSC_ORIGEN=? OR ID_INSC_DESTI=? LIMIT 1 FOR UPDATE",[$id,$id]]
        ] as [$sql,$args])if(self::rows($db,$sql,$args)!==[])
            throw SifException::conflict('UC023 first receipt has existing economic history');
        if(($this->producer?->pendingSet()??[])!==[]){
            // The producer has just revalidated the complete, locked set.
            // Only the distinct manual operation may be staged/consumed.
            $ops=self::rows($db,'SELECT UUID_OPERATION,UUID_FACTURA,UUID_PAYMENT,UUID_INTENT FROM commercial_operation
                WHERE UUID_OPERATION=? LIMIT 2 FOR UPDATE',[$this->operation]);
            if($staging&&$this->producer->needsInsert()&&$ops===[]){
                // No transfer event yet; original orders remain untouched.
            }elseif(count($ops)!==1||!in_array($ops[0]['UUID_FACTURA']??null,[null,''],true)
                ||!in_array($ops[0]['UUID_PAYMENT']??null,[null,''],true)
                ||!in_array($ops[0]['UUID_INTENT']??null,[null,''],true)){
                throw SifException::conflict('UC023 independent transfer event already consumed or missing');
            }
        }else{
            $ops=self::rows($db,"SELECT UUID_OPERATION,UUID_FACTURA,UUID_PAYMENT,UUID_INTENT FROM commercial_operation
                WHERE (SOURCE_TYPE='CURS_PAYMENT' AND SOURCE_ID LIKE CONCAT('ID_INSC:',?,'|IDPAG:%'))
                   OR (SOURCE_TYPE='CURS' AND SOURCE_ID=?) LIMIT 2 FOR UPDATE",[(string)$id,(string)$id]);
            if(!($staging&&$this->producer?->needsInsert()===true&&$ops===[])
                &&(count($ops)!==1||($ops[0]['UUID_OPERATION']??null)!==$this->operation))
                throw SifException::conflict('UC023 ambiguous commercial origin');
            foreach(['UUID_FACTURA','UUID_PAYMENT'] as $field)
                if(!in_array($ops[0][$field]??null,[null,''],true))
                    throw SifException::conflict('UC023 existing invoice or payment requires reconciliation');
            if((($ops[0]['UUID_INTENT']??null)?:null)!==($this->producer?->pendingIntent()))
                throw SifException::conflict('UC023 existing TPV identity differs from verified pending intent');
        }
        $repo=new PaymentRepository(new UuidGenerator(),new PaymentStatusCalculator());
        foreach(['reference','ds_order','provider_ref'] as $alias)
            if($repo->findByExternalReceipt($db,[$alias=>$this->collection['reference']],true)!==null)
                throw SifException::conflict('UC023 receipt identity already registered');
        if(preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/Di',$this->collection['reference'])
            &&self::rows($db,'SELECT UUID_PAYMENT FROM payment_transaction WHERE UUID_PAYMENT=? FOR UPDATE',[$this->collection['reference']])!==[])
            throw SifException::conflict('UC023 receipt identity already registered');
    }

    public function assertFrozenOperation(array $row):void
    {
        if($this->producer===null)throw SifException::conflict('UC023 new commercial source needs its original workspace guard');
        $this->producer->assertPersisted($row);
    }

    public function effectiveFrozenOperation(array $row):array
    {
        return $this->producer?->effectivePersisted($row)??$row;
    }

    public function beforeCommit(PDO $db):void
    {
        if(!$db->inTransaction())throw SifException::conflict('UC023 transaction lost');
        TransitionalProjectionIngress::assertNoForeignOwner($db,$this->scope['member_ids'][0]);
        $this->assertWeb();
        $this->producer?->assertSourceUnchanged($db,$this->web);
    }

    private static function rows(PDO $db,string $sql,array $args):array
    {
        $s=$db->prepare($sql);
        if(!$s||!$s->execute($args))throw SifException::unavailable('UC023 economic scope unavailable');
        try{return $s->fetchAll(PDO::FETCH_ASSOC);}
        finally{$s->closeCursor();}
    }
}
