<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Domain\DecimalAmount;

/** Exact independently approved multi-document fiscal handoff. No new fiscal rule
 * or issuer; each R must be the native UC074/005 terminal, each F1 already frozen. */
final class TransitionalCourseChangeMultiFiscalHandoff
{
    public const SCHEMA='UC071_MULTI_FISCAL_HANDOFF_V1';
    public const RESERVE_SCHEMA='UC071_MULTI_FISCAL_HANDOFF_V2';
    public const UNFUNDED_SCHEMA='UC071_MULTI_FISCAL_HANDOFF_V3';
    public const FEE_SCHEMA='UC071_MULTI_FISCAL_HANDOFF_V4';
    public const FEE_UNFUNDED_SCHEMA='UC071_MULTI_FISCAL_HANDOFF_V5';

    public const PARTIAL_FEE_SCHEMA='UC071_MULTI_FISCAL_HANDOFF_V6';
    public const PARTIAL_MIXED_SCHEMA='UC071_MULTI_FISCAL_HANDOFF_V7';

    public static function isPartialFeeSchema(mixed $schema):bool
    {return in_array($schema,[self::PARTIAL_FEE_SCHEMA,self::PARTIAL_MIXED_SCHEMA],true);}

    public static function isFeeSchema(mixed $schema):bool
    {return in_array($schema,[self::FEE_SCHEMA,self::FEE_UNFUNDED_SCHEMA,self::PARTIAL_FEE_SCHEMA,self::PARTIAL_MIXED_SCHEMA],true);}
    private const TABLE='course_change_fiscal_effect_document';
    private static function need(bool $ok):void
    {if(!$ok)throw new \DomainException('REVIEW: UC071 multi-document fiscal handoff differs');}
    public static function isMulti(array $d):bool
    {return in_array($d['schema']??null,[self::SCHEMA,self::RESERVE_SCHEMA,self::UNFUNDED_SCHEMA,self::FEE_SCHEMA,self::FEE_UNFUNDED_SCHEMA,self::PARTIAL_FEE_SCHEMA,self::PARTIAL_MIXED_SCHEMA],true);}

    /** Canonical explicit documents and exact source/destination pair set.
     * Each replacement is counted once even when several originals fund it. */
    public static function envelope(array $a):array
    {
        $d=$a['fiscal_documents']??null;
        $feeBearing=self::isFeeSchema($d['schema']??null);
        $partial=self::isPartialFeeSchema($d['schema']??null);
        $price=$a['amounts']['price']??null;
        $fees=null;
        if($feeBearing){
            $fees=TransitionalCourseChangeFiscalResolution::feePlan($a);
            self::need($fees!==null&&($partial?TransitionalCourseChangeFiscalResolution::isPartialMulti($a):(($a['fiscal_issue_plan']['schema']??null)===match($d['schema']){
                self::FEE_SCHEMA=>TransitionalCourseChangeFiscalProducer::FEE_SCHEMA,
                self::FEE_UNFUNDED_SCHEMA=>TransitionalCourseChangeFiscalProducer::FEE_UNFUNDED_SCHEMA})));
            $price=$fees['total'];
        }else self::need(($a['amounts']['fee']??0)===0);
        self::need(($a['fiscal_action']??null)==='RECTIFY_AND_REISSUE'&&($a['requires_invoice_scope']??null)===true
            &&is_array($d)&&self::isMulti($d)&&count($d)===(match($d['schema']){self::SCHEMA=>3,self::RESERVE_SCHEMA=>4,self::UNFUNDED_SCHEMA=>5,self::FEE_SCHEMA=>5,self::FEE_UNFUNDED_SCHEMA=>6,self::PARTIAL_FEE_SCHEMA=>4,self::PARTIAL_MIXED_SCHEMA=>5})&&is_int($price)&&$price>0&&$price<=999999999999);
        $corrections=$d['corrections']??null;$replacements=$d['replacements']??null;
        self::need(is_array($corrections)&&!array_is_list($corrections)&&count($corrections)>=1&&count($corrections)<=64
            &&is_array($replacements)&&!array_is_list($replacements)&&count($replacements)>=1&&count($replacements)<=64
            &&($feeBearing?count($replacements)===1:(count($corrections)>1||count($replacements)>1)));
        if($partial){
            $originals=array_keys($corrections);sort($originals,SORT_STRING);
            self::need($originals===TransitionalCourseChangeFiscalResolution::partialMultiOriginals($a));
        }
        $ids=[];$seenClass=[];$total=0;
        foreach($corrections as $o=>$c){
            self::need(CourseReceiptOwnershipJournal::uuid($o)&&is_array($c)&&count($c)===2
                &&CourseReceiptOwnershipJournal::uuid($c['rectification_invoice_uuid']??null)
                &&CourseReceiptOwnershipJournal::uuid($c['classification_event_uuid']??null));
            $r=$c['rectification_invoice_uuid'];$k=$c['classification_event_uuid'];
            self::need($o!==$r&&!isset($ids[$o])&&!isset($ids[$r])&&!isset($seenClass[$k]));
            $ids[$o]=$ids[$r]=true;$seenClass[$k]=true;
        }
        foreach($replacements as $n=>$cents){
            self::need(CourseReceiptOwnershipJournal::uuid($n)&&!isset($ids[$n])&&is_int($cents)&&$cents>0&&$cents<=$price-$total);
            $ids[$n]=true;$total+=$cents;
        }
        self::need($total===$price&&array_intersect_key($ids,$seenClass)===[]);
        $pairs=[];$covered=[];$usage=[];
        foreach(TransitionalCourseChangeScopedTransfer::scope($a) as $lot=>$m){
            $o=$m['source_invoice'];$n=$m['destination_invoice'];$cents=$a['parts'][$lot]??null;
            self::need(isset($corrections[$o],$replacements[$n])&&is_int($cents)&&$cents>0
                &&$cents<=$replacements[$n]-($usage[$n]??0));
            $usage[$n]=($usage[$n]??0)+$cents;$covered[$o]=true;
            $pairs[$o][$n]=true;
        }
        // A reserve-only original is allowed only with its exact signed
        // physical receipt mapping, never with an inferred economic pair.
        $reserve=[];$unfunded=[];
        if ($d['schema']!==self::SCHEMA&&!$partial) {
            $plan=$a['fiscal_issue_plan']??null;$map=$d['reserve_by_lot']??null;
            self::need(is_array($plan)&&is_array($map));
            $reserve=TransitionalCourseChangeFiscalProducer::reserveScope($a,$plan);
            ksort($map,SORT_STRING);
            self::need(($reserve!==[]||in_array($d['schema'],[self::UNFUNDED_SCHEMA,self::FEE_SCHEMA,self::FEE_UNFUNDED_SCHEMA],true))&&$map===$reserve);
            foreach($reserve as $lot=>$invoice) {
                self::need(isset($corrections[$invoice]));
                $covered[$invoice]=true;
            }
            $unfunded=TransitionalCourseChangeFiscalProducer::unfundedScope($plan);
            if(in_array($d['schema'],[self::UNFUNDED_SCHEMA,self::FEE_UNFUNDED_SCHEMA],true)) {
                self::need($unfunded!==[]&&($d['unfunded_originals']??null)===$unfunded);
                foreach($unfunded as $invoice) {
                    self::need(isset($corrections[$invoice])&&!isset($covered[$invoice]));
                    $covered[$invoice]=true;
                }
            } else self::need($unfunded===[]&&!array_key_exists('unfunded_originals',$d));
        } elseif($d['schema']===self::PARTIAL_MIXED_SCHEMA){
            $unfunded=TransitionalCourseChangeFiscalResolution::partialMultiUnfunded($a);
            self::need(!array_key_exists('reserve_by_lot',$d)&&$unfunded!==[]&&($d['unfunded_originals']??null)===$unfunded);
            foreach($unfunded as $invoice){
                self::need(isset($corrections[$invoice])&&!isset($covered[$invoice]));
                $covered[$invoice]=true;
            }
        } else self::need(!array_key_exists('reserve_by_lot',$d)&&!array_key_exists('unfunded_originals',$d));
        self::need(array_diff_key($corrections,$covered)===[]&&array_diff_key($replacements,$usage)===[]);
        foreach($pairs as &$v){ksort($v,SORT_STRING);$v=array_keys($v);}unset($v);
        ksort($pairs,SORT_STRING);ksort($corrections,SORT_STRING);ksort($replacements,SORT_STRING);
        foreach($corrections as &$v)ksort($v,SORT_STRING);unset($v);
        $out=['schema'=>$d['schema'],'corrections'=>$corrections,'replacements'=>$replacements,'pairs'=>$pairs];
        if($d['schema']!==self::SCHEMA&&!$partial)$out['reserve_by_lot']=$reserve;
        if($unfunded!==[])$out['unfunded_originals']=$unfunded;
        if($feeBearing){
            $feeScope=['course_cents'=>$fees['price'],'fee_cents'=>$fees['increment']];
            if($partial){
                $feeScope+=['transferred_cents'=>$a['amounts']['paid'],
                    'fee_transfer_cents'=>TransitionalCourseChangeFiscalResolution::courseFirst($fees['price'],$fees['increment'],$a['amounts']['paid'])['fee_paid'],
                    'destination_idpag'=>$a['baseline'][$a['destination']]['idpag']??null];
                self::need(self::feeScopeMatches($d,$price));
            }
            self::need(is_array($d['fee_scope']??null)&&TransitionalCourseChangeEventBinding::digest($d['fee_scope'])===TransitionalCourseChangeEventBinding::digest($feeScope)
                &&array_sum($usage)===($partial?$feeScope['transferred_cents']:$price));
            $out['fee_scope']=$feeScope;
        }else self::need(!array_key_exists('fee_scope',$d));
        return $out;
    }

    /** Durable facts are re-derived under invoice row locks, not accepted from
     * an HTTP request or a stale fiscal preview. */
    public static function facts(PDO $db,array $d,int $origin,int $target,int $price,bool $historical=false):array
    {
        self::need($db->inTransaction()&&getenv('SIF_ENV')==='development'&&self::isMulti($d)
            &&$origin>0&&$target>0&&$origin!==$target&&array_sum($d['replacements'])===$price);
        $ids=array_keys($d['corrections']);
        foreach($d['corrections'] as $c)$ids[]=$c['rectification_invoice_uuid'];
        $ids=array_merge($ids,array_keys($d['replacements']));sort($ids,SORT_STRING);
        $docs=[];
        foreach($ids as $id)$docs[$id]=TransitionalCourseChangeFiscalHandoff::document($db,$id);
        $rectifiedReplacements=[];
        if($historical) foreach($d['replacements'] as $invoice=>$_){
            if($docs[$invoice]['ESTAT_FACTURA']!=='RECTIFIED')continue;
            $docs[$invoice]=TransitionalCourseChangeFiscalHandoff::historicalReplacement($db,$docs[$invoice]);
            $rectifiedReplacements[$invoice]=true;
        }
        self::assertSourceSet($db,$origin,array_keys($d['corrections']));
        self::assertSourceSet($db,$target,array_keys($d['replacements']));
        $reserve=$d['reserve_by_lot']??[];
        $unfunded=$d['unfunded_originals']??[];
        self::need(is_array($reserve)&&is_array($unfunded)&&array_is_list($unfunded)&&count($reserve)<=256
            &&(match($d['schema']){self::SCHEMA=>$reserve===[]&&$unfunded===[],
                self::RESERVE_SCHEMA=>$reserve!==[]&&$unfunded===[],
                self::UNFUNDED_SCHEMA=>$unfunded!==[]&&count($unfunded)<64,
                self::FEE_SCHEMA=>$unfunded===[]&&count($d['replacements'])===1,
                self::FEE_UNFUNDED_SCHEMA=>$unfunded!==[]&&count($unfunded)<64&&count($d['replacements'])===1,
                self::PARTIAL_FEE_SCHEMA=>$unfunded===[]&&$reserve===[]&&count($d['replacements'])===1&&count($d['corrections'])>=2,
                self::PARTIAL_MIXED_SCHEMA=>$unfunded!==[]&&count($unfunded)<count($d['corrections'])&&$reserve===[]&&count($d['replacements'])===1&&count($d['corrections'])>=2&&count($d['corrections'])<=16}));
        $partial=self::isPartialFeeSchema($d['schema']);
        if($partial){
            self::assertOrdinaryDocumentSet($db,$origin,array_keys($d['corrections']));
            self::assertOrdinaryDocumentSet($db,$target,array_keys($d['replacements']));
        }
        $feeBearing=self::isFeeSchema($d['schema']);
        if($feeBearing) self::need(self::feeScopeMatches($d,$price));
        else self::need(!array_key_exists('fee_scope',$d));
        $unfundedFacts=[];
        $sorted=$unfunded;sort($sorted,SORT_STRING);
        self::need($unfunded===$sorted&&count(array_unique($unfunded,SORT_REGULAR))===count($unfunded));
        foreach($unfunded as $id){
            self::need(CourseReceiptOwnershipJournal::uuid($id)&&isset($d['corrections'][$id])
                &&!isset($d['pairs'][$id])&&!in_array($id,$reserve,true));
            $unfundedFacts[$id]=TransitionalCourseChangeFiscalHandoff::assertUnfundedOriginalLocked($db,$id,$origin,true);
        }
        $reservedOriginals=[];
        // Read the exact physical root even after the reserve is later
        // consumed by V5. The original payment/lot does not change.
        foreach($reserve as $lot=>$invoice){
            self::need(CourseReceiptOwnershipJournal::uuid($lot)&&isset($d['corrections'][$invoice]));
            $rows=RefundRegistrationSql::rows($db,'SELECT MOVEMENT_TYPE,ID_INSC_ORIGEN,ID_INSC_DESTI,UUID_FACTURA,
                UUID_PAYMENT,ID_FACTURA_LINIA,IMPORT,CURRENCY FROM enrollment_fund_movement
                WHERE UUID_MOVEMENT=? LIMIT 2 FOR UPDATE',[$lot]);
            self::need(count($rows)===1);
            $m=$rows[0];
            self::need($m['MOVEMENT_TYPE']==='EXTERNAL_ALLOCATION'&&$m['ID_INSC_ORIGEN']===null
                &&(string)$m['ID_INSC_DESTI']===(string)$origin&&$m['UUID_FACTURA']===$invoice
                &&CourseReceiptOwnershipJournal::uuid($m['UUID_PAYMENT'])&&(int)$m['ID_FACTURA_LINIA']>0
                &&DecimalAmount::cents($m['IMPORT'])>0&&$m['CURRENCY']==='EUR');
            $reservedOriginals[$invoice]=true;
        }
        if($d['schema']===self::PARTIAL_MIXED_SCHEMA){
            $funded=array_diff_key($d['corrections'],array_fill_keys($unfunded,true));
            self::need(array_diff_key($funded,$d['pairs'])===[]&&array_diff_key($d['pairs'],$funded)===[]);
            $total=0;
            foreach($funded as $id=>$_)$total+=DecimalAmount::cents($docs[$id]['TOTAL']);
            self::need($total===$d['fee_scope']['transferred_cents']);
        }
        $firstReplacement=array_key_first($d['replacements']);
        $audits=[];$links=[];
        foreach($d['corrections'] as $o=>$c){
            $r=$c['rectification_invoice_uuid'];
            TransitionalCourseChangeFiscalHandoff::source($db,$o,$origin);
            $pairs=$d['pairs'][$o]??[];
            if ($pairs===[]) {
                self::need(isset($reservedOriginals[$o])||in_array($o,$unfunded,true));
                TransitionalCourseChangeFiscalHandoff::assertFullCorrection($docs[$o],$docs[$r]);
                // Same fiscal recipient, not a synthetic transfer pair.
                TransitionalCourseChangeFiscalHandoff::assertSameHolder($docs[$o],$docs[$firstReplacement]);
            } else foreach($pairs as $n)
                TransitionalCourseChangeFiscalHandoff::assertFullDifference($docs[$o],$docs[$r],$docs[$n],$d['replacements'][$n]);
            $rows=RefundRegistrationSql::rows($db,'SELECT UUID_FACTURA_RECTIFICATIVA,MODE_RECTIFICACIO FROM factura_rectificacio
                WHERE UUID_FACTURA_RECTIFICADA=? LIMIT 2 FOR UPDATE',[$o]);
            self::need(count($rows)===1);
            $inverse=RefundRegistrationSql::rows($db,'SELECT UUID_FACTURA_RECTIFICADA FROM factura_rectificacio
                WHERE UUID_FACTURA_RECTIFICATIVA=? LIMIT 2 FOR UPDATE',[$r]);
            TransitionalCourseChangeFiscalHandoff::assertSingleDifferenceRelation($rows[0],$inverse,$o,$r);
            self::assertTerminalDocument($db,$r);
            $links[$o]=$rows[0];
            $audits[$o]=TransitionalCourseChangeFiscalHandoff::rectificationAudit($db,$o,$r,$c['classification_event_uuid']);
        }
        foreach($d['replacements'] as $n=>$cents){
            TransitionalCourseChangeFiscalHandoff::source($db,$n,$target);
            if(!isset($rectifiedReplacements[$n])) self::assertTerminalDocument($db,$n);
            self::need(DecimalAmount::cents($docs[$n]['TOTAL'])===$cents);
        }
        $facts=$d+['audits'=>$audits,'documents_sha256'=>TransitionalCourseChangeEventBinding::digest([$docs,$links])];
        if($feeBearing){
            $invoice=array_key_first($d['replacements']);
            $lines=RefundRegistrationSql::rows($db,'SELECT ID,CONCEPTE,TOTAL,DESC_IMPORT,SOURCE_TYPE,SOURCE_ID,IMPORT_BASE
                FROM factura_linia WHERE UUID_FACTURA=? ORDER BY ID LIMIT 22 FOR UPDATE',[$invoice]);
            $facts['fee_line_id']=TransitionalCourseChangeFiscalResolution::identifyFeeLine($lines,$target,
                $d['fee_scope']['course_cents'],$d['fee_scope']['fee_cents'],true);
            if($partial){
                $scope=$d['fee_scope'];
                if(!isset($rectifiedReplacements[$invoice])) {
                    $facts['course_line_id']=TransitionalCourseChangeFiscalResolution::assertCollectibleFeeInvoice($db,$invoice,$target,
                        $scope['course_cents'],$scope['fee_cents'],$facts['fee_line_id']);
                }else {
                    $facts['course_line_id']=TransitionalCourseChangeFiscalResolution::assertFeeLines($lines,$target,
                        $scope['course_cents'],$scope['fee_cents'],$facts['fee_line_id'],true);
                }
                TransitionalCourseChangeFiscalResolution::assertPriorIssueConfirmation($db,$invoice);
                $identity=RefundRegistrationSql::rows($db,"SELECT IDPAG FROM fact_rels WHERE UUID_FACTURA=? AND RELATION_TYPE='ORIGIN' FOR UPDATE",[$invoice]);
                self::need(count($identity)===1&&(int)$identity[0]['IDPAG']===$scope['destination_idpag']);
            }
            $facts['fee_lines_sha256']=TransitionalCourseChangeEventBinding::digest($lines);
        }
        if($unfundedFacts!==[])$facts['unfunded_sha256']=TransitionalCourseChangeEventBinding::digest($unfundedFacts);
        return $facts;
    }

    /** The sealed fiscal amount covers tuition and the independently
     * approved, separate management-fee line. It is not a second balance. */
    public static function feeScopeMatches(array $d,int $total):bool
    {
        $scope=$d['fee_scope']??null;
        $partial=self::isPartialFeeSchema($d['schema']??null);
        return self::isFeeSchema($d['schema']??null)&&is_array($scope)&&count($scope)===($partial?5:2)
            &&is_int($scope['course_cents']??null)&&$scope['course_cents']>0
            &&is_int($scope['fee_cents']??null)&&$scope['fee_cents']>0
            &&$scope['course_cents']+$scope['fee_cents']===$total
            &&is_array($d['replacements']??null)&&count($d['replacements'])===1
            &&array_sum($d['replacements'])===$total
            &&(!$partial||(is_int($scope['transferred_cents']??null)&&$scope['transferred_cents']>0
                &&$scope['transferred_cents']<$total&&is_int($scope['destination_idpag']??null)&&$scope['destination_idpag']>0
                &&$scope['destination_idpag']<=2147483647
                &&($scope['fee_transfer_cents']??null)===TransitionalCourseChangeFiscalResolution::courseFirst(
                    $scope['course_cents'],$scope['fee_cents'],$scope['transferred_cents'])['fee_paid']));
    }

    public static function assertSourceSet(PDO $db,int $id,array $expected):void
    {
        // Restrict to complete dedicated ordinary F1 families: not a shared
        // PACK/GRUP invoice, historical unlinked document or omitted F1.
        $found=RefundRegistrationSql::rows($db,"SELECT f.UUID_FACTURA FROM factura f WHERE f.TIPUS_FACTURA='F1'
            AND (EXISTS (SELECT 1 FROM fact_rels r WHERE r.UUID_FACTURA=f.UUID_FACTURA AND r.SOURCE_TYPE='INSCRIPCIO'
                AND r.SOURCE_ID=? AND (r.RELATION_TYPE='ORIGIN' OR r.RELATION_TYPE IS NULL))
                OR EXISTS (SELECT 1 FROM factura_linia l WHERE l.UUID_FACTURA=f.UUID_FACTURA
                    AND l.SOURCE_TYPE='INSCRIPCIO' AND l.SOURCE_ID=?))
            ORDER BY f.UUID_FACTURA LIMIT 65 FOR UPDATE",[(string)$id,(string)$id]);
        sort($expected,SORT_STRING);
        self::need(array_column($found,'UUID_FACTURA')===$expected);
        foreach($expected as $doc){
            self::need(RefundRegistrationSql::rows($db,"SELECT ID FROM factura_linia WHERE UUID_FACTURA=?
                AND SOURCE_TYPE='INSCRIPCIO' AND (SOURCE_ID IS NULL OR SOURCE_ID<>?) LIMIT 1 FOR UPDATE",[$doc,(string)$id])===[]);
            self::need(RefundRegistrationSql::rows($db,"SELECT ID FROM fact_rels WHERE UUID_FACTURA=?
                AND SOURCE_TYPE='INSCRIPCIO' AND (SOURCE_ID IS NULL OR SOURCE_ID<>?) LIMIT 1 FOR UPDATE",[$doc,(string)$id])===[]);
        }
    }

    /** NEW native plans correct only dedicated F1s. Repeat the broader
     * ordinary document inventory under writer locks: F2/F3 or an F1 with a
     * non-ORIGIN enrollment relation may not be omitted from the signed
     * family. Existing PREPARED replay keeps its original contract. */
    public static function assertOrdinaryDocumentSet(PDO $db,int $id,array $expected):void
    {
        self::need($db->inTransaction()&&$id>0&&count($expected)<=64);
        $rows=RefundRegistrationSql::rows($db,"SELECT f.UUID_FACTURA FROM factura f
            WHERE f.TIPUS_FACTURA IN ('F1','F2','F3')
            AND (EXISTS (SELECT 1 FROM fact_rels r WHERE r.UUID_FACTURA=f.UUID_FACTURA
                AND r.SOURCE_TYPE='INSCRIPCIO' AND r.SOURCE_ID=?)
                OR EXISTS (SELECT 1 FROM factura_linia l WHERE l.UUID_FACTURA=f.UUID_FACTURA
                AND l.SOURCE_TYPE='INSCRIPCIO' AND l.SOURCE_ID=?))
            ORDER BY f.UUID_FACTURA LIMIT 65 FOR UPDATE",[(string)$id,(string)$id]);
        sort($expected,SORT_STRING);
        self::need(array_column($rows,'UUID_FACTURA')===$expected);
    }

    private static function assertTerminalDocument(PDO $db,string $id):void
    {
        self::need(RefundRegistrationSql::rows($db,'SELECT UUID_FACTURA_RECTIFICATIVA FROM factura_rectificacio
            WHERE UUID_FACTURA_RECTIFICADA=? LIMIT 1 FOR UPDATE',[$id])===[]);
    }

    /** Existing single-effect anchor remains compatible with status readers.
     * Indexed child claims cover *every* original, R and F1, not just anchor. */
    private static function claims(array $facts):array
    {
        $out=[];
        foreach($facts['corrections'] as $o=>$c){
            $out[]=['ORIGINAL',$o];$out[]=['RECTIFICATION',$c['rectification_invoice_uuid']];
        }
        foreach($facts['replacements'] as $n=>$_)$out[]=['REPLACEMENT',$n];
        usort($out,static fn(array $a,array $b):int=>strcmp(implode('|',$a),implode('|',$b)));
        return $out;
    }

    private static function anchor(array $facts):array
    {
        // Preserve the single anchor from an actual transfer pair; a
        // reserve-only original may sort first but has no destination F1.
        $origins=array_keys($facts['pairs']);sort($origins,SORT_STRING);self::need($origins!==[]);
        $o=$origins[0];$r=$facts['corrections'][$o]['rectification_invoice_uuid'];$n=$facts['pairs'][$o][0];
        return $facts['audits'][$o]+['original_invoice_uuid'=>$o,'rectification_invoice_uuid'=>$r,'replacement_invoice_uuid'=>$n];
    }

    public static function installed(PDO $db):bool
    {
        return count(RefundRegistrationSql::rows($db,'SELECT TABLE_NAME FROM information_schema.TABLES
            WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?',[self::TABLE]))===1;
    }

    /** Native and transitional single writers must respect existing claims,
     * even if the multi-scope publishing gates are disabled. Original may be
     * an earlier event's replacement (a later course change is legitimate). */
    public static function assertAvailable(PDO $db,string $original,string $rect,?string $replacement,bool $multiOwner=false,?string $fac044Request=null,bool $fac044Scoped=false):void
    {
        self::need($db->inTransaction());
        $ids=array_values(array_filter([$original,$rect,$replacement],static fn($v)=>$v!==null&&$v!==''));
        sort($ids,SORT_STRING);
        foreach($ids as $id)self::need(count(RefundRegistrationSql::rows($db,'SELECT UUID_FACTURA FROM factura WHERE UUID_FACTURA=? FOR UPDATE',[$id]))===1);
        // The independent FAC044 writer seals the same document identities.
        foreach([['ORIGINAL',$original],['RECTIFICATION',$rect],['REPLACEMENT',$replacement]] as [$kind,$id])
            if($id!==null&&$id!=='')StudentWalletFiscalHandoff::assertUnclaimed($db,$kind,$id,$fac044Request,$fac044Scoped);
        $multi=self::installed($db);
        if($multi){
            foreach([['ORIGINAL',$original],['RECTIFICATION',$rect],['REPLACEMENT',$replacement]] as [$kind,$id]){
                if($id===null||$id==='')continue;
                self::need(RefundRegistrationSql::rows($db,'SELECT UUID_EVENT FROM '.self::TABLE.' WHERE DOCUMENT_ROLE=? AND UUID_FACTURA=? LIMIT 1 FOR UPDATE',[$kind,$id])===[]);
            }
        }
        $sql='SELECT UUID_EVENT FROM course_change_fiscal_effect WHERE UUID_FACTURA_RECTIFICATIVA=? OR UUID_FACTURA_REEMESA=?';
        $args=[$rect,$replacement?:''];
        if($multiOwner){$sql.=' OR UUID_FACTURA_ORIGINAL=?';$args[]=$original;}
        self::need(RefundRegistrationSql::rows($db,$sql.' LIMIT 1 FOR UPDATE',$args)===[]);
    }

    public static function record(PDO $db,string $event,array $facts):void
    {
        self::need(self::installed($db));
        $a=self::anchor($facts);
        foreach($facts['corrections'] as $o=>$correction) {
            $list=$facts['pairs'][$o]??[];
            // Claim a corrected original and R even without a transfer pair.
            if ($list===[]) self::assertAvailable($db,$o,$correction['rectification_invoice_uuid'],null,true);
            else foreach($list as $n)
                self::assertAvailable($db,$o,$correction['rectification_invoice_uuid'],$n,true);
        }
        TransitionalCourseChangeFiscalHandoff::recordSingle($db,$event,$a);
        $sha=TransitionalCourseChangeEventBinding::digest($facts);
        foreach(self::claims($facts) as [$role,$doc])
            RefundRegistrationSql::execute($db,'INSERT INTO '.self::TABLE.' (UUID_EVENT,DOCUMENT_ROLE,UUID_FACTURA,EVIDENCE_SHA256) VALUES (?,?,?,?)',[$event,$role,$doc,$sha]);
    }

    /** Compare sealed maps independent of MySQL JSON key order. */
    public static function assertEnvelope(array $sealed,array $d):void
    {
        $actual=array_intersect_key($sealed,$d);
        self::need(TransitionalCourseChangeEventBinding::digest($actual)===TransitionalCourseChangeEventBinding::digest($d));
    }

    public static function assertPair(array $facts,string $o,string $n):void
    {self::need(in_array($n,$facts['pairs'][$o]??[],true));}

    public static function verify(PDO $db,string $event,array $sealed,int $origin,int $target,int $price,bool $historical=false):void
    {
        self::need(self::installed($db));
        if($historical) TransitionalCourseChangeFiscalHandoff::assertHistoricalEventLocked($db,$event,$origin,$target,$sealed);
        $d=array_intersect_key($sealed,array_flip(['schema','corrections','replacements','pairs','reserve_by_lot','unfunded_originals','fee_scope']));
        $sha=TransitionalCourseChangeEventBinding::digest($sealed);
        self::need(TransitionalCourseChangeEventBinding::digest(self::facts($db,$d,$origin,$target,$price,$historical))===$sha);
        $a=self::anchor($sealed);
        TransitionalCourseChangeFiscalHandoff::verifyAnchor($db,$event,$a);
        $expected=array_map(static fn(array $entry):array=>['DOCUMENT_ROLE'=>$entry[0],'UUID_FACTURA'=>$entry[1],'EVIDENCE_SHA256'=>$sha],self::claims($sealed));
        $found=RefundRegistrationSql::rows($db,'SELECT DOCUMENT_ROLE,UUID_FACTURA,EVIDENCE_SHA256 FROM '.self::TABLE.'
            WHERE UUID_EVENT=? ORDER BY DOCUMENT_ROLE,UUID_FACTURA LIMIT 193 FOR UPDATE',[$event]);
        self::need($found===$expected);
    }
}
