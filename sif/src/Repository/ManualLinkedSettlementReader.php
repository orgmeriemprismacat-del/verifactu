<?php
declare(strict_types=1);

namespace Prisma\Sif\Repository;

use PDO;
use DomainException;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Domain\PaymentStatusCalculator;
use Prisma\Sif\Service\ManualLinkedSettlementPolicy as Policy;

/**
 * Read-only snapshot for manual linked settlement. All origins are resolved
 * independently; browser visibility, a shared IDPAG or a fiscal recipient
 * alone never proves a receipt belongs to the selected purchase.
 */
final class ManualLinkedSettlementReader
{
    private const FIELDS='ID,IDPAG,DNI,TIPUS_INSC,ANY,MES,CURS,Grup,`INSC CURS` AS ESTAT,LEFT(OBSERVACIONS,2000) AS MARKERS,
        CAST(A_PAGAR AS CHAR) AS NET,CAST(PAGAMENT AS CHAR) AS PAID,FACTURA_RELACIONADA';

    // Fixed phase labels for private diagnostics; no receipt data or SQL.
    private string $diagnosticPhase='INITIAL';
    public function diagnosticPhase():string { return $this->diagnosticPhase; }

    public function read(PDO $web,PDO $db,int $anchor,array $request,bool $includeCoverage=false):array
    {
        return $this->observe($web,$db,$anchor,$request,$includeCoverage,false);
    }

    /** In-transaction read for later ordinary-course issuance. The owner
     * sets READ COMMITTED before BEGIN and holds the shared enrollment FLOW.
     * Never commit/rollback the caller's transaction or use for PACK/GRUP. */
    public function readLockedCourse(PDO $web,PDO $db,int $anchor,array $request):array
    {
        if(!$db->inTransaction())throw new DomainException('Locked course read requires transaction');
        (new EnrollmentPaymentFlowLockRepository())->lockInscription($db,$anchor);
        return $this->observe($web,$db,$anchor,$request,true,true);
    }

    /** Shared caller has acquired all expected FLOW locks in numeric order.
     * Re-observe the entire family under the same SIF transaction. */
    public function readLockedShared(PDO $web,PDO $db,int $anchor,array $request,array $expectedIds,?string $directUc004Invoice=null):array
    {
        if(!$db->inTransaction()||$expectedIds===[]||!in_array($anchor,$expectedIds,true))
            throw new DomainException('Shared read requires owning family transaction');
        $relations=[];
        foreach($expectedIds as $id){
            if(!is_int($id)||$id<1)throw new DomainException('Invalid shared member');
            $relations[]=['source_type'=>'INSCRIPCIO','source_id'=>$id,'relation_type'=>'ORIGIN'];
        }
        (new EnrollmentPaymentFlowLockRepository())->lockRelations($db,$relations);
        $result=$this->observe($web,$db,$anchor,$request,true,true,true,$directUc004Invoice);
        if(!in_array($result['scope']['kind'],['PACK','GRUP'],true)||$result['scope']['member_ids']!==$expectedIds)
            throw new DomainException('Shared family changed under FLOW');
        return $result;
    }

    private function observe(PDO $web,PDO $db,int $anchor,array $request,bool $includeCoverage,bool $locked,bool $shared=false,?string $directUc004Invoice=null):array
    {
        $this->diagnosticPhase='INPUT';
        $request=Policy::request($request);
        if($anchor<1||$anchor>2147483647||$web===$db||$web->inTransaction()||$db->inTransaction()!==$locked)
            throw new DomainException('Invalid settlement scope');
        $this->diagnosticPhase='WEB_ROOT';
        $root=self::rows($web,'SELECT '.self::FIELDS.' FROM inscripcions WHERE ID=? LIMIT 2',[$anchor]);
        if(count($root)!==1)throw new DomainException('Unknown enrollment');
        $root=$root[0];$idpag=(int)$root['IDPAG'];
        $readMembers=static fn()=>self::rows($web,'SELECT '.self::FIELDS.' FROM inscripcions WHERE IDPAG=? ORDER BY ID LIMIT 501',[$idpag],500);
        $this->diagnosticPhase='WEB_MEMBERS';
        $members=$readMembers();$map=ManualInvoiceOriginalPricingReader::validateScope($root,$members);
        $kind=['I'=>'CURS','P'=>'PACK','G'=>'GRUP'][$root['TIPUS_INSC']];
        // C/X is excluded from current membership, not monetary/fiscal evidence.
        // A legacy paid amount or invoice reference on an excluded sibling
        // must be reconciled, rather than silently lost from the current scope.
        if($kind==='CURS')foreach($members as $member){
            if(in_array($member['ESTAT']??null,['C','X'],true)
                &&(Policy::cents($member['PAID']??null)!==0
                    ||!in_array(trim((string)($member['FACTURA_RELACIONADA']??'')),['','0'],true)))
                throw new DomainException('Cancelled sibling has unreconciled WEB fiscal/payment evidence');
        }
        $family=null;
        if($locked&&!$shared&&$kind!=='CURS')throw new DomainException('Locked course read excludes shared families');
        if($kind!=='CURS'){
            $this->diagnosticPhase='FAMILY';
            $family=(new EnrollmentFamilyHistoryEvidenceReader())->read($web,$db,$anchor,$directUc004Invoice);
            ManualInvoiceOriginalPricingReader::assertFamily($family,$members,$map);
        }
        $this->diagnosticPhase='WEB_AMOUNTS';
        $net=$paid=0;$legacy=[];$paidByMember=[];
        foreach($map as $id=>$row){
            $n=Policy::cents($row['NET']);$p=Policy::cents($row['PAID']);
            if($p>$n)throw new DomainException('Unreconciled WEB amounts');
            $net+=$n;$paid+=$p;$paidByMember[$id]=$p;
            $ref=trim((string)$row['FACTURA_RELACIONADA']);
            if(!in_array($ref,['','0'],true))$legacy[$id]=$ref;
        }
        $ids=array_keys($map);sort($ids,SORT_NUMERIC);
        // The PACK root relation identifies the actual frozen pack, not IDPAG.
        // Derive it from every selected member's immutable marker, independently
        // of the invoice. Do not accept an unrelated PACK with the same IDPAG.
        $packId=null;
        if($kind==='PACK'){
            foreach($members as $member){
                try{$marker=ManualInvoiceOriginalPricingReader::packMarkers($member['MARKERS'])['pack'];}
                catch(DomainException){$packId=null;break;}
                if($packId!==null&&$packId!==$marker)throw new DomainException('Mixed PACK origin');
                $packId=$marker;
            }
        }
        $scope=['kind'=>$kind,'idpag'=>$idpag,'member_ids'=>$ids,'net'=>Policy::money($net),'paid'=>Policy::money($paid)];
        // SIF observation under a single RR read-only transaction, no locks,
        // no persistent commands/outbox, no cross-database commit fiction.
        $this->diagnosticPhase='SIF_SNAPSHOT';
        if(!$locked&&$db->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY')===false)
            throw new DomainException('SIF snapshot isolation unavailable');
        if(!$locked&&!$db->beginTransaction())throw new DomainException('SIF snapshot unavailable');
        try {
            $marks=implode(',',array_fill(0,count($ids),'?'));
            $this->diagnosticPhase='SIF_RELATION_GRAPH';
            $related=self::rows($db,"SELECT DISTINCT BINARY UUID_FACTURA AS UUID_FACTURA FROM fact_rels
                WHERE (UPPER(SOURCE_TYPE) IN ('INSCRIPCIO','ENROLLMENT','CURS','COURSE') AND SOURCE_ID IN ($marks))
                   OR IDPAG=?
                UNION SELECT BINARY UUID_FACTURA AS UUID_FACTURA FROM factura_linia WHERE UPPER(SOURCE_TYPE) IN ('INSCRIPCIO','ENROLLMENT','CURS','COURSE') AND SOURCE_ID IN ($marks)
                UNION SELECT BINARY UUID_FACTURA AS UUID_FACTURA FROM invoice_before_payment_coverage WHERE SOURCE_ID IN ($marks) AND SOURCE_TYPE='INSCRIPCIO'
                UNION SELECT BINARY UUID_FACTURA AS UUID_FACTURA FROM commercial_course_invoice_coverage WHERE SOURCE_ID IN ($marks) AND SOURCE_TYPE='CURS'
                UNION SELECT BINARY UUID_FACTURA AS UUID_FACTURA FROM commercial_operation WHERE UUID_FACTURA IS NOT NULL AND
                ((SOURCE_TYPE='CURS' AND SOURCE_ID IN ($marks)) OR (SOURCE_TYPE='CURS_PAYMENT' AND SOURCE_ID LIKE CONCAT('ID_INSC:',?,'|IDPAG:%'))
                  OR (SOURCE_TYPE='GRUP_INVOICE' AND SOURCE_ID=?) OR (SOURCE_TYPE='PACK_PAYMENT' AND SOURCE_ID LIKE CONCAT(?,'|PACK:%')))
                UNION SELECT BINARY fl.UUID_FACTURA AS UUID_FACTURA FROM commercial_operation co
                  JOIN commercial_operation_line col ON col.UUID_OPERATION=co.UUID_OPERATION
                  JOIN operation_line_invoice_link oil ON oil.UUID_LINE=col.UUID_LINE
                  JOIN factura_linia fl ON fl.ID=oil.FACTURA_LINE_ID
                  WHERE (co.SOURCE_TYPE='CURS' AND co.SOURCE_ID IN ($marks))
                    OR (co.SOURCE_TYPE='CURS_PAYMENT' AND co.SOURCE_ID LIKE CONCAT('ID_INSC:',?,'|IDPAG:%'))
                    OR (co.SOURCE_TYPE='GRUP_INVOICE' AND co.SOURCE_ID=?)
                    OR (co.SOURCE_TYPE='PACK_PAYMENT' AND co.SOURCE_ID LIKE CONCAT(?,'|PACK:%'))
                LIMIT 201",array_merge($ids,[$idpag],$ids,$ids,$ids,$ids,[(string)$anchor,'IDPAG:'.$idpag,'IDPAG:'.$idpag],$ids,[(string)$anchor,'IDPAG:'.$idpag,'IDPAG:'.$idpag]),200);
            $invoiceIds=array_values(array_unique(array_map(static fn($r)=>self::uuid($r['UUID_FACTURA']??null),$related)));
            // FLOW serializes new enrollment writes. Lock the discovered durable
            // evidence as well, so invoice/payment writers cannot mutate the
            // existing graph between approval and the before-commit check.
            if($locked){
                sort($invoiceIds,SORT_STRING);
                foreach($invoiceIds as $invoice){
                    if(count(self::rows($db,'SELECT UUID_FACTURA FROM factura WHERE UUID_FACTURA=? FOR UPDATE',[$invoice],1))!==1)
                        throw new DomainException('Prior invoice disappeared');
                    self::rows($db,'SELECT UUID_FACTURA FROM fact_rels WHERE UUID_FACTURA=? LIMIT 501 FOR UPDATE',[$invoice]);
                    self::rows($db,'SELECT UUID_FACTURA FROM factura_linia WHERE UUID_FACTURA=? LIMIT 501 FOR UPDATE',[$invoice]);
                    self::rows($db,'SELECT UUID_FACTURA FROM invoice_before_payment_coverage WHERE UUID_FACTURA=? LIMIT 501 FOR UPDATE',[$invoice]);
                    self::rows($db,'SELECT UUID_FACTURA FROM commercial_course_invoice_coverage WHERE UUID_FACTURA=? LIMIT 501 FOR UPDATE',[$invoice]);
                    self::rows($db,'SELECT UUID_FACTURA FROM payment_allocation WHERE UUID_FACTURA=? LIMIT 501 FOR UPDATE',[$invoice]);
                    self::rows($db,'SELECT UUID_FACTURA FROM factura_registres WHERE UUID_FACTURA=? LIMIT 501 FOR UPDATE',[$invoice]);
                    self::rows($db,'SELECT UUID_FACTURA_RECTIFICADA FROM factura_rectificacio WHERE UUID_FACTURA_RECTIFICADA=? OR UUID_FACTURA_RECTIFICATIVA=? LIMIT 501 FOR UPDATE',[$invoice,$invoice]);
                }
                self::rows($db,'SELECT UUID_PAYMENT FROM payment_transaction WHERE IDPAG=? LIMIT 501 FOR UPDATE',[$idpag]);
                self::rows($db,"SELECT UUID_PAYMENT FROM enrollment_fund_movement WHERE ID_INSC_ORIGEN IN ($marks) OR ID_INSC_DESTI IN ($marks) LIMIT 2001 FOR UPDATE",array_merge($ids,$ids),2000);
            }
            $this->diagnosticPhase='SIF_RECEIPT';
            $receipt=$request['mode']==='NONE'?null:$this->receipt($db,$request,$ids,$invoiceIds,$scope,$packId);
            $this->diagnosticPhase='SIF_COVERAGE';
            $coverage=$receipt!==null?['state'=>'REVIEW']:
                $this->coverage($db,$ids,$invoiceIds,$scope,$paidByMember,$legacy,$packId);
            $this->diagnosticPhase='POLICY';
            $plan=Policy::decide($request,$scope,$coverage,$receipt);
            // An economic proposal alone is not a first-commercial admission.
            // Report the same barrier as UC023 before the fiscal editor opens.
            if($kind==='CURS'&&$scope['paid']==='0.00'&&$request['mode']==='TRANSFER'
                &&($plan['owner']??null)==='UC023'&&($plan['action']??null)==='ISSUE_INVOICE_FOR_UNBILLED_RECEIPT'){
                $this->diagnosticPhase='SIF_COVERAGE';
                $review=\Prisma\Sif\Service\Uc023ManualCommercialSnapshotProducer::firstOperationReview($db,$ids[0],$idpag,$request['amount']);
                if($review!==null)$plan['commercial_review']=$review;
            }
        }finally{
            if(!$locked&&$db->inTransaction()&&!$db->rollBack())throw new DomainException('SIF read transaction not closed');
        }
        $this->diagnosticPhase='WEB_RECHECK';
        if($readMembers()!==$members||($family!==null&&(new EnrollmentFamilyHistoryEvidenceReader())->read($web,$db,$anchor,$directUc004Invoice)!==$family)
            ||$readMembers()!==$members)throw new DomainException('Purchase changed during observation');
        return ['scope'=>$scope,'coverage_state'=>$coverage['state'],'plan'=>$plan]
            +($includeCoverage?['verified_coverage'=>$coverage['invoices']??[],'related_invoice_ids'=>$invoiceIds]:[]);
    }

    private function coverage(PDO $db,array $ids,array $invoiceIds,array $scope,array $paidByMember,array $legacy,?int $packId):array
    {
        $review=['state'=>'REVIEW'];$idpag=$scope['idpag'];
        // Legacy invoice references and historical changes are never negative
        // evidence of fiscal coverage. Do not approve a new F1 on this path.
        foreach($legacy as $id=>$ref){
            if(!preg_match('/^[1-9][0-9]{0,9}$/D',$ref))return $review;
            $matched=self::rows($db,"SELECT DISTINCT UUID_FACTURA FROM fact_rels
                WHERE SOURCE_TYPE IN ('INSCRIPCIO','ENROLLMENT') AND SOURCE_ID=? AND FACTURA_RELACIONADA=? LIMIT 2",[(string)$id,$ref],2);
            if(count($matched)!==1||!in_array(self::uuid($matched[0]['UUID_FACTURA']),$invoiceIds,true))return $review;
        }
        if($scope['kind']==='CURS'&&count($ids)===1&&count($invoiceIds)===1
            &&\Prisma\Sif\Service\GroupedUc004Coverage::isShared($db,$invoiceIds[0],false)){
            $uuid=$invoiceIds[0];$id=$ids[0];
            try{
                \Prisma\Sif\Service\GroupedUc004Coverage::assertMemberCollection($db,$uuid,$id,$idpag,
                    Policy::cents($scope['net']),$paidByMember[$id],false);
                $f=self::rows($db,"SELECT MIN(FISCAL_ORDER) AS ISSUE_ORDER FROM factura_registres WHERE UUID_FACTURA=? AND TIPUS_REGISTRE='ALTA'",[$uuid],1)[0]??null;
                if((int)($f['ISSUE_ORDER']??0)<1)return $review;
                return ['state'=>'RECONCILED_OBSERVATION','invoices'=>[['uuid_factura'=>$uuid,
                    'issue_order'=>(int)$f['ISSUE_ORDER'],'covered_amount'=>$scope['net'],'allocated_before'=>$scope['paid']]],
                    'shared_lines'=>[]];
            }catch(\Prisma\Sif\Exception\SifException $e){return $review;}
        }
        $marks=implode(',',array_fill(0,count($ids),'?'));
        $this->diagnosticPhase='SIF_FUNDS';
        $movements=self::rows($db,"SELECT UUID_PAYMENT,UUID_FACTURA,MOVEMENT_TYPE,ID_INSC_DESTI,IMPORT
            FROM ".HistoricalFundFiscalLinkRepository::fiscalSource($db)." WHERE ID_INSC_ORIGEN IN ($marks) OR ID_INSC_DESTI IN ($marks) LIMIT 2001",
            array_merge($ids,$ids),2000);
        $this->diagnosticPhase='SIF_SCOPE_RECEIPTS';
        $receipts=self::rows($db,'SELECT UUID_PAYMENT,ESTAT,TIPUS_MOVIMENT,IMPORT FROM payment_transaction WHERE IDPAG=? LIMIT 501',[$idpag],500);
        $found=[];foreach($receipts as $r){
            if($r['ESTAT']!=='CONFIRMED'||$r['TIPUS_MOVIMENT']!=='CHARGE')return $review;
            $u=self::uuid($r['UUID_PAYMENT']);if(isset($found[$u]))return $review;
            $found[$u]=['total'=>Policy::cents($r['IMPORT']),'allocated'=>0,'fund'=>0];
        }
        $coverage=[];$fundByMember=array_fill_keys($ids,0);$fundByInvoice=[];$allocByInvoice=[];
        foreach($movements as $m){
            if(($m['UUID_FACTURA']??null)===null||($m['UUID_PAYMENT']??null)===null)return $review;
            $p=self::uuid($m['UUID_PAYMENT']??null);$f=self::uuid($m['UUID_FACTURA']??null);
            $id=(int)$m['ID_INSC_DESTI'];$amount=Policy::cents($m['IMPORT']);
            if($m['MOVEMENT_TYPE']!=='EXTERNAL_ALLOCATION'||!isset($found[$p],$fundByMember[$id])
                ||!in_array($f,$invoiceIds,true)||$amount<=0)return $review;
            $fundByMember[$id]+=$amount;$found[$p]['fund']+=$amount;
            $fundByInvoice[$f][$p]=($fundByInvoice[$f][$p]??0)+$amount;
        }
        if($fundByMember!==$paidByMember)return $review;
        $this->diagnosticPhase='SIF_INVOICES';
        foreach($invoiceIds as $uuid){
            $f=self::rows($db,"SELECT ESTAT_FACTURA,TIPUS_FACTURA,TIPUS_SERIE,TOTAL,
                (SELECT MIN(FISCAL_ORDER) FROM factura_registres WHERE BINARY UUID_FACTURA=BINARY f.UUID_FACTURA AND TIPUS_REGISTRE='ALTA') AS ISSUE_ORDER,
                EXISTS(SELECT 1 FROM factura_rectificacio WHERE BINARY UUID_FACTURA_RECTIFICADA=BINARY f.UUID_FACTURA OR BINARY UUID_FACTURA_RECTIFICATIVA=BINARY f.UUID_FACTURA) AS RECTIFIED
                FROM factura f WHERE UUID_FACTURA=?",[$uuid],1)[0]??null;
            if(!$f||$f['ESTAT_FACTURA']!=='ISSUED'||$f['TIPUS_FACTURA']!=='F1'||$f['TIPUS_SERIE']!=='A'
                ||(string)$f['RECTIFIED']!=='0'||(int)$f['ISSUE_ORDER']<1||!$this->exactInvoice($db,$uuid,$scope,$packId))return $review;
            $total=Policy::cents($f['TOTAL']);$assigned=0;
            $alloc=self::rows($db,'SELECT UUID_PAYMENT,IMPORT_ASSIGNAT,TIPUS_ASSIGNACIO FROM payment_allocation WHERE UUID_FACTURA=? LIMIT 501',[$uuid],500);
            foreach($alloc as $a){
                $p=self::uuid($a['UUID_PAYMENT']);$amount=Policy::cents($a['IMPORT_ASSIGNAT']);
                if(!isset($found[$p])||!in_array($a['TIPUS_ASSIGNACIO'],['INVOICE_PAYMENT','INSTALLMENT_PAYMENT'],true)||$amount<=0)return $review;
                $assigned+=$amount;$found[$p]['allocated']+=$amount;
                $allocByInvoice[$uuid][$p]=($allocByInvoice[$uuid][$p]??0)+$amount;
            }
            $fund=$fundByInvoice[$uuid]??[];$assignedByReceipt=$allocByInvoice[$uuid]??[];
            ksort($fund);ksort($assignedByReceipt);
            if($fund!==$assignedByReceipt||$assigned>$total||$total<=0)return $review;
            $coverage[]=['uuid_factura'=>$uuid,'issue_order'=>(int)$f['ISSUE_ORDER'],'covered_amount'=>Policy::money($total),'allocated_before'=>Policy::money($assigned)];
        }
        foreach($found as $p)if($p['total']<=0||$p['allocated']!==$p['total']||$p['fund']!==$p['total'])return $review;
        // Shared allocation order is the canonical pending enrollment line
        // order, not invoice issue order. Cross-check all outstanding amounts
        // against the established shared receipt preview before using it.
        $sharedLines=[];
        if($scope['kind']!=='CURS'){
            $pending=[];
            foreach($coverage as $row){
                $out=Policy::cents($row['covered_amount'])-Policy::cents($row['allocated_before']);
                if($out>0)$pending[$row['uuid_factura']]=$out;
            }
            if($pending!==[]){
                $shared=(new \Prisma\Sif\Service\ManualSharedReceiptPreviewService())->preview($db,array_key_first($pending));
                if(($shared['source_type']??null)!==$scope['kind']||($shared['idpag']??null)!==$idpag
                    ||($shared['preview_only']??null)!==true)return $review;
                $seen=[];$sums=[];
                foreach($shared['pending_enrollment_lines']??[] as $line){
                    $f=$line['uuid_factura']??null;$id=$line['id_insc']??null;
                    $lineId=$line['invoice_line_id']??null;
                    if(!is_string($f)||!isset($pending[$f])||!is_int($id)||!in_array($id,$ids,true)
                        ||!is_int($lineId)||$lineId<=0||isset($seen[$lineId]))return $review;
                    $amount=Policy::cents($line['outstanding']??null);if($amount<=0)return $review;
                    $seen[$lineId]=true;$sums[$f]=($sums[$f]??0)+$amount;
                    $sharedLines[]=['uuid_factura'=>$f,'outstanding'=>Policy::money($amount)];
                }
                ksort($sums);ksort($pending);if($sums!==$pending)return $review;
            }
        }
        return ['state'=>'RECONCILED_OBSERVATION','invoices'=>$coverage,'shared_lines'=>$sharedLines];
    }

    private function exactInvoice(PDO $db,string $uuid,array $scope,?int $packId):bool
    {
        $relations=self::rows($db,'SELECT SOURCE_TYPE,SOURCE_ID,RELATION_TYPE,IDPAG FROM fact_rels WHERE UUID_FACTURA=? LIMIT 501',[$uuid],500);
        $lines=self::rows($db,'SELECT SOURCE_TYPE,SOURCE_ID,TOTAL,DESC_IMPORT FROM factura_linia WHERE UUID_FACTURA=? LIMIT 501',[$uuid],500);
        $invoice=self::rows($db,'SELECT TOTAL FROM factura WHERE UUID_FACTURA=?',[$uuid],1)[0]??null;
        return $invoice!==null&&self::invoiceGraphMatches($scope,$packId,$relations,$lines,$invoice['TOTAL']);
    }

    /** Validate origin roots, member relations and exact line sum together.
     * PACK/GRUP root is structural and is never an extra economic line. */
    public static function invoiceGraphMatches(array $scope,?int $packId,array $relations,array $lines,mixed $total):bool
    {
        if(!$relations||!$lines)return false;
        $ids=array_map('strval',$scope['member_ids']);$kind=$scope['kind'];$idpag=(string)$scope['idpag'];
        $origin=[];$products=[];$sum=0;$root=false;
        foreach($relations as $r){
            $type=$r['SOURCE_TYPE']??null;$id=(string)($r['SOURCE_ID']??'');
            if(($r['RELATION_TYPE']??null)!=='ORIGIN')return false;
            if(in_array($type,['PACK','GRUP'],true)){
                $expected=$kind==='PACK'?($packId===null?null:(string)$packId):($kind==='GRUP'?$idpag:null);
                if($root||$type!==$kind||$expected===null||$id!==$expected||(string)($r['IDPAG']??'')!==$idpag)return false;
                $root=true;continue;
            }
            if(!in_array($type,['INSCRIPCIO','ENROLLMENT'],true)||!in_array($id,$ids,true)
                ||isset($origin[(int)$id])
                ||(($r['IDPAG']??null)!==null&&(string)$r['IDPAG']!==$idpag))return false;
            $origin[(int)$id]=true;
        }
        foreach($lines as $l){
            $type=trim((string)$l['SOURCE_TYPE']);$id=trim((string)$l['SOURCE_ID']);
            if($type===''&&$id===''&&preg_match('/^-[0-9]+(?:\.[0-9]{1,2})?$/D',(string)$l['TOTAL'])
                &&Policy::cents(substr($l['TOTAL'],1))===Policy::cents($l['DESC_IMPORT'])){
                $sum-=Policy::cents(substr($l['TOTAL'],1));continue;
            }
            if(!in_array($type,['INSCRIPCIO','ENROLLMENT'],true)||!isset($origin[(int)$id])
                ||(string)(int)$id!==$id||Policy::cents($l['TOTAL'])<=0)return false;
            $products[(int)$id]=true;$sum+=Policy::cents($l['TOTAL']);
        }
        ksort($origin);ksort($products);
        // A shared installment retains the whole family in its ORIGIN relations,
        // but only materializes the products covered by that fraction.
        $family=array_fill_keys($scope['member_ids'],true);ksort($family);
        return $products!==[]&&($origin===$products||($kind!=='CURS'&&$root&&$origin===$family))
            &&$sum>0&&$sum===Policy::cents($total);
    }

    /** Receipt discovery only. A positive correction can be contextual to
     * an existing receipt; it cannot grant an invoice coverage candidate.
     * The historical terminal independently closes and verifies the full DAG. */
    private function receiptInvoiceMatches(PDO $db,string $f,array $invoiceIds,array $scope,?int $packId,bool $historical,?array &$corrections):bool
    {
        $row=self::rows($db,'SELECT TIPUS_FACTURA,TOTAL,ESTAT_FACTURA FROM factura WHERE UUID_FACTURA=?',[$f],1)[0]??null;
        if(!$row)return false;
        if($row['TIPUS_FACTURA']==='F1')return in_array($f,$invoiceIds,true)&&$this->exactInvoice($db,$f,$scope,$packId);
        if(!$historical||!in_array($row['TIPUS_FACTURA'],['R1','R3','R4'],true)
            ||!in_array($row['ESTAT_FACTURA'],['ISSUED','RECTIFIED'],true)
            ||\Prisma\Sif\Domain\DecimalAmount::cents($row['TOTAL'])<=0)return false;
        // Discover the same immutable DAG as the terminal, including
        // successive R parents. All original roots must belong to scope.
        $corrections??=\Prisma\Sif\Service\ManualHistoricalReceiptFamily::rectificationContext($db,$invoiceIds,false);
        if(!isset($corrections['documents'][$f]))return false;
        $found=false;
        foreach($corrections['roots'] as $root=>$children)if(in_array($f,$children,true)){
            if(!$this->exactInvoice($db,$root,$scope,$packId))return false;
            $found=true;
        }
        return $found;
    }

    private function receipt(PDO $db,array $request,array $ids,array $invoiceIds,array $scope,?int $packId):?array
    {
        $idpag=$scope['idpag'];$term=$request['reference'];$repo=new PaymentRepository(new UuidGenerator(),new PaymentStatusCalculator());
        $matches=[];
        $this->diagnosticPhase='SIF_RECEIPT_ALIASES';
        foreach(['reference','ds_order','provider_ref'] as $key){
            $r=$repo->findByExternalReceipt($db,[$key=>$term]);
            if($r!==null)$matches[self::uuid($r['UUID_PAYMENT'])]=$r;
        }
        if(preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/Di',$term))
            foreach(self::rows($db,'SELECT * FROM payment_transaction WHERE UUID_PAYMENT=? LIMIT 2',[$term],1) as $r)
                $matches[self::uuid($r['UUID_PAYMENT'])]=$r;
        if(!$matches)return null;
        $this->diagnosticPhase='SIF_RECEIPT_OWNERSHIP';
        // A collision or a receipt of another purchase aborts the whole
        // proposal. Never convert an inaccessible receipt into "not found".
        if(count($matches)!==1)throw new DomainException('Receipt requires reconciliation');
        $p=reset($matches);$uuid=self::uuid($p['UUID_PAYMENT']);
        // A bank receipt may explicitly own more than one independent
        // ordinary purchase. Expose a review-only aggregate, never a
        // payment candidate or a spendable local remainder. The historical
        // command separately verifies the whole graph and all fiscal caps.
        if($request['mode']==='EXISTING'&&$scope['kind']==='CURS'&&$p['IDPAG']===null
            &&$p['ESTAT']==='CONFIRMED'&&$p['TIPUS_MOVIMENT']==='CHARGE'&&$p['METODE']==='TRANSFERENCIA'&&$p['DS_ORDER']===null){
            $roots=self::rows($db,"SELECT ID_INSC_DESTI,MOVEMENT_TYPE,ID_INSC_ORIGEN,IMPORT,UUID_FACTURA,ID_FACTURA_LINIA
                FROM ".HistoricalFundFiscalLinkRepository::fiscalSource($db)." WHERE UUID_PAYMENT=? LIMIT 2001",[$uuid],2000);
            $members=[];$gross=0;$unlinked=0;$funds=[];
            foreach($roots as $root){
                $id=(int)$root['ID_INSC_DESTI'];$n=Policy::cents($root['IMPORT']);
                if($id<1||$n<=0||$root['MOVEMENT_TYPE']!=='EXTERNAL_ALLOCATION'||$root['ID_INSC_ORIGEN']!==null)
                    throw new DomainException('Mixed receipt requires reconciliation');
                $members[$id]=true;$gross+=$n;
                if($root['UUID_FACTURA']===null&&$root['ID_FACTURA_LINIA']===null)$unlinked+=$n;
                else{
                    $f=self::uuid($root['UUID_FACTURA']);
                    if((int)$root['ID_FACTURA_LINIA']<1)throw new DomainException('Mixed receipt fiscal line incomplete');
                    $funds[$f]=($funds[$f]??0)+$n;
                }
            }
            if(count($members)>1&&isset($members[$ids[0]])&&$gross===Policy::cents($p['IMPORT'])){
                $assigned=0;$byInvoice=[];
                foreach(self::rows($db,'SELECT UUID_FACTURA,IMPORT_ASSIGNAT FROM payment_allocation WHERE UUID_PAYMENT=? LIMIT 501',[$uuid],500) as $a){
                    $f=self::uuid($a['UUID_FACTURA']);$n=Policy::cents($a['IMPORT_ASSIGNAT']);
                    if($n<=0)throw new DomainException('Mixed receipt allocation amount invalid');
                    $assigned+=$n;$byInvoice[$f]=($byInvoice[$f]??0)+$n;
                }
                $attribution=self::receiptAttribution($gross,$byInvoice,$funds,$unlinked,$gross);
                // The gateway only publishes links found through UC007.
                ksort($byInvoice,SORT_STRING);$assignments=[];
                foreach($byInvoice as $f=>$n)$assignments[]=['uuid_factura'=>$f,'amount'=>Policy::money($n)];
                return ['method'=>$p['METODE'],'date'=>(string)$p['DATA_MOVIMENT'],'total'=>Policy::money($gross),'assigned'=>Policy::money($assigned),
                    'available'=>'0.00','attribution_state'=>$attribution,
                    'attributed_amount'=>Policy::money($gross),'unlinked_lots_amount'=>Policy::money($unlinked),
                    'invoice_assignments'=>$assignments,'mixed_purchase_receipt'=>true];
            }
        }
        if($p['ESTAT']!=='CONFIRMED'||$p['TIPUS_MOVIMENT']!=='CHARGE'||(string)$p['IDPAG']!==(string)$idpag
            ||!in_array($p['METODE'],['REDSYS','TRANSFERENCIA','MANUAL'],true)
            ||($request['mode']==='TPV'&&($p['METODE']!=='REDSYS'||$p['DS_ORDER']!==$term))
            ||($request['mode']==='TRANSFER'&&$p['METODE']!=='TRANSFERENCIA'))
            throw new DomainException('Receipt requires reconciliation');
        $total=Policy::cents($p['IMPORT']);$assigned=0;$byInvoice=[];$corrections=null;
        if(isset($request['amount'])&&Policy::cents($request['amount'])!==$total)
            throw new DomainException('Declared amount differs from existing receipt');
        if($request['mode']==='TPV'&&isset($request['date'])&&substr((string)$p['DATA_MOVIMENT'],0,10)!==$request['date'])
            throw new DomainException('Declared date differs from existing receipt');
        $alloc=self::rows($db,'SELECT UUID_FACTURA,IMPORT_ASSIGNAT FROM payment_allocation WHERE UUID_PAYMENT=? LIMIT 501',[$uuid],500);
        foreach($alloc as $a){
            $f=self::uuid($a['UUID_FACTURA']);
            if(!$this->receiptInvoiceMatches($db,$f,$invoiceIds,$scope,$packId,$request['mode']==='EXISTING',$corrections))throw new DomainException('Receipt requires reconciliation');
            $amount=Policy::cents($a['IMPORT_ASSIGNAT']);if($amount<=0)throw new DomainException('Receipt requires reconciliation');$assigned+=$amount;
            $byInvoice[$f]=($byInvoice[$f]??0)+$amount;
        }
        // A historical invoice payment can be established by the original
        // fiscal allocations even before its enrollment lots were migrated.
        // Never fabricate lots or expose a remainder as available. With no
        // exact fiscal allocation, enrollment attribution remains mandatory.
        $this->diagnosticPhase='SIF_RECEIPT_LOTS';
        $lots=self::rows($db,'SELECT MOVEMENT_TYPE,ID_INSC_ORIGEN,ID_INSC_DESTI,UUID_FACTURA,ID_FACTURA_LINIA,IMPORT
            FROM '.HistoricalFundFiscalLinkRepository::fiscalSource($db).' WHERE UUID_PAYMENT=? LIMIT 2001',[$uuid],2000);
        $attributed=0;$fundByInvoice=[];$unlinked=0;
        foreach($lots as $lot){
            $id=(int)$lot['ID_INSC_DESTI'];$amount=Policy::cents($lot['IMPORT']);
            if($lot['MOVEMENT_TYPE']!=='EXTERNAL_ALLOCATION'||(int)$lot['ID_INSC_ORIGEN']!==0
                ||!in_array($id,$ids,true)||$amount<=0)
                throw new DomainException('Receipt requires reconciliation');
            $attributed+=$amount;
            if($lot['UUID_FACTURA']===null&&$lot['ID_FACTURA_LINIA']===null){$unlinked+=$amount;continue;}
            $f=self::uuid($lot['UUID_FACTURA']);$lineId=(int)$lot['ID_FACTURA_LINIA'];
            if($lineId<=0||!$this->receiptInvoiceMatches($db,$f,$invoiceIds,$scope,$packId,$request['mode']==='EXISTING',$corrections))
                throw new DomainException('Receipt lot has foreign fiscal linkage');
            if(isset($corrections['documents'][$f])){
                $line=\Prisma\Sif\Service\ManualHistoricalRectifiedContext::lines($db,$f,$corrections['documents'][$f]['frozen'],false)[$lineId]??null;
                if(!$line||$line['id_insc']!==$id||$amount>$line['net_cents'])
                    throw new DomainException('Receipt lot has foreign rectified enrollment line');
            }else{
                $line=self::rows($db,'SELECT SOURCE_TYPE,SOURCE_ID,UUID_FACTURA FROM factura_linia WHERE ID=?',[$lineId],1)[0]??null;
                if(!$line||$line['UUID_FACTURA']!==$f||!in_array($line['SOURCE_TYPE'],['INSCRIPCIO','ENROLLMENT'],true)
                    ||(string)$line['SOURCE_ID']!==(string)$id)throw new DomainException('Receipt lot has foreign enrollment line');
            }
            $fundByInvoice[$f]=($fundByInvoice[$f]??0)+$amount;
        }
        $attribution=self::receiptAttribution($total,$byInvoice,$fundByInvoice,$unlinked,$attributed);
        ksort($byInvoice,SORT_STRING);
        $allocations=[];foreach($byInvoice as $f=>$n)$allocations[]=['uuid_factura'=>$f,'amount'=>Policy::money($n)];
        return ['method'=>$p['METODE'],'date'=>(string)$p['DATA_MOVIMENT'],'total'=>Policy::money($total),
            'assigned'=>Policy::money($assigned),'available'=>'0.00','attribution_state'=>$attribution,
            'attributed_amount'=>Policy::money($attributed),'unlinked_lots_amount'=>Policy::money($unlinked),'invoice_assignments'=>$allocations];
    }

    /** Exact fiscal assignment evidence and economic attribution are separate.
     * None of these states authorizes spending or re-recording a receipt. */
    public static function receiptAttribution(int $total,array $assigned,array $funds,int $unlinked,int $attributed):string
    {
        $allocated=array_sum($assigned);ksort($assigned);ksort($funds);
        if($total<=0||$allocated>$total||$attributed>$total||$unlinked<0||$unlinked+array_sum($funds)!==$attributed)
            throw new DomainException('Receipt totals inconsistent');
        if($attributed===$total&&$funds===$assigned&&$unlinked===$total-$allocated)
            return $unlinked>0?'UNLINKED_ORIGINAL_LOTS':'RECONCILED_ORIGINAL_LOTS';
        if($allocated>0&&$attributed===0)return 'HISTORICAL_FISCAL_ONLY';
        if($attributed===$total)return 'LOT_ASSIGNMENT_REVIEW';
        if($allocated>0)return 'HISTORICAL_PARTIAL_EVIDENCE';
        throw new DomainException('Receipt ownership not verified');
    }

    private static function uuid(mixed $v):string
    {
        if(!is_string($v)||!preg_match('/^[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}$/Di',$v))throw new DomainException('Invalid fiscal identity');
        return strtolower($v);
    }

    private static function rows(PDO $db,string $sql,array $args,int $limit=500):array
    {
        $s=$db->prepare($sql);
        if(!$s||!$s->execute($args))throw new DomainException('Settlement evidence unavailable');
        try{$rows=$s->fetchAll(PDO::FETCH_ASSOC);if($s->errorCode()!=='00000'||count($rows)>$limit)throw new DomainException('Incomplete settlement evidence');return $rows;}
        finally{$s->closeCursor();}
    }
}
