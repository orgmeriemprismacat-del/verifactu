<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Domain\DecimalAmount;
use Prisma\Sif\Repository\InvoiceReadRepository;
use Prisma\Sif\Repository\FiscalCorrectionDecisionRepository;

/** Ordinary, single-root disposition using persisted receipts and native
 * fiscal documents. The authenticated FAC044 command is the decision;
 * the evidence below is NOT a personal ownership certificate. */
final class Fac044NativeDisposition
{
    private static function need(bool $ok):void
    {if(!$ok)throw new \DomainException('FAC044: revisa la reserva i la cobertura fiscal de les matrícules');}

    public static function receiptScope(mixed $scope,int $id):bool
    {
        return is_array($scope)&&Fac044OriginalTpvReturn::validScope($scope)
            &&!Fac044OriginalTpvReturn::selectedScope($scope)
            &&($scope['enrollment_id']??null)===$id&&is_array($scope['lots']??null)
            &&count($scope['lots'])===1;
    }

    private static function rows(PDO $db,string $sql,array $args):array
    {
        $q=$db->prepare($sql);
        self::need($q!==false&&$q->execute($args));
        return $q->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Source document must be exclusive and its real UC074 correction, if
     * any, must already have been executed. Never invent fiscal coverage. */
    public static function fiscal(PDO $db,array $scope):array
    {
        self::need($db->inTransaction()&&self::receiptScope($scope,$scope['enrollment_id']??0));
        return self::fiscalForEnrollment($db,$scope['uuid_factura'],$scope['enrollment_id']);
    }

    /** Fiscal scope only; callers independently validate physical money. */
    public static function fiscalForEnrollment(PDO $db,string $uuid,int $id):array
    {
        self::need($db->inTransaction()&&CourseReceiptOwnershipJournal::uuid($uuid)&&$id>0);
        $reader=new InvoiceReadRepository();
        $docs=self::rows($db,'SELECT * FROM factura WHERE UUID_FACTURA=? FOR UPDATE',[$uuid]);
        $doc=count($docs)===1?$docs[0]:null;
        self::need(is_array($doc)&&($doc['TIPUS_FACTURA']??null)==='F1'
            &&in_array($doc['ESTAT_FACTURA']??null,['ISSUED','RECTIFIED'],true)
            &&($doc['SOURCE_CHANNEL']??null)!=='MIGRACIO');
        $lines=self::rows($db,'SELECT SOURCE_TYPE,SOURCE_ID,TOTAL FROM factura_linia WHERE UUID_FACTURA=? ORDER BY ID LIMIT 2 FOR UPDATE',[$uuid]);
        self::need(count($lines)===1&&$lines[0]['SOURCE_TYPE']==='INSCRIPCIO'
            &&(string)$lines[0]['SOURCE_ID']===(string)$id
            &&DecimalAmount::cents($lines[0]['TOTAL'])===DecimalAmount::cents($doc['TOTAL']));
        $total=DecimalAmount::cents($doc['TOTAL']);$net=$total;$rect=null;
        $links=self::rows($db,'SELECT UUID_FACTURA_RECTIFICATIVA,MODE_RECTIFICACIO FROM factura_rectificacio WHERE UUID_FACTURA_RECTIFICADA=? LIMIT 2 FOR UPDATE',[$uuid]);
        self::need(count($links)<=1 && $total>0);
        if($links!==[]){
            self::need($links[0]['MODE_RECTIFICACIO']==='DIFERENCIES');
            $rect=$links[0]['UUID_FACTURA_RECTIFICATIVA'];
            $rects=self::rows($db,'SELECT * FROM factura WHERE UUID_FACTURA=? FOR UPDATE',[$rect]);
            $r=count($rects)===1?$rects[0]:null;
            self::need(is_array($r)&&($r['ESTAT_FACTURA']??null)==='ISSUED');
            $delta=DecimalAmount::cents($r['TOTAL']);self::need($delta<0&&-$delta<=$total);
            $events=self::rows($db,"SELECT UUID_EVENT FROM sif_audit_event WHERE ACTION='FISCAL_CORRECTION_CLASSIFIED'
                AND RESOURCE_TYPE='FACTURA' AND RESOURCE_ID=? AND RESULT IN ('SUCCEEDED','REUSED') ORDER BY ID DESC LIMIT 100",[$uuid]);
            $valid=[];$decisions=new FiscalCorrectionDecisionRepository();
            foreach($events as $event){
                $e=$event['UUID_EVENT'];$exec=$reader->findRectificationExecutionByDecisionEvent($db,$e);
                if(($exec['RESOURCE_ID']??null)!==$rect)continue;
                try{(new CancellationRectificationEvidenceGuard())->assertApproved($decisions->findApprovedByUuid($db,$e),$uuid,$r,'DIFERENCIES');$valid[]=$e;}
                catch(\Prisma\Sif\Exception\SifException){}
            }
            self::need(count($valid)===1);
            $net+=$delta;
        }else self::need($doc['ESTAT_FACTURA']==='ISSUED');
        return ['uuid'=>$uuid,'net_cents'=>$net,'total_cents'=>$total,'rectification'=>$rect,
            'billing_nif'=>(string)($doc['BILLING_NIF_CIF']??'')];
    }

    public static function snapshot(PDO $db,array $row,array $scope,array $fiscal):array
    {
        self::need(in_array($row['state']??null,['X','C'],true)&&self::receiptScope($scope,$row['enrollment_id']));
        $raw=(new TransitionalEnrollmentFundSnapshot())->read($db,$row['enrollment_id'],static fn()=>[
            'web_cents'=>$row['payment_cents'],'protected_cents'=>$fiscal['net_cents'],'verified_lots'=>[]]);
        $current=Fac044OriginalTpvReturn::candidateForSnapshot($db,$row['enrollment_id'],$raw);
        self::need($current!==null&&Fac044OriginalTpvReturn::sameScope($current,$scope));
        $raw['original_tpv_scope']=$current;
        self::need($raw['ledger_cents']===$row['payment_cents']&&Fac044OriginalTpvReturn::matches($raw,$current));
        return $raw;
    }

    /** No new monetary right is minted. Bind the release to the existing
     * sealed retention event and exact fiscal receipt, not a balance input. */
    public static function freeSeal(array $scope,array $receipt,array $fiscal):array
    {
        $r=['schema'=>'FAC044_FREE_RETENTION_V1','scope_hash'=>$scope['scope_hash'],
            'receipt'=>Fac044OriginalTpvReturn::orderedScope($receipt),'rectification'=>$fiscal['rectification'],
            'cents'=>array_sum($scope['before'])-array_sum($scope['after'])];
        $r['sha256']=TransitionalCourseChangeEventBinding::digest($r);
        self::assertFreeSeal($scope,$r);
        return $r;
    }

    public static function assertFreeSeal(array $scope,mixed $record):void
    {
        self::need(is_array($record)&&count($record)===6&&($record['schema']??null)==='FAC044_FREE_RETENTION_V1'
            &&($record['scope_hash']??null)===$scope['scope_hash']
            &&self::receiptScope($record['receipt']??null,$scope['enrollment_id'])
            &&array_keys($scope['before'])===$record['receipt']['lots']
            &&CourseReceiptOwnershipJournal::uuid($record['rectification']??null)
            &&is_int($record['cents']??null)&&$record['cents']>0
            &&$record['cents']===array_sum($scope['before'])-array_sum($scope['after']));
        $hash=$record['sha256']??null;unset($record['sha256']);
        self::need(is_string($hash)&&hash_equals($hash,TransitionalCourseChangeEventBinding::digest($record)));
    }

    /** Source ownership for this narrow operational path is the original
     * individual web enrollment and the same fiscal recipient. Never
     * reassign money to a different person from an agreement text. */
    public static function assertStudent(PDO $web,int $id,string $dni,array $fiscal):void
    {
        self::need($dni!==''&&$fiscal['billing_nif']===$dni
            &&StudentWalletFamilyEvidence::discover($web,$id,$dni)===null);
        TransitionalEnrollmentCommercialEvidence::lockedIndividual($web,$id);
    }

    /** Read a genuine sealed decision, current direct root, zero fiscal
     * coverage and current holds. A subsequent transfer/refund decreases the
     * residual and cannot restore this amount. Native path deliberately does
     * not qualify any unsealed/review-only case as money available. */
    public static function freeBalance(PDO $db,PDO $web,int $id,string $dni,string $actor):?array
    {
        $anchors=self::rows($db,"SELECT c.case_id FROM pending_refund_lot l
            JOIN pending_refund_case c ON c.case_id=l.case_id WHERE l.enrollment_id=?
            AND JSON_CONTAINS_PATH(c.display_json,'one','$.native_free_retention') LIMIT 2 FOR UPDATE",[$id]);
        if($anchors===[])return null;
        self::need(count($anchors)===1);
        $case=$anchors[0]['case_id'];
        $rows=self::rows($db,"SELECT c.*,a.actor_id AS visible_actor FROM pending_refund_case c
            LEFT JOIN pending_refund_access a ON a.case_id=c.case_id AND a.actor_id=? WHERE c.case_id=? FOR UPDATE",[$actor,$case]);
        self::need(count($rows)===1);
        $row=$rows[0];$display=json_decode($row['display_json'],true,16,JSON_THROW_ON_ERROR);
        self::need($row['visible_actor']===$actor&&($display['dni']??null)===$dni
            &&($display['enrollment_ids']??null)===[$id]&&in_array($display['origin']??null,['Baixa','Anul·lació de curs'],true)
            &&in_array($row['state'],['CANCELLED','AUTHORIZED','IN_PROGRESS','PARTIAL','COMPLETED','REVIEW','DECISION_REQUIRED'],true));
        $events=self::rows($db,"SELECT version,actor_id,action_name,reason,allocation_json FROM pending_refund_event
            WHERE case_id=? AND action_name IN ('retain','split') ORDER BY version LIMIT 2 FOR UPDATE",[$case]);
        self::need(count($events)===1);
        $event=PendingRefundCases::decodeRetentionEvent($case,$events[0]);
        $seal=$event['native_free_retention']??null;
        self::assertFreeSeal($event,$seal);
        self::need(EnrollmentCancellationPreviewService::sameSnapshot($seal,$display['native_free_retention'])
            &&Fac044OriginalTpvReturn::sameScope($seal['receipt'],$display['original_tpv_scope']??[])
            &&$event['enrollment_id']===$id&&(int)$row['version']>=$event['event_version']);
        $source=TransitionalEnrollmentCommercialEvidence::lockedIndividual($web,$id);
        $fiscal=self::fiscal($db,$seal['receipt']);
        self::need($fiscal['net_cents']===0&&$fiscal['rectification']===$seal['rectification']);
        self::assertStudent($web,$id,$dni,$fiscal);
        (new TransitionalEnrollmentPaymentProjection())->assertNoPending($db,[$id]);
        if($source['payment_cents']===0){
            // A fully consumed residual has no active receipt lot. Re-read
            // the exhausted ledger and exact original decision; a zero
            // projection never authorizes a debit or creates a credit.
            $snapshot=(new TransitionalEnrollmentFundSnapshot())->read($db,$id,static fn()=>[
                'web_cents'=>0,'protected_cents'=>0,'verified_lots'=>[]]);
            $held=(new PendingRefundCases($db))->reservations($id);
            self::need($held===[]&&$snapshot['ledger_cents']===0&&$snapshot['eligible_lots']===[]
                &&$snapshot['receipts_verified']===true);
            return ['source'=>$source,'snapshot'=>$snapshot,'held'=>[],
                'view'=>['status'=>'CALCULATED','held_cents'=>0,'reserved_cents'=>0,'protected_cents'=>0,
                    'available_cents'=>0,'available_by_lot'=>[]],
                'seal'=>$seal,'case_id'=>$case,'event_version'=>$event['event_version'],'fiscal'=>$fiscal];
        }
        $snapshot=self::snapshot($db,$source,$seal['receipt'],$fiscal);
        $cases=new PendingRefundCases($db);$held=$cases->reservations($id);
        $view=PendingRefundCases::availabilityForLots($snapshot,$held,$snapshot['original_tpv_scope']);
        self::need($view['status']==='CALCULATED'&&$view['available_cents']<=$seal['cents']
            &&array_sum($held)<=$event['retained_cents']+array_sum($event['after'])
            &&$snapshot['ledger_cents']<=array_sum($event['before']));
        return ['source'=>$source,'snapshot'=>$snapshot,'held'=>$held,'view'=>$view,
            'seal'=>$seal,'case_id'=>$case,'event_version'=>$event['event_version'],'fiscal'=>$fiscal];
    }

    /** Same student and same fiscal recipient, one existing destination
     * invoice with capacity. No assignment to third parties or implied mandate.
     * The preview token binds the resulting exact fiscal selection. */
    public static function destination(PDO $db,int $id,array $baseline,array $sourceFiscal,string $dni,int $amount):string
    {
        self::need($dni!==''&&$sourceFiscal['billing_nif']===$dni&&$amount>0);
        $candidates=StudentWalletDirectTransfer::destinationCandidates($db,$id,$baseline);
        $eligible=array_filter($candidates,static fn(int $n):bool=>$n>=$amount);
        self::need(count($eligible)===1);
        $invoice=array_key_first($eligible);
        $docs=self::rows($db,'SELECT * FROM factura WHERE UUID_FACTURA=? FOR UPDATE',[$invoice]);
        $doc=count($docs)===1?$docs[0]:null;
        self::need(is_array($doc)&&($doc['TIPUS_FACTURA']??null)==='F1'
            &&($doc['BILLING_NIF_CIF']??null)===$dni);
        StudentWalletFiscalHandoff::assertDestinationSet($db,$id,$baseline,[$invoice]);
        return $invoice;
    }

    /** Internal typed plan, derived only from the locked case/receipt/docs.
     * It is sealed by the existing scoped transfer event on confirmation. */
    public static function transferDecision(array $scope,string $invoice):array
    {
        self::need(CourseReceiptOwnershipJournal::uuid($invoice)&&count($scope['parts']??[])===1
            &&CourseReceiptOwnershipJournal::uuid($scope['case_id']??null)
            &&is_int($scope['case_version']??null)&&$scope['case_version']>0);
        $destinations=array_fill_keys(array_keys($scope['parts']),$invoice);
        $ref='INTRA-FAC044:'.$scope['case_id'].':'.$scope['case_version'];
        return ['schema'=>($scope['edition']??null)===null?'FAC044_RESERVED_TRANSFER_EXECUTION_V2':'FAC044_COURSE_CANCELLATION_SCOPED_EXECUTION_V1','approved'=>true,'fiscal_resolved'=>true,
            'requires_invoice_scope'=>true,'scope'=>$scope,'approval_ref'=>$ref,'executable'=>true,
            'destinations'=>$destinations,'decision_sha256'=>TransitionalCourseChangeEventBinding::digest([$ref,$scope,$destinations])];
    }
}
