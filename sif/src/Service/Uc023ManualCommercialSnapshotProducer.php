<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\LegacyCourseSnapshotRepository;

/**
 * UC023 DEV-only, first ordinary CURS receipt. A typed, independently
 * observed proposal, not a payment, invoice, bank verification or PAY intent.
 * No database mutation until the workspace's original confirmed command
 * owns FLOW, its dispatch journal and the canonical commercial stager.
 */
final class Uc023ManualCommercialSnapshotProducer
{
    public const SCHEMA='UC023_MANUAL_FIRST_V1';
    public const TAX_POLICY='UC023_WEB_COURSE_RECEIPT_DAY_V1';

    private function __construct(private readonly array $context,private readonly array $scope,
        private readonly array $collection,private readonly array $operation,private readonly bool $insert,
        private readonly ?array $historical=null) {}

    public function operation():array { return $this->operation; }
    public function context():array { return $this->context; }
    public function needsInsert():bool { return $this->insert; }
    public function isHistorical():bool { return $this->historical!==null; }
    public function pendingIntent():?string
    {
        return $this->pendingProof()['uuid_intent']??null;
    }
    public function pendingSet():array
    {
        $price=json_decode($this->operation['PRICE_SNAPSHOT_JSON'],true,32,JSON_THROW_ON_ERROR);
        return $price['pending_tpv_transfer_set']??[];
    }
    public function assertPendingSet(PDO $db):void
    {
        if(!$db->inTransaction()||$this->pendingSet()===[])
            throw SifException::conflict('UC023 pending-set staging requires original locked source');
        $proof=Uc023PendingTpvTransfer::observeSet($db,$this->scope['member_ids'][0],$this->scope['idpag'],
            true,$this->operation,$this->context,true,true);
        if(self::digestValue($proof)!==self::digestValue($this->pendingSet()))
            throw SifException::conflict('UC023 pending order set changed');
    }
    private function pendingProof():?array
    {
        $price=json_decode($this->operation['PRICE_SNAPSHOT_JSON'],true,32,JSON_THROW_ON_ERROR);
        return $price['pending_tpv_transfer']??null;
    }
    private static function supplementPending(array $old,array $row,array $proof):array
    {
        // Only the effective fiscal projection is enriched. The original
        // commercial row, line, linked intent and its status are untouched.
        $effective=Uc023HistoricalCommercialReconciliation::supplement(
            array_replace($old,['STATUS'=>'READY_FOR_PAYMENT','UUID_INTENT'=>null]),$row,[]);
        $price=json_decode($effective['PRICE_SNAPSHOT_JSON'],true,32,JSON_THROW_ON_ERROR);
        unset($price['retirement_proofs_sha256']);
        $price['pending_tpv_transfer']=$proof;
        $effective['PRICE_SNAPSHOT_JSON']=self::json($price);
        return $effective;
    }

    /** Same identity lookup as the first writer. Read-only callers obtain
     * only an actionable classification, never authorization or raw fiscal IDs. */
    private static function firstOperationRows(PDO $sif,int $id,bool $locked):array
    {
        return self::rows($sif,"SELECT * FROM commercial_operation
            WHERE (SOURCE_TYPE='CURS_PAYMENT' AND SOURCE_ID LIKE CONCAT('ID_INSC:',?,'|IDPAG:%'))
              OR (SOURCE_TYPE='CURS' AND SOURCE_ID=?) LIMIT 2".($locked?' FOR UPDATE':''),
            [(string)$id,(string)$id]);
    }

    public static function classifyFirstOperation(array $rows):?string
    {
        if(count($rows)>1)return 'COMPETING_OPERATIONS';
        if($rows===[])return null;
        foreach(['UUID_FACTURA'=>'PRIOR_INVOICE','UUID_PAYMENT'=>'PRIOR_PAYMENT','UUID_INTENT'=>'PRIOR_TPV_INTENT'] as $field=>$reason)
            if(!in_array($rows[0][$field]??null,[null,''],true))return $reason;
        return null;
    }

    public static function firstOperationReview(PDO $sif,int $id,int $idpag,?string $transferAmount=null):?array
    {
        $rows=self::firstOperationRows($sif,$id,false);
        $reason=self::classifyFirstOperation($rows);
        if($reason===null)return null;
        $review=['reason'=>$reason];
        if($transferAmount!==null&&in_array($reason,['PRIOR_TPV_INTENT','COMPETING_OPERATIONS'],true)){
            try{
                Uc023PendingTpvTransfer::observeSet($sif,$id,$idpag,false);
                return null;
            }catch(SifException $failure){
                if($failure->getCode()!==409)throw $failure;
            }
        }
        // Show only a matching order of this exact enrollment/payment scope.
        // An arbitrary related intent must not become a selectable receipt.
        if($reason==='PRIOR_TPV_INTENT'){
            $intents=self::rows($sif,"SELECT DS_ORDER,STATUS FROM redsys_payment_intent
                WHERE UUID_INTENT=? AND IDPAG=? AND SOURCE_TYPE='CURS' AND SOURCE_ID=? LIMIT 2",
                [$rows[0]['UUID_INTENT'],$idpag,(string)$id]);
            if(count($intents)===1&&is_string($intents[0]['DS_ORDER']??null)
                &&preg_match('/^[0-9]{4}[A-Za-z0-9]{0,8}$/D',$intents[0]['DS_ORDER']))
            {
                $review['order']=$intents[0]['DS_ORDER'];
                if(in_array($intents[0]['STATUS']??null,['PENDING','PROCESSING','CONFIRMED','FAILED','CANCELLED','EXPIRED','PAID','REVIEW'],true))
                    $review['status']=$intents[0]['STATUS'];
            }
        }
        return $review;
    }

    /** Existing snapshots stay immutable. Only an unclaimed source can receive
     * the first manually staged operation; no auto-retirement of TPV orders. */
    public static function observe(PDO $sif,PDO $web,array $scope,array $collection,?string $uuid=null):?self
    {
        self::assertTarget($sif,$web);
        $id=$scope['member_ids'][0];$idpag=$scope['idpag'];
        $historical=null;
        $existing=self::firstOperationRows($sif,$id,$sif->inTransaction());
        $review=self::classifyFirstOperation($existing);
        // Existing TPV events are immutable checkout identities, not money.
        // Stage a NEW economically independent transfer event on the same
        // enrollment scope, with its own idempotency key and complete proof.
        if(in_array($review,['PRIOR_TPV_INTENT','COMPETING_OPERATIONS'],true)){
            if(getenv('SIF_UC023_HISTORICAL_SNAPSHOT_RECONCILIATION_ENABLED')!=='1'
                ||getenv('SIF_UC023_MANUAL_COMMERCIAL_SNAPSHOT_READ_ENABLED')!=='1')
                throw SifException::unavailable('UC023 pending-source reconciliation disabled');
            $context=self::readContext($sif,$web,$scope);
            $uuid??=(new UuidGenerator())->generate();
            $candidate=self::build($context,$scope,$collection,$uuid);
            $own=!$sif->inTransaction();
            if($own&&!$sif->beginTransaction())throw SifException::unavailable('UC023 pending-set observation unavailable');
            try{
                $proof=Uc023PendingTpvTransfer::observeSet($sif,$id,$idpag,true,$candidate,$context);
                foreach($proof as $p)if($p['uuid_operation']===$uuid)
                    throw SifException::conflict('UC023 transfer needs a distinct commercial identity');
                $candidate=Uc023PendingTpvTransfer::independentOperation($candidate,$proof);
            }finally{
                if($own&&$sif->inTransaction()&&!$sif->rollBack())
                    throw SifException::unavailable('UC023 pending-set observation rollback unavailable');
            }
            return new self($context,$scope,$collection,$candidate,true);
        }
        if($review!==null)throw SifException::conflict('UC023 prior fiscal/payment identity requires reconciliation');
        if($existing!==[]){
            $row=$existing[0];$price=json_decode((string)($row['PRICE_SNAPSHOT_JSON']??''),true);
            // An exact UC014 legacy source can be supplemented without
            // changing any of its stored commercial JSON. Other old sources
            // retain the established independently approved route.
            if(($price['schema']??null)!==self::SCHEMA){
                if(($price['source']??null)==='legacy_pending_balance'&&!array_key_exists('contract_gross',$price)){
                    if(getenv('SIF_UC023_HISTORICAL_SNAPSHOT_RECONCILIATION_ENABLED')!=='1')
                        throw SifException::unavailable('UC023 historical source reconciliation disabled');
                    $historical=$row;
                }else{
                    self::assertNoIntent($sif,$id,$idpag,$sif->inTransaction());
                    return null;
                }
            }
            if($uuid!==null&&($row['UUID_OPERATION']??null)!==$uuid)
                throw SifException::conflict('UC023 original operation changed');
            $uuid=$row['UUID_OPERATION'];
        }
        if($historical===null)self::assertNoIntent($sif,$id,$idpag,$sif->inTransaction());
        if(getenv('SIF_UC023_MANUAL_COMMERCIAL_SNAPSHOT_READ_ENABLED')!=='1')
            throw SifException::unavailable('UC023 manual commercial source is disabled');
        $context=self::readContext($sif,$web,$scope);
        $uuid??=(new UuidGenerator())->generate();
        $row=self::build($context,$scope,$collection,$uuid);
        $insert=$existing===[];
        if($historical!==null){
            $own=!$sif->inTransaction();
            if($own&&!$sif->beginTransaction())throw SifException::unavailable('UC023 historical graph observation unavailable');
            try{
                $locked=(new \Prisma\Sif\Repository\CommercialOperationRepository())->findByUuid($sif,$historical['UUID_OPERATION'],true);
                if(!is_array($locked)||self::immutableDigest($locked)!==self::immutableDigest($historical)
                    ||($locked['STATUS']??null)!=='READY_FOR_PAYMENT')throw SifException::conflict('UC023 historical source changed');
                foreach(['UUID_FACTURA','UUID_PAYMENT'] as $field)
                    if(!in_array($locked[$field]??null,[null,''],true))throw SifException::conflict('UC023 historical source already consumed');
                if(($locked['UUID_INTENT']??null)!==($historical['UUID_INTENT']??null))
                    throw SifException::conflict('UC023 historical intention changed');
                (new CoursePaymentCommercialStager(new UuidGenerator()))->assertHistoricalManualGraph($sif,$historical,$context);
                $proofs=Uc023HistoricalCommercialReconciliation::retirementProofs($sif,$row,$id,$idpag);
                $row=Uc023HistoricalCommercialReconciliation::supplement($historical,$row,$proofs);
            }finally{
                if($own&&$sif->inTransaction()&&!$sif->rollBack())throw SifException::unavailable('UC023 historical observation rollback unavailable');
            }
        }elseif(!$insert)self::assertSameOperation($existing[0],$row);
        return new self($context,$scope,$collection,$row,$insert,$historical);
    }

    /** UC004 observes the ORIGINAL unpaid contract, not a fictional receipt.
     * A pending commercial/PAY operation requires reconciliation even if its
     * monetary balance is still zero. Never overwrite or retire it here. */
    public static function observeUnpaidContract(PDO $sif, PDO $web, array $scope): array
    { return self::observeUnpaidFiscalContract($sif,$web,$scope,null); }

    /** UC071-only receiver of the original staged commercial partition.
     * The WEB scope/zero-money guards are still the ordinary UC004 guards.
     * Only the net course term is used for the frozen discount reader. */
    public static function observeCourseChangeUnpaidContract(PDO $sif,PDO $web,array $scope,array $stage):array
    {
        if(($scope['member_ids']??null)!==[$stage['destination']]
            ||($scope['idpag']??null)!==$stage['destination_idpag']
            ||ManualLinkedSettlementPolicy::cents($scope['net']??null)!==$stage['total_cents']
            ||TransitionalCourseChangeInvoiceDraft::find($web,$stage['destination'])!==$stage)
            throw SifException::conflict('UC071 staged commercial source changed');
        return self::observeUnpaidFiscalContract($sif,$web,$scope,$stage);
    }

    private static function observeUnpaidFiscalContract(PDO $sif,PDO $web,array $scope,?array $stage):array
    {
        self::assertTarget($sif,$web,true);
        if (($scope['kind']??null)!=='CURS'||count($scope['member_ids']??[])!==1
            ||($scope['paid']??null)!=='0.00'||!is_int($scope['member_ids'][0]??null)
            ||!is_int($scope['idpag']??null)||$scope['idpag']<1)
            throw SifException::conflict('UC004 needs an exact unpaid individual course');
        $id=$scope['member_ids'][0];$idpag=$scope['idpag'];
        self::assertNoIntent($sif,$id,$idpag,$sif->inTransaction());
        $lock=$sif->inTransaction()?' FOR UPDATE':'';
        if(self::rows($sif,'SELECT UUID_PAYMENT FROM payment_transaction WHERE IDPAG=? LIMIT 1'.$lock,[$idpag])!==[]
            ||self::rows($sif,'SELECT UUID_PAYMENT FROM enrollment_fund_movement WHERE ID_INSC_ORIGEN=? OR ID_INSC_DESTI=? LIMIT 1'.$lock,[$id,$id])!==[])
            throw SifException::conflict('UC004 existing money requires receipt reconciliation');
        if (self::rows($sif,"SELECT UUID_OPERATION FROM commercial_operation WHERE
             (SOURCE_TYPE='CURS' AND SOURCE_ID=?) OR
             (SOURCE_TYPE='CURS_PAYMENT' AND SOURCE_ID LIKE CONCAT('ID_INSC:',?,'|IDPAG:%'))
             LIMIT 1".($sif->inTransaction()?' FOR UPDATE':''),[(string)$id,(string)$id])!==[])
            throw SifException::conflict('UC004 existing commercial operation requires reconciliation');
        if(getenv('SIF_UC023_MANUAL_COMMERCIAL_SNAPSHOT_READ_ENABLED')!=='1')
            throw SifException::unavailable('Manual original price source disabled');
        $context=self::readContext($sif,$web,$scope,'0.00',$stage===null);
        if ($stage===null) {
            $price=self::price($context,$scope['net']);
            return ['context'=>$context,'price'=>$price,
                'source_sha256'=>self::digestValue([$scope,$context,$price])];
        }
        if(($context['qualification']??null)!=='NOT_DOCUMENTARY')
            throw SifException::conflict('UC023 documentary discount requires its specialist route');
        $net=ManualLinkedSettlementPolicy::money($stage['reviewed_target_cents']);
        if ((string)($context['inscription']['TIPUS_DESC']??'')==='1'
            &&(string)($context['inscription']['VALID_DESC']??'')==='1') {
            // Reuse the canonical AP tariff-at-enrollment resolver. Only the
            // independently reviewed tariff BEFORE the manual adjustment
            // replaces the full obligation in this in-memory projection.
            // The original WEB row stays intact.
            if ($context['promotion_snapshot_present']!==false||isset($context['discount'])
                ||($context['qualification']??null)!=='NOT_DOCUMENTARY')
                throw SifException::conflict('UC071 competing AP discount source');
            $courseContext=$context;$courseContext['inscription']['A_PAGAR']=$net;
            $trusted=(new LegacyPrismaStudentPriceSnapshotResolver())->resolve($web,$courseContext);
            if (($trusted['net_amount']??null)!==$net
                ||($trusted['price_rule_version']??null)!=='LEGACY_AP_TARIFF_AT_ENROLLMENT_V1')
                throw SifException::conflict('UC071 AP course tariff changed');
            $price=['gross'=>$trusted['gross_amount'],'discount'=>$trusted['discount_amount'],
                'components'=>[['origin'=>'ALUMNE_PRISMA','amount'=>$trusted['discount_amount'],
                    'text'=>'Descompte Alumne PrisMa']],
                'source'=>$trusted['price_rule_version'],'source_snapshot'=>$trusted['price_source']];
        } else $price=self::price($context,$net);
        $price=TransitionalCourseChangeInvoiceDraft::adjustedPrice($price,$stage);
        return ['context'=>$context,'price'=>$price,
            'source_sha256'=>self::digestValue([$scope,$context,$price,$stage])];
    }

    /** Verified WEB context; price source is explicit, never a current
     * catalogue tariff or a browser-supplied gross/discount. */
    private static function readContext(PDO $sif,PDO $web,array $scope,string $expectedPaid='0.00',bool $resolveAp=true):array
    {
        $id=$scope['member_ids'][0];$idpag=$scope['idpag'];
        $context=self::readOriginalPriceContext($sif,$web,$id,$idpag,$resolveAp);
        $i=$context['inscription'];
        (new PaymentLinkSourceBlockGuard())->assertCourseLinkUsable($sif,$id,$idpag);
        // Independent, exact ordinary scope + technical/legacy references.
        $members=self::rows($web,'SELECT ID,IDPAG,TIPUS_INSC,`ANY`,MES,CURS,TIPUS_DESC,VALID_DESC,
            CAST(A_PAGAR AS CHAR) AS NET,CAST(PAGAMENT AS CHAR) AS PAID,FACTURA_RELACIONADA,
            FRACCIONAT,`INSC CURS` AS ESTAT FROM inscripcions WHERE IDPAG=? AND (`INSC CURS` IS NULL OR `INSC CURS` NOT IN (\'C\',\'X\') OR PAGAMENT IS NULL OR PAGAMENT<>0 OR COALESCE(TRIM(FACTURA_RELACIONADA),\'\') NOT IN (\'\',\'0\')) LIMIT 2',[$idpag]);
        $r=$members[0]??[];
        if(count($members)!==1||(string)($r['ID']??'')!==(string)$id||($r['TIPUS_INSC']??null)!=='I'
            ||!in_array((string)($r['ESTAT']??''),['0','1','M'],true)
            ||!in_array(trim((string)($r['FACTURA_RELACIONADA']??'')),['','0'],true)
            ||self::amount($r['NET']??null)!==$scope['net']||self::amount($r['PAID']??null)!==$expectedPaid
            ||(string)($r['ESTAT']??'')!==(string)($i['INSC CURS']??'')
            ||(string)($r['FACTURA_RELACIONADA']??'')!==(string)($i['FACTURA_RELACIONADA']??''))
            throw SifException::conflict('UC023 current WEB enrollment no longer matches the original scope');
        foreach(['ID','IDPAG','ANY','MES','CURS','TIPUS_DESC','VALID_DESC','FRACCIONAT'] as $field)
            if(!array_key_exists($field,$i)||!array_key_exists($field,$r)||(string)$i[$field]!== (string)$r[$field])
                throw SifException::conflict('UC023 WEB price/edition changed during the read');
        return $context;
    }

    /** Authoritative original-price observer shared with the read-only editor. */
    public static function readOriginalPriceContext(PDO $sif,PDO $web,int $id,int $idpag,bool $resolveAp=true):array
    {
        if($web->inTransaction())throw SifException::conflict('UC023 requires fresh WEB reads');
        if(getenv('SIF_COURSE_PROMOTIONAL_SNAPSHOT_READ_ENABLED')!=='1')
            throw SifException::unavailable('UC023 frozen promotion reader must be enabled');
        // Ensure the additive immutable snapshot schema exists. Its historical
        // missing-table fallback is not negative evidence of a promotion.
        $promo=self::rows($web,'SELECT IDPAG FROM course_enrollment_pricing_snapshot WHERE ID_INSC=? LIMIT 2',[$id]);
        if(count($promo)>1||($promo!==[]&&(string)$promo[0]['IDPAG']!==(string)$idpag))
            throw SifException::conflict('UC023 conflicting frozen promotion origin');
        $context=(new LegacyCourseSnapshotRepository())->loadCourseContextByIdpag($web,$idpag);
        $i=$context['inscription'];
        $qualification=(new DiscountEvidenceCheckoutProvenanceGuard())->verify($sif,$web,$i);
        if((string)($i['ID']??'')!==(string)$id||(string)($i['IDPAG']??'')!==(string)$idpag)
            throw SifException::conflict('UC023 original price scope changed');
        $context['qualification']=$qualification['provenance']??null;
        $context['promotion_snapshot_present']=$promo!==[];
        if($context['qualification']!=='NOT_DOCUMENTARY'){
            if(!in_array($context['qualification'],['UC020B_VERIFIED','UC116_VERIFIED'],true)
                ||($qualification['decision']??null)!=='APPROVED'||$promo!==[]||isset($context['discount']))
                throw SifException::conflict('UC023 documentary discount requires its specialist route');
            $context['verified_documentary_price']=[
                'gross'=>$qualification['gross_amount']??null,'discount'=>$qualification['discount_amount']??null,
                'net'=>$qualification['payable_amount']??null,
                'proof_sha256'=>$qualification['receipt_sha256']??$qualification['approved_price_sha256']??null,
                'enrollment_id'=>$qualification['enrollment_id']??null,'idpag'=>$qualification['idpag']??null];
        } elseif((string)($i['TIPUS_DESC']??'')==='1'&&$resolveAp){
            if($promo!==[]||isset($context['discount'])||(string)($i['VALID_DESC']??'')!=='1')
                throw SifException::conflict('UC023 special discount requires its own commercial owner');
            $context['verified_ap_price']=(new LegacyPrismaStudentPriceSnapshotResolver())->resolve($web,$context,true);
        }
        if((string)($i['TIPUS_DESC']??'')==='4'){
            $context['discount']=(new UsocCheckoutModelPolicy())->affiliateDiscount($context);
        }
        if($context['qualification']==='NOT_DOCUMENTARY'&&$promo===[]&&!isset($context['discount'])){
            $historical=HistoricalCourseDiscountResolver::read($web,$context);
            if($historical!==null)$context['historical_price']=$historical;
        }
        if($promo!==[]&&!isset($context['discount']))
            throw SifException::conflict('UC023 frozen promotion was not recovered');
        $edition=self::rows($web,'SELECT NOM_CURS,DATAI,DATAF,HORES,ID_PREU FROM curs
             WHERE `ANY`=? AND MES=? AND CURS=? LIMIT 2',[(int)$i['ANY'],(string)$i['MES'],(string)$i['CURS']]);
        if(count($edition)!==1||$edition[0]!==$context['course'])
            throw SifException::conflict('UC023 course edition missing, ambiguous or changed');
        return $context;
    }

    /** Pure versioned snapshot contract; server context only. */
    public static function build(array $context,array $scope,array $collection,string $uuid):array
    {
        $collection=ManualLinkedSettlementPolicy::request($collection);
        if($collection['mode']!=='TRANSFER')throw SifException::conflict('UC023 requires a new transfer');
        return self::buildFromReceipt($context,$scope,$collection['amount'],$collection['date'],$uuid,'0.00',null);
    }

    /** Historical receipt source is distinct from a new transfer. Price and
     * tax snapshots refer to an existing CHARGE; never construct a receipt. */
    public static function observeHistorical(PDO $sif,PDO $web,array $scope,array $payment,string $uuid,?array $handoff=null):array
    {
        self::assertTarget($sif,$web);
        if(($scope['kind']??null)!=='CURS'||count($scope['member_ids']??[])!==1
            ||ManualLinkedSettlementPolicy::cents($scope['paid']??null)<ManualLinkedSettlementPolicy::cents($payment['IMPORT']??null)
            ||!\Prisma\Sif\Repository\HistoricalFundFiscalLinkRepository::uuid($payment['UUID_PAYMENT']??null)
            ||($payment['ESTAT']??null)!=='CONFIRMED'||($payment['TIPUS_MOVIMENT']??null)!=='CHARGE')
            throw SifException::conflict('Unproven historical course receipt');
        $id=$scope['member_ids'][0];$idpag=$scope['idpag'];
        $existing=self::rows($sif,"SELECT * FROM commercial_operation WHERE
             (SOURCE_TYPE='CURS' AND SOURCE_ID=?) OR
             (SOURCE_TYPE='CURS_PAYMENT' AND SOURCE_ID LIKE CONCAT('ID_INSC:',?,'|IDPAG:%'))
             LIMIT 2".($sif->inTransaction()?' FOR UPDATE':''),[(string)$id,(string)$id]);
        if(count($existing)>1)throw SifException::conflict('Historical course has competing commercial sources');
        if(getenv('SIF_UC023_MANUAL_COMMERCIAL_SNAPSHOT_READ_ENABLED')!=='1')
            throw SifException::unavailable('Manual original price source disabled');
        $context=self::readContext($sif,$web,$scope,$scope['paid']);
        $day=self::courseDay($payment['DATA_MOVIMENT']);
        $old=$existing[0]??null;
        $external=ManualExternalTpvReceipt::fiscalEvidence($sif,$payment,$scope);
        $bound=$external['prior_intent']??null;
        if($bound!==null&&($old===null||$handoff!==null))throw SifException::conflict('External TPV original operation unavailable');
        $candidate=self::buildFromReceipt($context,$scope,$payment['IMPORT'],$day,$old['UUID_OPERATION']??$uuid,$scope['paid'],$payment['UUID_PAYMENT']);
        $source=['context'=>$context,'price'=>self::price($context,$scope['net']),'operation'=>$candidate,'original_operation'=>null];
        if($old===null){
            if($handoff!==null)throw SifException::conflict('Original TPV course graph unavailable');
            self::assertNoIntent($sif,$id,$idpag,$sif->inTransaction());return $source;
        }
        if(getenv('SIF_UC023_HISTORICAL_SNAPSHOT_RECONCILIATION_ENABLED')!=='1')
            throw SifException::unavailable('Historical commercial graph reconciliation disabled');
        $own=!$sif->inTransaction();
        if($own&&!$sif->beginTransaction())throw SifException::unavailable('Historical commercial observation unavailable');
        try{
            $locked=(new \Prisma\Sif\Repository\CommercialOperationRepository())->findByUuid($sif,$old['UUID_OPERATION'],true);
            if(!$locked||self::immutableDigest($locked)!==self::immutableDigest($old)
                ||($handoff===null&&$bound===null&&$locked['STATUS']!=='READY_FOR_PAYMENT'))
                throw SifException::conflict('Original historical commercial graph changed');
            if($handoff!==null){
                ManualHistoricalTpvHandoff::assertOperation($handoff,$locked);
                if(!in_array($locked['UUID_FACTURA']??null,[null,''],true)||$handoff['uuid_payment']!==$payment['UUID_PAYMENT'])
                    throw SifException::conflict('Original first TPV commercial graph already fiscally used');
            }elseif($bound!==null){
                if($locked['UUID_OPERATION']!==$bound['uuid_operation']||$locked['UUID_INTENT']!==$bound['uuid_intent']
                    ||$locked['STATUS']!=='INTENT_CREATED'||$locked['UUID_FACTURA']!==null||$locked['UUID_PAYMENT']!==null
                    ||self::immutableDigest($locked)!==$bound['operation_sha256'])
                    throw SifException::conflict('External TPV original operation changed');
            }else foreach(['UUID_FACTURA','UUID_PAYMENT','UUID_INTENT'] as $field)
                if(!in_array($locked[$field]??null,[null,''],true))throw SifException::conflict('Original historical graph already used');
            Uc023HistoricalCommercialReconciliation::assertCheckoutUnreserved($sif,$id);
            if(self::rows($sif,'SELECT UUID_OPERATION FROM uc023_fiscal_approval WHERE UUID_OPERATION=? LIMIT 1 FOR UPDATE',[$locked['UUID_OPERATION']])!==[])
                throw SifException::conflict('Existing course fiscal approval requires its original command');
            if($handoff===null&&$bound===null){
                $proofs=Uc023HistoricalCommercialReconciliation::retirementProofs($sif,$candidate,$id,$idpag);
                $effective=Uc023HistoricalCommercialReconciliation::supplement($locked,$candidate,$proofs);
            }else{
                // Only an effective read view is supplemented. The bank's
                // original UUID_INTENT, status and immutable graph stay intact.
                $comparison=array_replace($locked,['STATUS'=>'READY_FOR_PAYMENT','UUID_INTENT'=>null,'UUID_PAYMENT'=>null]);
                $effective=Uc023HistoricalCommercialReconciliation::supplement($comparison,$candidate,[]);
                $p=json_decode($effective['PRICE_SNAPSHOT_JSON'],true,32,JSON_THROW_ON_ERROR);
                unset($p['retirement_proofs_sha256']);
                $p[$bound===null?'tpv_handoff_sha256':'external_tpv_intent_sha256']=(new PayloadIdempotencyValidator())->calculateHash($bound??$handoff);
                $effective['PRICE_SNAPSHOT_JSON']=self::json($p);
            }
            $line=(new CoursePaymentCommercialStager(new UuidGenerator()))->assertHistoricalManualGraph($sif,$locked,$context);
            $source['operation']=$effective;$source['original_operation']=$locked;
            $source['original_line']=$line;
            $source['historical_addendum']=['base_sha256'=>self::immutableDigest($locked),
                'price'=>json_decode($effective['PRICE_SNAPSHOT_JSON'],true,32,JSON_THROW_ON_ERROR),
                'tax'=>json_decode($effective['TAX_SNAPSHOT_JSON'],true,32,JSON_THROW_ON_ERROR)];
            return $source;
        }finally{if($own&&$sif->inTransaction())$sif->rollBack();}
    }

    private static function buildFromReceipt(array $context,array $scope,string $amount,string $day,string $uuid,string $expectedPaid,?string $historicalPayment):array
    {
        $i=$context['inscription']??[];$course=$context['course']??[];
        $id=$scope['member_ids'][0]??null;$idpag=$scope['idpag']??null;
        $amount=self::amount($amount);$net=self::amount($scope['net']??null);
        if(!is_int($id)||$id<1||!is_int($idpag)||$idpag<1||($scope['kind']??null)!=='CURS'
            ||(!is_array($scope['member_ids']??null)||count($scope['member_ids'])!==1)||($scope['paid']??null)!==$expectedPaid
            ||(string)($i['ID']??'')!==(string)$id||(string)($i['IDPAG']??'')!==(string)$idpag
            ||self::amount($i['A_PAGAR']??null)!==$net||self::amount($i['PAGAMENT']??null)!==$expectedPaid
            ||!in_array((string)($i['INSC CURS']??''),['0','1','M'],true)
            ||!in_array(trim((string)($i['FACTURA_RELACIONADA']??'')),['','0'],true)
            ||$amount==='0.00'
            ||ManualLinkedSettlementPolicy::cents($amount)>ManualLinkedSettlementPolicy::cents($net)
            ||!preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/D',$uuid))
            throw SifException::conflict('UC023 no exact first course receipt source');
        $fraction=(string)($i['FRACCIONAT']??'');
        if(!in_array($fraction,['0','1'],true)||($fraction==='0'&&$amount!==$net)
            ||((string)($i['TIPUS_DESC']??'')==='4'&&$amount!==$net))
            throw SifException::conflict('UC023 partial receipt is not authorized by the enrollment');
        $code=trim((string)($i['CURS']??''));$name=trim((string)($course['NOM_CURS']??''));
        $year=(string)($i['ANY']??'');$month=(string)($i['MES']??'');
        if($code===''||strlen($code)>80||$name===''||strlen($name)>160
            ||preg_match('/[\x00-\x1f\x7f]/',$code.$name)||!preg_match('/^[0-9]{4}$/D',$year)
            ||!preg_match('/^(?:0?[1-9]|1[0-2])$/D',$month))
            throw SifException::conflict('UC023 ambiguous course edition');
        $start=self::courseDay($course['DATAI']??null);$end=self::courseDay($course['DATAF']??null);
        if($end<$start)throw SifException::conflict('UC023 invalid course date interval');
        $receiptDay=self::courseDay($day);
        if($receiptDay!==$day)throw SifException::validation('UC023 needs exact receipt day');
        $price=self::price($context,$net);
        $tax=['schema'=>self::TAX_POLICY,'iva_regim'=>'EXEMPT','exemption_reason'=>'E1',
            'rate'=>'0.00','tax_amount'=>'0.00','legal_basis'=>'LIVA_20_UNO_9',
            'fiscal_timing'=>'ON_RECEIPT','fiscal_classification'=>self::classification($start,$receiptDay),
            'course_start_date'=>$start,'course_end_date'=>$end,'receipt_day'=>$receiptDay];
        $source='ID_INSC:'.$id.'|IDPAG:'.$idpag.'|PAID_BEFORE:0';
        // Hash current identity/product/approved discount source without
        // embedding additional participant PII in commercial price JSON.
        $identity=[];
        foreach(['ID','IDPAG','ANY','MES','CURS','DATA_INSC','DNI','NOM','COGNOMS','CORREU',
            'TIPUS_DESC','VALID_DESC','FRACCIONAT','FRACCIO','A_PAGAR','PAGAMENT','INSC CURS','FACTURA_RELACIONADA'] as $k)
            $identity[$k]=$i[$k]??null;
        $priceEvidence=[$identity,$course,$context['discount']??null,
            $context['promotion_snapshot_present'],$context['qualification']];
        if(isset($context['verified_documentary_price']))$priceEvidence[]=$context['verified_documentary_price'];
        if(isset($context['verified_ap_price']))$priceEvidence[]=$context['verified_ap_price'];
        if(isset($context['historical_price']))$priceEvidence[]=$context['historical_price'];
        $priceSnapshot=['schema'=>self::SCHEMA,'source'=>'legacy_pending_balance',
            'contract_total'=>$net,'paid_before'=>'0.00','requested_amount'=>$amount,'fractional'=>$fraction==='1',
            'contract_gross'=>$price['gross'],'contract_discount'=>$price['discount'],'discount_components'=>$price['components'],
            'price_source'=>$price['source'],'source_sha256'=>self::digestValue($priceEvidence)];
        if($historicalPayment!==null)$priceSnapshot['historical_payment_uuid']=$historicalPayment;
        // Same commercial identity and receipt-net graph as UC014. Keep
        // original full contract gross and reductions in the frozen snapshot;
        // the canonical allocator produces the fiscal fraction's exact lines.
        return ['UUID_OPERATION'=>$uuid,'IDEMPOTENCY_KEY'=>'UC014|CURS_PAYMENT|'.$source,
            'OPERATION_TYPE'=>'COURSE_PAYMENT','SOURCE_CHANNEL'=>'INTRANET','SOURCE_TYPE'=>'CURS_PAYMENT','SOURCE_ID'=>$source,
            'PRODUCT_TYPE'=>'CURS','PRODUCT_CODE'=>$code,'PRODUCT_EDITION'=>$year.'/'.str_pad($month,2,'0',STR_PAD_LEFT),
            'CLASSIFICATION'=>'BILLABLE','CLASSIFICATION_REASON'=>$fraction==='1'?'INSTALLMENT_PAYMENT_DUE':'COURSE_PAYMENT_DUE',
            'STATUS'=>'READY_FOR_PAYMENT','CURRENCY'=>'EUR','GROSS_AMOUNT'=>$amount,'DISCOUNT_AMOUNT'=>'0.00','NET_AMOUNT'=>$amount,
            'PRICE_SNAPSHOT_JSON'=>self::json($priceSnapshot),'TAX_SNAPSHOT_JSON'=>self::json($tax),
            'UUID_FACTURA'=>null,'UUID_PAYMENT'=>null,'UUID_INTENT'=>null];
    }

    public static function price(array $context,string $net):array
    {
        $i=$context['inscription'];$d=$context['discount']??null;$type=(string)($i['TIPUS_DESC']??'');
        $qualification=$context['qualification']??null;
        if(in_array($qualification,['UC020B_VERIFIED','UC116_VERIFIED'],true)){
            $p=$context['verified_documentary_price']??[];
            if(!in_array($type,['5','6','7','8'],true)||(string)($i['VALID_DESC']??'')!=='1'
                ||($context['promotion_snapshot_present']??null)!==false||$d!==null
                ||($p['enrollment_id']??null)!==(int)$i['ID']||($p['idpag']??null)!==(int)$i['IDPAG']
                ||!preg_match('/^[a-f0-9]{64}$/D',(string)($p['proof_sha256']??'')))
                throw SifException::conflict('UC023 approved documentary price proof missing');
            $gross=self::amount($p['gross']??null);$discount=self::amount($p['discount']??null);
            if($discount==='0.00'||self::amount($p['net']??null)!==$net
                ||ManualLinkedSettlementPolicy::cents($gross)-ManualLinkedSettlementPolicy::cents($discount)!==ManualLinkedSettlementPolicy::cents($net))
                throw SifException::conflict('UC023 approved documentary amount drift');
            return ['gross'=>$gross,'discount'=>$discount,
                'components'=>[['origin'=>'DESCOMPTE','amount'=>$discount,'text'=>'Descompte aplicat']],
                'source'=>'WEB_VERIFIED_DOCUMENTARY'];
        }
        if($qualification==='NOT_DOCUMENTARY'&&$type==='1'&&isset($context['verified_ap_price'])){
            $p=$context['verified_ap_price'];
            $gross=self::amount($p['gross_amount']??null);$discount=self::amount($p['discount_amount']??null);
            if((string)($i['VALID_DESC']??'')!=='1'||($context['promotion_snapshot_present']??null)!==false||$d!==null
                ||!in_array($p['price_rule_version']??null,['LEGACY_AP_TARIFF_AT_ENROLLMENT_V1','LEGACY_AP_APPROVED_NET_V1'],true)||$discount==='0.00'
                ||self::amount($p['net_amount']??null)!==$net
                ||ManualLinkedSettlementPolicy::cents($gross)-ManualLinkedSettlementPolicy::cents($discount)!==ManualLinkedSettlementPolicy::cents($net))
                throw SifException::conflict('UC023 verified AP amount drift');
            return ['gross'=>$gross,'discount'=>$discount,
                'components'=>[['origin'=>'ALUMNE_PRISMA','amount'=>$discount,'text'=>'Descompte Alumne PrisMa']],
                'source'=>$p['price_rule_version']];
        }
        if(($context['qualification']??null)!=='NOT_DOCUMENTARY'||!is_bool($context['promotion_snapshot_present']??null))
            throw SifException::conflict('UC023 original price qualification missing');
        $valid=(string)($i['VALID_DESC']??'');
        if(!in_array($valid,['0','1'],true)||(($d===null||$type==='4')&&$valid!=='1'))
            throw SifException::conflict('UC023 discount decision not verified');
        if($d===null&&isset($context['historical_price'])){
            $p=$context['historical_price'];
            if($context['promotion_snapshot_present']!==false||$valid!=='1'||!in_array($type,['0','2','3'],true)
                ||($p['source']??null)!==HistoricalCourseDiscountResolver::SOURCE
                ||ManualLinkedSettlementPolicy::cents($p['gross']??null)-ManualLinkedSettlementPolicy::cents($p['discount']??null)!==ManualLinkedSettlementPolicy::cents($net)
                ||($p['source_snapshot']['net']??null)!==$net
                ||($p['components']??null)!==[['origin'=>'DESCOMPTE','amount'=>$p['discount'],'text'=>'Descompte']])
                throw SifException::conflict('UC023 historical tariff proof differs from contract');
            return $p;
        }
        if($d===null){
            // Explicit standard tariff (not a missing flag, denied or unknown
            // reduced tariff) and successful negative promotion proof.
            if($type!=='0'||$context['promotion_snapshot_present']!==false)
                throw SifException::conflict('UC023 original base/discount evidence missing');
            return ['gross'=>$net,'discount'=>'0.00','components'=>[],'source'=>'WEB_EXPLICIT_ORDINARY_NO_DISCOUNT'];
        }
        if(!is_array($d)||($type!=='0'&&$type!=='4'&&!preg_match('/^(?:1[1-9]|[2-9][0-9])$/D',$type)))
            throw SifException::conflict('UC023 special discount requires its own commercial owner');
        $gross=self::amount($d['base']??null);$discount=self::amount($d['amount']??null);
        if(ManualLinkedSettlementPolicy::cents($gross)-ManualLinkedSettlementPolicy::cents($discount)!==ManualLinkedSettlementPolicy::cents($net)
            ||$discount==='0.00')throw SifException::conflict('UC023 frozen discount does not reconcile');
        $origin=$d['origin']??null;
        $raw=$d['components']??[['origin'=>$origin,'amount'=>$discount]];
        if(!is_array($raw)||!array_is_list($raw)||count($raw)<1||count($raw)>2)
            throw SifException::conflict('UC023 discount components incomplete');
        $labels=['PROMOCIO_TEMPORAL'=>'Descompte promocional temporal','CODI_PROMO'=>'Descompte promocional',
            'TROBADES'=>'Descompte Trobades','AFILIACIO_USOC'=>'Descompte per afiliació USOC'];
        $parts=[];$sum=0;$seen=[];
        foreach($raw as $part){
            if(!is_array($part))throw SifException::conflict('UC023 malformed discount component');
            $o=$part['origin']??null;$a=self::amount($part['amount']??null);
            if(!is_string($o)||!isset($labels[$o])||isset($seen[$o])||$a==='0.00'
                ||($type==='4')!==($o==='AFILIACIO_USOC')
                ||($type==='0'&&$o==='PROMOCIO_TEMPORAL'))
                throw SifException::conflict('UC023 discount component origin invalid');
            $seen[$o]=true;$sum+=ManualLinkedSettlementPolicy::cents($a);
            $parts[]=['origin'=>$o,'amount'=>$a,'text'=>$labels[$o]];
        }
        if($sum!==ManualLinkedSettlementPolicy::cents($discount)
            ||($type==='4'&&count($parts)!==1)
            ||($type==='0'&&!$context['promotion_snapshot_present'])
            ||($type!=='0'&&$type!=='4'&&(!isset($seen['PROMOCIO_TEMPORAL'])
                ||($context['promotion_snapshot_present']&&!isset($seen['CODI_PROMO'])&&!isset($seen['TROBADES'])))))
            throw SifException::conflict('UC023 discount provenance differs from contract');
        return ['gross'=>$gross,'discount'=>$discount,'components'=>$parts,
            'source'=>$type==='4'?'WEB_FROZEN_USOC_AFFILIATE':'WEB_FROZEN_PROMOTION'];
    }

    /** Match the existing UC014 strict before-start day boundary. POST_SERVICE
     * is the existing non-advance route; do not infer actual service date. */
    public static function classification(string $start,string $receiptDay):string
    {
        return self::courseDay($receiptDay)<self::courseDay($start)?'ADVANCE':'POST_SERVICE';
    }

    public static function assertReceiptTiming(array $tax,string $verifiedDate):void
    {
        if(($tax['schema']??null)!==self::TAX_POLICY)return; // historical frozen sources keep existing gate
        $day=InvoiceOperationDate::fromVerifiedManualAdvance($verifiedDate);
        if(($tax['receipt_day']??null)!==$day
            ||($tax['fiscal_classification']??null)!==self::classification($tax['course_start_date']??'',$day))
            throw SifException::conflict('UC023 bank evidence date differs from frozen course timing');
    }

    public function assertSourceUnchanged(PDO $sif,PDO $web):void
    {
        self::assertTarget($sif,$web);
        if(getenv('SIF_UC023_MANUAL_COMMERCIAL_SNAPSHOT_READ_ENABLED')!=='1'
            ||getenv('SIF_UC023_MANUAL_COMMERCIAL_SNAPSHOT_WRITE_ENABLED')!=='1')
            throw SifException::unavailable('UC023 commercial source gate lost');
        $context=self::readContext($sif,$web,$this->scope);
        $fresh=self::build($context,$this->scope,$this->collection,$this->operation['UUID_OPERATION']);
        if($this->pendingSet()!==[]){
            if(getenv('SIF_UC023_HISTORICAL_SNAPSHOT_RECONCILIATION_ENABLED')!=='1')
                throw SifException::unavailable('UC023 pending-set reconciliation gate lost');
            $proof=Uc023PendingTpvTransfer::observeSet($sif,$this->scope['member_ids'][0],$this->scope['idpag'],
                true,$this->operation,$context,true,true);
            $fresh=Uc023PendingTpvTransfer::independentOperation($fresh,$proof);
        }elseif($this->historical!==null){
            if(getenv('SIF_UC023_HISTORICAL_SNAPSHOT_RECONCILIATION_ENABLED')!=='1')
                throw SifException::unavailable('UC023 historical reconciliation gate lost');
            $old=(new \Prisma\Sif\Repository\CommercialOperationRepository())->findByUuid($sif,$this->operation['UUID_OPERATION'],true);
            if(!is_array($old)||self::immutableDigest($old)!==self::immutableDigest($this->historical))
                throw SifException::conflict('UC023 historical original changed');
            (new CoursePaymentCommercialStager(new UuidGenerator()))->assertHistoricalManualGraph($sif,$this->historical,$context);
            if(($pending=$this->pendingProof())!==null){
                Uc023PendingTpvTransfer::assertOrderLock($sif,$pending['order']);
                $proof=Uc023PendingTpvTransfer::observe($sif,$old,$this->scope['member_ids'][0],$this->scope['idpag'],$this->collection['amount'],true,$fresh);
                $fresh=self::supplementPending($this->historical,$fresh,$proof);
            }else{
                $proofs=Uc023HistoricalCommercialReconciliation::retirementProofs($sif,$fresh,$this->scope['member_ids'][0],$this->scope['idpag']);
                $fresh=Uc023HistoricalCommercialReconciliation::supplement($this->historical,$fresh,$proofs);
            }
        }else self::assertNoIntent($sif,$this->scope['member_ids'][0],$this->scope['idpag'],true);
        self::assertSameOperation($fresh,$this->operation);
    }

    public function historicalAddendum():?array
    {
        if($this->historical===null)return null;
        return ['base_sha256'=>self::immutableDigest($this->historical),
            'price'=>json_decode($this->operation['PRICE_SNAPSHOT_JSON'],true,32,JSON_THROW_ON_ERROR),
            'tax'=>json_decode($this->operation['TAX_SNAPSHOT_JSON'],true,32,JSON_THROW_ON_ERROR)];
    }

    /** Recovery overlays evidence only after binding the original immutable
     * historical row. The DB row itself is never rewritten. */
    public static function restoreHistorical(array $original,array $journal):array
    {
        $add=$journal['historical_addendum']??null;
        if(!is_array($add)||!is_string($add['base_sha256']??null)
            ||self::immutableDigest($original)!==$add['base_sha256']
            ||($journal['historical_base_sha256']??null)!==$add['base_sha256']
            ||!is_array($add['price']??null)||!is_array($add['tax']??null)
            ||($add['price']['schema']??null)!==self::SCHEMA
            ||($add['tax']['schema']??null)!==self::TAX_POLICY
            ||($add['price']['historical_base_sha256']??null)!==$add['base_sha256'])
            throw SifException::conflict('UC023 historical dispatch evidence differs');
        $original['PRICE_SNAPSHOT_JSON']=self::json($add['price']);
        $original['TAX_SNAPSHOT_JSON']=self::json($add['tax']);
        if(($journal['commercial_snapshot_sha256']??null)!==self::immutableDigest($original))
            throw SifException::conflict('UC023 historical effective digest differs');
        return $original;
    }

    public function assertOriginalDispatch(PDO $db,string $command,string $actor):void
    {
        if(!$db->inTransaction())throw SifException::conflict('UC023 original dispatch needs transaction');
        (new TransitionalEnrollmentPaymentProjection())->assertNoPending($db,[$this->scope['member_ids'][0]]);
        TransitionalProjectionIngress::assertNoForeignOwner($db,$this->scope['member_ids'][0]);
        $op=(new \Prisma\Sif\Repository\CommercialOperationRepository())->findByUuid($db,$this->operation['UUID_OPERATION'],true);
        if(!is_array($op))throw SifException::conflict('UC023 original commercial source missing');
        $this->assertPersisted($op);
        $rows=self::rows($db,"SELECT CHANGESET_JSON FROM sif_audit_event
            WHERE RESOURCE_TYPE='UC023_WORKSPACE_COMMAND' AND ACTION='DISPATCH' AND RESULT='REQUESTED'
                AND RESOURCE_ID=? AND REQUEST_ID=? AND BINARY ACTOR_ID=BINARY ?
                AND SOURCE_ENVIRONMENT='".ManualLinkedRuntime::auditEnvironment()."' AND SOURCE_CHANNEL='INTRANET'
                AND REASON_CODE='UC023_WORKSPACE_DISPATCH' LIMIT 2 FOR UPDATE",[$command,$command,$actor]);
        $journal=count($rows)===1?json_decode($rows[0]['CHANGESET_JSON'],true,32,JSON_THROW_ON_ERROR):null;
        if(!is_array($journal)||($journal['uuid_operation']??null)!==$this->operation['UUID_OPERATION']
            ||($journal['commercial_snapshot_sha256']??null)!==$this->digest()
            ||($journal['receipt_reference_hash']??null)!==hash('sha256',$this->collection['reference']))
            throw SifException::conflict('UC023 approved source is not the original dispatch');
        if($this->historical!==null)self::restoreHistorical($op,$journal);
    }

    public function digest():string { return self::immutableDigest($this->operation); }

    public static function immutableDigest(array $op):string
    {
        $fields=['UUID_OPERATION','IDEMPOTENCY_KEY','OPERATION_TYPE','SOURCE_CHANNEL','SOURCE_TYPE','SOURCE_ID',
            'PRODUCT_TYPE','PRODUCT_CODE','PRODUCT_EDITION','CLASSIFICATION','CLASSIFICATION_REASON','CURRENCY',
            'GROSS_AMOUNT','DISCOUNT_AMOUNT','NET_AMOUNT','PRICE_SNAPSHOT_JSON','TAX_SNAPSHOT_JSON'];
        $stable=[];
        foreach($fields as $key){
            if(!is_string($op[$key]??null))throw SifException::conflict('UC023 commercial digest field missing');
            $stable[$key]=in_array($key,['PRICE_SNAPSHOT_JSON','TAX_SNAPSHOT_JSON'],true)
                ?json_decode($op[$key],true,32,JSON_THROW_ON_ERROR):$op[$key];
        }
        return self::digestValue($stable);
    }

    /** Issuer calls this under its locked original operation before fiscal
     * numbering; it cannot switch to a different source after confirmation. */
    public function assertPersisted(array $row):void
    {
        if($this->historical===null){self::assertSameOperation($row,$this->operation);return;}
        if(self::immutableDigest($row)!==self::immutableDigest($this->historical)
            ||($row['STATUS']??null)!==($this->pendingIntent()!==null?'INTENT_CREATED':'READY_FOR_PAYMENT')
            ||(($row['UUID_INTENT']??null)?:null)!==$this->pendingIntent())
            throw SifException::conflict('UC023 historical original changed');
        foreach(['UUID_FACTURA','UUID_PAYMENT'] as $key)
            if(!in_array($row[$key]??null,[null,''],true))throw SifException::conflict('UC023 historical source already consumed');
    }

    public function effectivePersisted(array $row):array
    {
        $this->assertPersisted($row);
        return $this->operation;
    }


    /** Digest existing JSON semantically (MySQL may reorder object keys). */
    private static function assertSameOperation(array $actual,array $expected):void
    {
        foreach($expected as $key=>$v){
            if(in_array($key,['PRICE_SNAPSHOT_JSON','TAX_SNAPSHOT_JSON'],true)){
                if(self::digestValue(json_decode((string)($actual[$key]??''),true,32,JSON_THROW_ON_ERROR))
                    !==self::digestValue(json_decode($v,true,32,JSON_THROW_ON_ERROR)))
                    throw SifException::conflict('UC023 immutable commercial snapshot changed');
            }elseif(($actual[$key]??null)!==$v)throw SifException::conflict('UC023 immutable commercial identity changed');
        }
    }

    public static function assertNoIntent(PDO $db,int $id,int $idpag,bool $locked):void
    {
        if(self::rows($db,"SELECT UUID_INTENT FROM redsys_payment_intent WHERE IDPAG=?
            OR (SOURCE_TYPE IN ('CURS','USOC_ALUMNE') AND SOURCE_ID=?) LIMIT 1".($locked?' FOR UPDATE':''),
            [$idpag,(string)$id])!==[])
            throw SifException::conflict('UC023 existing TPV attempt requires canonical reconciliation, including retired attempts');
    }

    private static function assertTarget(PDO $sif,PDO $web,bool $unpaidRead=false):void
    {
        if((getenv('SIF_ENV')!=='development' && !ManualLinkedRuntime::active() && !($unpaidRead && TransitionalBusinessRuntime::enabled('MANUAL_UC004')))||$sif===$web
            ||$sif->query('SELECT DATABASE()')->fetchColumn()!==TransitionalBusinessRuntime::schema('sif')
            ||$web->query('SELECT DATABASE()')->fetchColumn()!==TransitionalBusinessRuntime::schema('web'))
            throw SifException::unavailable('UC023 producer requires isolated DEV targets');
    }
    private static function courseDay(mixed $v):string
    {
        if(!is_string($v)||!preg_match('/^(\d{4}-\d{2}-\d{2})(?: [0-9]{2}:[0-9]{2}:[0-9]{2})?$/D',$v,$m))
            throw SifException::conflict('UC023 reliable calendar date required');
        $d=\DateTimeImmutable::createFromFormat('!Y-m-d',$m[1],new \DateTimeZone('Europe/Madrid'));
        if(!$d||$d->format('Y-m-d')!==$m[1])throw SifException::conflict('UC023 invalid calendar date');
        return $m[1];
    }
    private static function amount(mixed $v):string
    {try{return ManualLinkedSettlementPolicy::money(ManualLinkedSettlementPolicy::cents($v));}
        catch(\DomainException){throw SifException::conflict('UC023 requires exact authoritative money');}}
    private static function json(array $v):string
    {return json_encode($v,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);}
    private static function canonical(array $v):array
    {if(!array_is_list($v))ksort($v,SORT_STRING);foreach($v as $k=>$x)if(is_array($x))$v[$k]=self::canonical($x);return $v;}
    private static function digestValue(mixed $v):string
    {if(!is_array($v))throw SifException::conflict('UC023 invalid frozen JSON');return hash('sha256',self::json(self::canonical($v)));}
    private static function rows(PDO $db,string $sql,array $args):array
    {$s=$db->prepare($sql);if(!$s||!$s->execute($args))throw SifException::unavailable('UC023 source read unavailable');
        try{return $s->fetchAll(PDO::FETCH_ASSOC);}finally{$s->closeCursor();}}
}
