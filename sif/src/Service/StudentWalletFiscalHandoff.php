<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Domain\DecimalAmount;
use Prisma\Sif\Repository\EnrollmentFundMovementRepository;
use Prisma\Sif\Repository\SifAuditEventRepository;

/**
 * FAC044 owns the monetary reallocation, not fiscal issuance. Accept only
 * real native UC074/UC005 corrections and real new F1s, after an independent
 * exact approval. No fictional UC071 event, payment, refund or invoice.
 */
final class StudentWalletFiscalHandoff
{
    public const APPROVAL='FAC044_FREE_FISCAL_APPROVAL_V2';
    public const REQUEST='FAC044_FREE_FISCAL_REQUEST_V2';
    private const RESOURCE='FAC044_FREE_FISCAL_DOCUMENT';
    private static function need(bool $ok):void
    {if(!$ok)throw new \DomainException('REVIEW: FAC044 fiscal documents or claims differ');}
    private static function sha(array $v):string
    {return TransitionalCourseChangeEventBinding::digest($v);}
    private static function uuid(mixed $v):bool
    {return CourseReceiptOwnershipJournal::uuid($v);}
    private static function holder(array $doc):string
    {return strtoupper((string)preg_replace('/[\s.\-]+/','',trim((string)($doc['BILLING_NIF_CIF']??''))));}

    /** The signer names actual native document identities, not slots or
     * numbers chosen by the browser. The per-lot scope is sealed separately. */
    public static function envelope(array $d):array
    {
        self::need(count($d)===1&&is_array($d['corrections']??null)&&$d['corrections']!==[]
            &&count($d['corrections'])<=100);
        $seen=[];$classes=[];
        foreach($d['corrections'] as $o=>$c){
            self::need(self::uuid($o)&&is_array($c)&&count($c)===2
                &&self::uuid($r=$c['rectification_invoice_uuid']??null)
                &&self::uuid($k=$c['classification_event_uuid']??null)
                &&$o!==$r&&!isset($seen[$o])&&!isset($seen[$r])&&!isset($classes[$k]));
            $seen[$o]=$seen[$r]=true;$classes[$k]=true;
        }
        self::need(array_intersect_key($seen,$classes)===[]);
        ksort($d['corrections'],SORT_STRING);
        foreach($d['corrections'] as &$c)ksort($c,SORT_STRING);unset($c);
        return $d;
    }

    /** Exact cancellation of the reallocated fiscal cents, retaining the
     * source's remaining net on the original. Multiple roots and replacement
     * documents are allowed only with an explicit cents mapping. */
    public static function assertOwnerPartition(array $a,array $scope):void
    {
        if (!isset($scope['fiscal_owners_by_lot'])) return;
        $owners=$scope['fiscal_owners_by_lot'];
        self::need(is_array($owners)&&array_diff_key($a['parts'],$owners)===[]&&array_diff_key($owners,$a['parts'])===[]);
        $origins=[];$targets=[];
        foreach ($owners as $lot=>$owner) {
            $original=$scope['attributions'][$lot]['current_invoice_uuid']??null;
            $target=$a['destinations'][$lot]??null;
            self::need(CourseReceiptOwnershipJournal::sha($owner)&&self::uuid($original)
                &&is_string($target)&&$target!==''
                &&(!isset($origins[$original])||$origins[$original]===$owner)
                &&(!isset($targets[$target])||$targets[$target]===$owner));
            $origins[$original]=$owner;$targets[$target]=$owner;
        }
    }

    public static function partition(array $a,array $scope):array
    {
        self::need(is_array($a['fiscal_documents']??null)&&is_array($a['parts']??null));
        self::assertOwnerPartition($a,$scope);
        $d=self::envelope($a['fiscal_documents']);
        $origins=[];$targets=[];$pairs=[];$all=[];
        self::need(($a['parts']??null)===($scope['parts']??null));
        foreach($a['parts'] as $lot=>$n){
            $o=$scope['attributions'][$lot]['current_invoice_uuid']??null;
            $t=$a['destinations'][$lot]??null;
            self::need(self::uuid($o)&&self::uuid($t)&&$o!==$t&&isset($d['corrections'][$o])
                &&is_int($n)&&$n>0&&$n<=999999999999-($origins[$o]??0)
                &&$n<=999999999999-($targets[$t]??0));
            $origins[$o]=($origins[$o]??0)+$n;$targets[$t]=($targets[$t]??0)+$n;$pairs[$o][$t]=true;
        }
        self::need($origins!==[]&&array_diff_key($d['corrections'],$origins)===[]);
        foreach($d['corrections'] as $o=>$c){
            foreach([$o,$c['rectification_invoice_uuid'],$c['classification_event_uuid']] as $id)
                {self::need(!isset($all[$id]));$all[$id]=true;}
        }
        self::need(array_intersect_key($all,$targets)===[]);
        ksort($origins,SORT_STRING);ksort($targets,SORT_STRING);ksort($pairs,SORT_STRING);
        foreach($pairs as &$v){ksort($v,SORT_STRING);$v=array_keys($v);}unset($v);
        return $d+['original_cents'=>$origins,'replacement_cents'=>$targets,'pairs'=>$pairs];
    }

    public static function assertDocuments(array $original,array $rect,array $replacement,int $delta,int $newAmount):void
    {
        $gross=DecimalAmount::cents($original['TOTAL']??null);
        $holder=self::holder($original);
        self::need($delta>0&&$newAmount>0&&$gross>=$delta&&$holder!==''
            &&($original['TIPUS_FACTURA']??null)==='F1'&&in_array($original['ESTAT_FACTURA']??null,['ISSUED','RECTIFIED'],true)
            &&str_starts_with((string)($rect['TIPUS_FACTURA']??''),'R')&&($rect['ESTAT_FACTURA']??null)==='ISSUED'
            &&($replacement['TIPUS_FACTURA']??null)==='F1'&&($replacement['ESTAT_FACTURA']??null)==='ISSUED'
            &&self::holder($rect)===$holder&&self::holder($replacement)===$holder
            &&DecimalAmount::cents($rect['TOTAL']??null)===-$delta
            &&DecimalAmount::cents($replacement['TOTAL']??null)===$newAmount);
    }

    private static function rows(PDO $db,string $sql,array $args):array
    {return RefundRegistrationSql::rows($db,$sql,$args);}

    /** An invoice must be dedicated to the selected enrollment, with the
     * native ALTA snapshot, no shared entity line or unrelated relation. */
    public static function dedicated(PDO $db,string $doc,int $member):void
    {
        TransitionalCourseChangeFiscalHandoff::source($db,$doc,$member);
        self::need(self::rows($db,"SELECT ID FROM factura_linia WHERE UUID_FACTURA=? AND
            ((SOURCE_TYPE='INSCRIPCIO' AND (SOURCE_ID IS NULL OR SOURCE_ID<>?))
            OR SOURCE_TYPE IN ('PACK','GRUP','CURS','REGAL','USOC_ENTITAT')) LIMIT 1 FOR UPDATE",[$doc,(string)$member])===[]);
        self::need(self::rows($db,"SELECT ID FROM fact_rels WHERE UUID_FACTURA=? AND SOURCE_TYPE='INSCRIPCIO'
            AND (RELATION_TYPE IS NULL OR RELATION_TYPE='ORIGIN') AND (SOURCE_ID IS NULL OR SOURCE_ID<>?) LIMIT 1 FOR UPDATE",
            [$doc,(string)$member])===[]);
    }

    /** A shared commercial receipt need not imply a shared fiscal document.
     * PACK/GRUP may issue one F1 per member. Their native family/receipt
     * evidence is already frozen in the signed wallet scope and locked by the
     * owner. Only the native student-paid USOC F1 is eligible, never its
     * entity contribution or REGAL rights. */
    public static function assertFamilyScope(array $a,array $scope):void
    {
        foreach ([$a['origin'],$a['destination']] as $id) {
            $b=$scope['baseline'][$id]??null;
            self::need(is_array($b));
            if (!isset($b['shared_family'])) continue;
            $family=RefundRegistrationSharedFamily::normalize($b['shared_family'],$id);
            self::need((in_array($family['owner'],['PACK','GRUP'],true)
                    ||($family['owner']==='USOC'&&($id===$a['origin']||($a['schema']??null)===self::APPROVAL||isset($scope['terms']['first_usoc_student']))))
                &&!isset($family['members'][$id===$a['origin']?$a['destination']:$a['origin']]));
        }
    }

    /** In a commercial family insist on a single fiscal line belonging to
     * the selected member, and an exact native ORIGIN relation and IDPAG.
     * Never correct a bundled family document as if it were individual. */
    public static function memberDocument(PDO $db,string $doc,int $member,array $baseline):void
    {
        self::dedicated($db,$doc,$member);
        if (!isset($baseline['shared_family'])) return;
        $case=($baseline['shared_family']['owner']??null)==='USOC'
            ?RefundRegistrationSharedFamily::assertStudentInvoice($db,$member,$baseline['idpag'],$doc):null;
        $lines=self::rows($db,'SELECT SOURCE_TYPE,SOURCE_ID,TOTAL FROM factura_linia WHERE UUID_FACTURA=? ORDER BY ID LIMIT 2 FOR UPDATE',[$doc]);
        $rel=self::rows($db,'SELECT SOURCE_TYPE,SOURCE_ID,IDPAG,RELATION_TYPE FROM fact_rels WHERE UUID_FACTURA=? ORDER BY ID LIMIT 2 FOR UPDATE',[$doc]);
        self::need(count($lines)===1&&$lines[0]['SOURCE_TYPE']==='INSCRIPCIO'
            &&(string)$lines[0]['SOURCE_ID']===(string)$member&&DecimalAmount::cents($lines[0]['TOTAL'])>0
            &&count($rel)===1&&$rel[0]['SOURCE_TYPE']==='INSCRIPCIO'
            &&(string)$rel[0]['SOURCE_ID']===(string)$member&&$rel[0]['RELATION_TYPE']==='ORIGIN'
            &&(string)$rel[0]['IDPAG']===(string)$baseline['idpag']);
        $header=self::rows($db,'SELECT TOTAL FROM factura WHERE UUID_FACTURA=? FOR UPDATE',[$doc]);
        self::need(count($header)===1&&DecimalAmount::cents($header[0]['TOTAL'])===DecimalAmount::cents($lines[0]['TOTAL'])
            &&($case===null||DecimalAmount::cents($header[0]['TOTAL'])===DecimalAmount::cents($case['STUDENT_AMOUNT'])));
    }

    /** Native scoped difference on a shared F1. The frozen original line
     * ordinals are the authority; the physical WALLET roots must name
     * exactly the selected student's line. No redistribution among siblings. */
    public static function assertSharedReduction(string $doc,int $member,array $family,array $lines,array $proof,array $selected,int $delta,?array $current=null,array $jointMembers=[]):array
    {
        self::need(count($lines)>=1&&count($lines)<=100&&count($selected)>0&&$delta>0
            &&($proof['schema']??null)==='SPECIALIST_LINE_CHAIN_V1'&&($proof['original']??null)===$doc
            &&($proof['mode']??null)==='DIFERENCIES'&&CourseReceiptOwnershipJournal::sha($proof['history']??null)
            &&is_array($proof['before']??null)&&is_array($proof['after']??null)&&is_array($proof['scope']??null)
            &&array_is_list($proof['before'])&&array_is_list($proof['after'])&&array_is_list($proof['scope'])
            &&count($proof['before'])===count($lines)&&count($proof['after'])===count($lines)
            &&($current===null||(array_is_list($current)&&count($current)===count($lines)))
            &&!isset($proof['substitution_base']));
        $allowed=array_fill_keys($jointMembers===[]?[$member]:$jointMembers,true);
        self::need(isset($allowed[$member])&&count($allowed)<=10);
        $reductions=[];$seen=[];$members=[];$byMember=[];$own=[];
        foreach($lines as $i=>$line){
            $owner=$line['member'];$id=$line['line_id'];$before=DecimalAmount::cents($proof['before'][$i]);
            $after=DecimalAmount::cents($proof['after'][$i]);
            self::need(isset($family[$owner])&&!isset($seen[$id])&&$before===($current[$i]??$line['cents'])&&$before>=0&&$before<=$line['cents']
                &&$after>=0&&$after<=$before);
            $seen[$id]=true;$members[$owner]=true;
            if($before!==$after){
                self::need(isset($allowed[$owner]));
                $byMember[$owner]=($byMember[$owner]??0)+$before-$after;
                if($owner===$member){self::need(($selected[$id]??null)===$before-$after);$own[$id]=true;}
                else self::need(!isset($selected[$id]));
                $reductions[$i+1]=DecimalAmount::format($after);
            }else self::need(!isset($selected[$id]));
        }
        self::need(isset($members[$member])&&count($own)===count($selected)&&array_sum($selected)===$delta
            &&($byMember[$member]??null)===$delta&&array_diff_key($allowed,$byMember)===[]&&array_diff_key($byMember,$allowed)===[]);
        $scope=[];foreach($proof['scope'] as $v){
            $i=$v['line_index']??null;
            self::need(is_int($i)&&isset($reductions[$i])&&!isset($scope[$i])&&($v['final_amount']??null)===$reductions[$i]);
            $scope[$i]=$v['final_amount'];
        }
        ksort($scope,SORT_NUMERIC);self::need($scope===$reductions);
        ksort($byMember,SORT_NUMERIC);return $byMember;
    }

    /** A consolidated physical line is not a student's fiscal balance.
     * The complete native member vector must be conserved except for the
     * exact selected member and the exact monetary roots. */
    public static function assertGroupedReduction(string $doc,int $member,array $members,array $before,array $proof,array $selected,int $delta,array $jointMembers=[]):array
    {
        self::need($delta>0&&isset($members[$member])&&count($members)>1
            &&($proof['schema']??null)==='UC004_MEMBER_CORRECTION_V1'
            &&($proof['original']??null)===$doc&&($proof['mode']??null)==='DIFERENCIES'
            &&!isset($proof['substitution_base'])&&GroupedUc004Coverage::sameCorrection($before,$proof['before']??null)
            &&is_array($proof['after']??null)&&array_diff_key($members,$before)===[]&&array_diff_key($before,$members)===[]
            &&array_diff_key($members,$proof['after'])===[]&&array_diff_key($proof['after'],$members)===[]
            &&$selected===[(int)$members[$member]['ID']=>$delta]);
        $allowed=array_fill_keys($jointMembers===[]?[$member]:$jointMembers,true);
        self::need(isset($allowed[$member])&&count($allowed)<=10);
        $byMember=[];
        foreach($members as $id=>$row){
            $b=DecimalAmount::cents($before[$id]);$n=DecimalAmount::cents($proof['after'][$id]);
            self::need($b>=0&&$b<=DecimalAmount::cents($row['TOTAL'])&&$n>=0&&$n<=$b
                &&(isset($allowed[$id])?$b>$n:$b===$n));
            if($b>$n)$byMember[$id]=$b-$n;
        }
        self::need(($byMember[$member]??null)===$delta&&array_diff_key($allowed,$byMember)===[]);
        ksort($byMember,SORT_NUMERIC);return $byMember;
    }

    public static function assertSourceLot(string $lot,array $root,int $member,int $amount):void
    {
        self::need(self::uuid($lot)&&self::uuid($root['current_invoice_uuid']??null)&&$amount>0
            &&!isset($root['compensation_receipt_uuid']));
        if(!isset($root['incoming_transfer_uuid'])){
            self::need(($root['root_movement_uuid']??null)===$lot&&($root['root_enrollment_id']??null)===$member
                &&($root['uuid_factura']??null)===$root['current_invoice_uuid']);
            return;
        }
        self::need($root['incoming_transfer_uuid']===$lot&&self::uuid($root['root_movement_uuid']??null)
            &&$root['root_movement_uuid']!==$lot&&self::uuid($root['uuid_payment']??null)
            &&self::uuid($root['uuid_factura']??null)&&$root['uuid_factura']!==$root['current_invoice_uuid']
            &&is_int($root['root_enrollment_id']??null)&&$root['root_enrollment_id']>0
            &&is_int($root['line_id']??null)&&$root['line_id']>0
            &&is_int($root['remaining_cents']??null)&&$amount<=$root['remaining_cents']);
    }

    /** The receipt line belongs to the original invoice. Resolve the current
     * line independently and reject ambiguous multi-line destinations. */
    public static function arrivalLine(PDO $db,string $doc,int $member,int $idpag,int $delta):int
    {
        self::need($db->inTransaction()&&$delta>0&&$idpag>0);
        self::dedicated($db,$doc,$member);
        $rows=self::rows($db,'SELECT ID,SOURCE_TYPE,SOURCE_ID,TOTAL FROM factura_linia WHERE UUID_FACTURA=? LIMIT 2 FOR UPDATE',[$doc]);
        $rels=self::rows($db,'SELECT SOURCE_TYPE,SOURCE_ID,IDPAG,RELATION_TYPE FROM fact_rels WHERE UUID_FACTURA=? LIMIT 2 FOR UPDATE',[$doc]);
        self::need(count($rows)===1&&count($rels)===1&&$rows[0]['SOURCE_TYPE']==='INSCRIPCIO'
            &&(string)$rows[0]['SOURCE_ID']===(string)$member&&(int)$rows[0]['ID']>0
            &&DecimalAmount::cents($rows[0]['TOTAL'])>=$delta&&(string)$rels[0]['IDPAG']===(string)$idpag);
        return (int)$rows[0]['ID'];
    }

    /** The signed shared original must name the complete terminal suffix
     * of the independently validated native chain. No unclaimed intervening
     * or later correction is permitted. Return the prefix BEFORE this R. */
    public static function correctionPrefix(array $history,string $rectification,array $batchSet=[],bool $joint=false):array
    {
        $tail=$batchSet===[]?[$rectification]:array_values($batchSet);
        if($joint){
            self::need(count($tail)>=2&&count($tail)<=10&&count(array_unique($tail))===1);
            $tail=[$tail[0]];
        }
        self::need(array_is_list($tail)&&count($tail)>=1&&count($tail)<=10
            &&count(array_unique($tail))===count($tail)&&in_array($rectification,$tail,true));
        foreach($tail as $r)self::need(self::uuid($r));
        $actual=array_slice(array_keys($history),-count($tail));
        sort($actual,SORT_STRING);sort($tail,SORT_STRING);
        self::need($actual===$tail);
        $prefix=[];
        foreach($history as $id=>$row){
            if($id===$rectification)return $prefix;
            $prefix[$id]=$row;
        }
        self::need(false);return [];
    }

    public static function sourceDocument(PDO $db,string $doc,array $a,array $scope,int $delta,?array $proof,?string $rectification=null,array $batchSet=[],array $pendingJointMembers=[]):array
    {
        self::need($pendingJointMembers===[]||($rectification===null&&$batchSet===[]&&count($pendingJointMembers)>=2&&count($pendingJointMembers)<=10));
        $joint=count($batchSet)>1&&count(array_unique($batchSet))===1;
        $jointMembers=$joint?array_keys($batchSet):$pendingJointMembers;
        $member=$a['origin'];$baseline=$scope['baseline'][$member];
        $selected=[];$arrival=null;$sum=0;
        foreach($a['parts'] as $lot=>$n){
            $root=$scope['attributions'][$lot];
            if($root['current_invoice_uuid']!==$doc)continue;
            self::assertSourceLot($lot,$root,$member,$n);
            if($batchSet!==[]||$jointMembers!==[])self::need($lot===$root['root_movement_uuid']&&!isset($root['incoming_transfer_uuid']));
            $sum+=$n;
            if(isset($root['incoming_transfer_uuid'])){
                StudentWalletFamilyEvidence::assertFiscalArrival($db,$lot,$root,$member);
                $arrival??=self::arrivalLine($db,$doc,$member,(int)$baseline['idpag'],$delta);
                $line=$arrival;
            }else $line=$root['line_id']??null;
            if($proof!==null){
                self::need(is_int($line)&&$line>0);
                $selected[$line]=($selected[$line]??0)+$n;
            }
        }
        self::need($sum===$delta&&$sum>0);
        if($proof===null){self::need($batchSet===[]&&$jointMembers===[]);self::memberDocument($db,$doc,$member,$baseline);return [];}
        if(($proof['schema']??null)==='UC004_MEMBER_CORRECTION_V1'){
            $members=GroupedUc004Coverage::readAll($db,$doc,true,true);
            $state=GroupedUc004Coverage::correctionState($db,$doc,$members,true);
            GroupedUc004Coverage::readAll($db,$doc,true); // validate native confirmation audits
            self::need(isset($members[$member])&&(string)$members[$member]['IDPAG']===(string)$baseline['idpag']
                &&($baseline['shared_family']['owner']??null)!=='USOC');
            if($rectification===null){self::need(!$state['terminal']);$before=$state['balances'];}
            else {
                $history=self::correctionPrefix($state['history'],$rectification,$batchSet,$joint);
                self::need(GroupedUc004Coverage::sameCorrection($state['history'][$rectification],$proof));
                $previous=end($history);$before=$previous===false?[]:$previous['after'];
                if($previous===false){$before=[];foreach($members as $id=>$row)$before[$id]=$row['TOTAL'];}
            }
            return self::assertGroupedReduction($doc,$member,$members,$before,$proof,$selected,$delta,$jointMembers);
        }
        self::need(($proof['schema']??null)==='SPECIALIST_LINE_CHAIN_V1');
        $family=isset($baseline['shared_family'])?RefundRegistrationSharedFamily::normalize($baseline['shared_family'],$member):null;
        $f=(new \Prisma\Sif\Repository\InvoiceDocumentSnapshotRepository())->loadFrozen($db,$doc);
        $physical=self::rows($db,'SELECT ID,ORDRE,SOURCE_TYPE,SOURCE_ID,TOTAL FROM factura_linia WHERE UUID_FACTURA=? ORDER BY ORDRE LIMIT 101 FOR UPDATE',[$doc]);
        $frozen=$f['payload']['lines']??[];$lines=[];
        if(count($physical)===1){self::memberDocument($db,$doc,$member,$baseline);$owners=[$member=>true];}
        else {
            self::need($family!==null&&in_array($family['owner'],['PACK','GRUP'],true));
            $owners=$family['members'];
        }
        self::need(count($physical)===count($frozen)&&array_is_list($frozen));
        foreach($physical as $i=>$l){
            $original=$frozen[$i];$id=(int)$l['SOURCE_ID'];
            self::need((int)$l['ORDRE']===$i+1&&$l['SOURCE_TYPE']==='INSCRIPCIO'&&($original['source_type']??null)==='INSCRIPCIO'
                &&(string)$id===(string)$l['SOURCE_ID']&&(string)($original['source_id']??null)===(string)$id
                &&DecimalAmount::cents($l['TOTAL'])===DecimalAmount::cents($original['total']));
            $lines[]=['member'=>$id,'line_id'=>(int)$l['ID'],'cents'=>DecimalAmount::cents($l['TOTAL'])];
        }
        $relations=self::rows($db,"SELECT SOURCE_TYPE,SOURCE_ID,IDPAG FROM fact_rels WHERE UUID_FACTURA=? AND RELATION_TYPE='ORIGIN' LIMIT 101 FOR UPDATE",[$doc]);
        $bound=[];foreach($relations as $r){
            $id=(int)$r['SOURCE_ID'];self::need($r['SOURCE_TYPE']==='INSCRIPCIO'&&isset($owners[$id])
                &&(string)$id===(string)$r['SOURCE_ID']&&(string)$r['IDPAG']===(string)$baseline['idpag']&&!isset($bound[$id]));
            $bound[$id]=true;
        }
        $expected=array_fill_keys(array_column($lines,'member'),true);
        self::need(array_diff_key($expected,$bound)===[]&&array_diff_key($bound,$expected)===[]);
        $invoice=(new \Prisma\Sif\Repository\ManualPaymentInvoiceRepository())->findByUuid($db,$doc,true);
        self::need(is_array($invoice));
        $state=SpecialistRectificationHistory::state($db,$invoice,$f['payload'],$f['payload']['aeat'],true);
        if($rectification!==null){
            $prefix=self::correctionPrefix($state['history'],$rectification,$batchSet,$joint);
            $row=self::rows($db,'SELECT IDEMPOTENCY_KEY FROM factura WHERE UUID_FACTURA=? FOR UPDATE',[$rectification]);
            self::need(count($row)===1&&is_string($row[0]['IDEMPOTENCY_KEY']));
            $state=SpecialistRectificationHistory::state($db,$invoice,$f['payload'],$f['payload']['aeat'],true,$row[0]['IDEMPOTENCY_KEY']);
            self::need($state['history']===$prefix);
        }
        self::need(!$state['terminal']);
        $current=array_map(static fn($l)=>DecimalAmount::cents($l['total']),$state['lines']);
        return self::assertSharedReduction($doc,$member,$owners,$lines,$proof,$selected,$delta,$current,$jointMembers);
    }

    /** A destination member without an F1 may be billed independently only
     * when the complete commercial IDPAG has explicit member documents.
     * An aggregate PACK/GRUP origin, ambiguous relation or unknown line is
     * left to the specialist: it may already invoice the selected member. */
    public static function assertDestinationSet(PDO $db,int $member,array $baseline,array $expected,?array $first=null,?string $request=null):void
    {
        if($first!==null){
            self::need($request!==null&&$first['id']===$member&&$first['idpag']===$baseline['idpag']&&count($expected)<=10);
            $all=array_merge(array_keys($first['prior']??[]),$expected);
            self::need(count($all)===count(array_unique($all))&&count($all)<=64);
            TransitionalCourseChangeMultiFiscalHandoff::assertSourceSet($db,$member,$all);
            return;
        }
        if (($baseline['shared_family']['owner']??null)==='USOC') {
            self::need(count($expected)===1);
            self::memberDocument($db,$expected[0],$member,$baseline);
            // Exclude only the independently bound native entity invoice,
            // not arbitrary documents with an unverified USOC relation.
            $case=RefundRegistrationSharedFamily::assertStudentInvoice($db,$member,$baseline['idpag'],$expected[0]);
            $entity=$case['UUID_ENTITY_INVOICE']??null;
            if($entity!==null&&$entity!==''){
                self::need(self::uuid($entity)&&$entity!==$expected[0]);
                $rels=self::rows($db,'SELECT SOURCE_TYPE,SOURCE_ID,IDPAG,RELATION_TYPE,VISIBLE_ALUMNE FROM fact_rels WHERE UUID_FACTURA=? LIMIT 2 FOR UPDATE',[$entity]);
                self::need(count($rels)===1&&UsocEntityInvoiceLinkScope::matchesRelation($rels[0],$member,$baseline['idpag']));
            }
            $found=self::rows($db,"SELECT f.UUID_FACTURA FROM factura f WHERE f.TIPUS_FACTURA='F1' AND f.UUID_FACTURA<>?
                AND (EXISTS (SELECT 1 FROM factura_linia l WHERE l.UUID_FACTURA=f.UUID_FACTURA
                    AND l.SOURCE_TYPE='INSCRIPCIO' AND l.SOURCE_ID=?)
                OR EXISTS (SELECT 1 FROM fact_rels r WHERE r.UUID_FACTURA=f.UUID_FACTURA
                    AND r.SOURCE_TYPE='INSCRIPCIO' AND r.SOURCE_ID=? AND (r.RELATION_TYPE='ORIGIN' OR r.RELATION_TYPE IS NULL)))
                LIMIT 2 FOR UPDATE",[$entity??'',(string)$member,(string)$member]);
            self::need(array_column($found,'UUID_FACTURA')===$expected);
            return;
        }
        TransitionalCourseChangeMultiFiscalHandoff::assertSourceSet($db,$member,$expected);
        if (!isset($baseline['shared_family'])) return;
        $family=RefundRegistrationSharedFamily::normalize($baseline['shared_family'],$member);
        self::need(in_array($family['owner'],['PACK','GRUP'],true));
        $ids=array_map('strval',array_keys($family['members']));
        $marks=implode(',',array_fill(0,count($ids),'?'));
        $docs=self::rows($db,"SELECT f.UUID_FACTURA FROM factura f WHERE f.TIPUS_FACTURA='F1' AND (
            EXISTS (SELECT 1 FROM fact_rels r WHERE r.UUID_FACTURA=f.UUID_FACTURA
                AND (r.IDPAG=? OR (r.SOURCE_TYPE='INSCRIPCIO' AND r.SOURCE_ID IN ($marks))))
            OR EXISTS (SELECT 1 FROM factura_linia l WHERE l.UUID_FACTURA=f.UUID_FACTURA
                AND l.SOURCE_TYPE='INSCRIPCIO' AND l.SOURCE_ID IN ($marks)))
            ORDER BY f.UUID_FACTURA LIMIT 201 FOR UPDATE",array_merge([(string)$baseline['idpag']],$ids,$ids));
        self::need(count($docs)<=200);
        foreach ($docs as $d) {
            $id=$d['UUID_FACTURA'];
            $lines=self::rows($db,'SELECT SOURCE_TYPE,SOURCE_ID FROM factura_linia WHERE UUID_FACTURA=? ORDER BY ID LIMIT 2 FOR UPDATE',[$id]);
            self::need(count($lines)===1&&$lines[0]['SOURCE_TYPE']==='INSCRIPCIO'
                &&isset($family['members'][(int)$lines[0]['SOURCE_ID']])
                &&(string)(int)$lines[0]['SOURCE_ID']===(string)$lines[0]['SOURCE_ID']);
            $owner=(int)$lines[0]['SOURCE_ID'];
            self::need($owner!==$member||in_array($id,$expected,true));
            self::memberDocument($db,$id,$owner,$baseline);
        }
    }

    /** A prior scoped claim is reusable only after the actual wallet
     * decision and its unique rectification claim committed. The generic
     * UC071 and unscoped FAC044 owners still see an exclusive original. */
    public static function completedClaims(PDO $db,string $doc):array
    {
        $rows=self::rows($db,'SELECT CORRELATION_ID,RESULT,CAUSATION_ID,AFTER_HASH,CHANGESET_JSON FROM sif_audit_event
            WHERE RESOURCE_TYPE=? AND RESOURCE_ID=? AND ACTION=? LIMIT 501 FOR UPDATE',[self::RESOURCE,$doc,'FAC044_CLAIM_ORIGINAL']);
        self::need(count($rows)<=500);$out=[];$rects=[];
        foreach($rows as $row){
            $b=json_decode($row['CHANGESET_JSON'],true,16,JSON_THROW_ON_ERROR);
            $request=$b['request_id']??null;$decision=$b['decision_event_uuid']??null;
            self::need(self::uuid($request)&&self::uuid($decision)&&!isset($out[$request])
                &&$row['RESULT']==='SUCCESS'&&$row['CAUSATION_ID']===$decision
                &&$row['CORRELATION_ID']==='FAC044|FREE|'.$request&&$row['AFTER_HASH']===self::sha($b)
                &&($b['role']??null)==='ORIGINAL'&&($b['document']??null)===$doc);
            $d=self::rows($db,"SELECT AFTER_HASH,CHANGESET_JSON FROM sif_audit_event WHERE UUID_EVENT=? AND RESOURCE_TYPE='FAC044_WALLET_TRANSFER'
                AND RESOURCE_ID=? AND ACTION='FAC044_FREE_SCOPE_VERIFIED' AND RESULT='SUCCESS' FOR UPDATE",[$decision,$request]);
            self::need(count($d)===1);
            $decisionBody=json_decode($d[0]['CHANGESET_JSON'],true,64,JSON_THROW_ON_ERROR);$facts=$decisionBody['fiscal_facts']??null;
            self::need(is_array($facts)&&$d[0]['AFTER_HASH']===self::sha($decisionBody)
                &&($decisionBody['request_id']??null)===$request&&($b['facts_sha256']??null)===self::sha($facts));
            $r=$facts['corrections'][$doc]['rectification_invoice_uuid']??null;
            self::need(self::uuid($r)&&!isset($rects[$r]));
            $link=self::rows($db,"SELECT UUID_FACTURA_RECTIFICADA FROM factura_rectificacio WHERE UUID_FACTURA_RECTIFICATIVA=? AND MODE_RECTIFICACIO='DIFERENCIES' LIMIT 2 FOR UPDATE",[$r]);
            self::need($link===[['UUID_FACTURA_RECTIFICADA'=>$doc]]);
            $frozen=(new \Prisma\Sif\Repository\InvoiceDocumentSnapshotRepository())->loadFrozen($db,$r);
            $proof=$frozen['payload']['grouped_uc004_correction']??$frozen['payload']['specialist_line_correction']??null;
            self::need(is_array($proof)&&($proof['original']??null)===$doc&&($proof['mode']??null)==='DIFERENCIES');
            self::verifyClaim($db,$request,$facts,$decision,'RECTIFICATION',$r);
            if(isset($facts['joint_corrections'][$doc])){
                $g=self::jointClaims($facts,$request,$decisionBody['batch_request']??null)[$doc];
                self::need(($decisionBody['batch_request']??null)===$g['parent_request']&&$g['owner_request']===$request);
                StudentWalletMultiOriginTransfer::assertCommittedJointClaim($db,$doc,$g,$decisionBody['approval_sha256']);
            }
            $out[$request]=$r;$rects[$r]=true;
        }
        return $out;
    }

    public static function assertUnclaimed(PDO $db,string $role,string $id,?string $request=null,bool $scoped=false):void
    {
        self::need(in_array($role,['ORIGINAL','RECTIFICATION','REPLACEMENT'],true)&&self::uuid($id));
        if($role==='ORIGINAL'){
            StudentWalletFiscalProducer::assertReservation($db,$id,$request,$scoped);
            if($scoped&&$request!==null){self::need(!isset(self::completedClaims($db,$id)[$request]));return;}
        }
        self::need(self::rows($db,'SELECT UUID_EVENT FROM sif_audit_event WHERE RESOURCE_TYPE=? AND RESOURCE_ID=?
            AND ACTION=? LIMIT 1 FOR UPDATE',[self::RESOURCE,$id,'FAC044_CLAIM_'.$role])===[]);
    }

    public static function facts(PDO $db,array $a,array $scope,?array $parent=null):array
    {
        self::need($db->inTransaction()&&getenv('SIF_ENV')==='development');
        self::assertFamilyScope($a,$scope);
        $p=self::partition($a,$scope);
        $ids=array_keys($p['original_cents']);
        foreach($p['corrections'] as $c)$ids[]=$c['rectification_invoice_uuid'];
        $ids=array_merge($ids,array_keys($p['replacement_cents']));sort($ids,SORT_STRING);
        $docs=[];$audits=[];$links=[];$scoped=[];$shared=[];$jointGroups=[];
        foreach($ids as $id)$docs[$id]=TransitionalCourseChangeFiscalHandoff::document($db,$id);
        foreach($p['original_cents'] as $o=>$n){
            $r=$p['corrections'][$o]['rectification_invoice_uuid'];
            $rFrozen=(new \Prisma\Sif\Repository\InvoiceDocumentSnapshotRepository())->loadFrozen($db,$r);
            $proof=$rFrozen['payload']['grouped_uc004_correction']??$rFrozen['payload']['specialist_line_correction']??null;
            $isScoped=$proof!==null;
            $batchSet=StudentWalletMultiOriginTransfer::sharedCorrectionSet($parent,$a,$o,$scope);
            self::need($batchSet===[]||$isScoped);
            $joint=count($batchSet)>1&&count(array_unique($batchSet))===1;
            $fiscalDelta=$joint?-DecimalAmount::cents($docs[$r]['TOTAL']):$n;
            $claimRequest=$joint?StudentWalletMultiOriginTransfer::childRequest($parent['request_id'],array_key_last($batchSet)):$a['request_id'];
            foreach($p['pairs'][$o] as $t){
                self::assertDocuments($docs[$o],$docs[$r],$docs[$t],$fiscalDelta,$p['replacement_cents'][$t]);
                TransitionalCourseChangeMultiFiscalHandoff::assertAvailable($db,$o,$r,$t,true,$claimRequest,$isScoped);
            }
            $rows=self::rows($db,'SELECT UUID_FACTURA_RECTIFICATIVA,MODE_RECTIFICACIO FROM factura_rectificacio
                WHERE UUID_FACTURA_RECTIFICADA=? LIMIT 501 FOR UPDATE',[$o]);
            self::need(count($rows)<=500&&($isScoped||count($rows)===1));
            $matching=array_values(array_filter($rows,static fn($row)=>$row['UUID_FACTURA_RECTIFICATIVA']===$r));
            self::need(count($matching)===1);
            $inverse=self::rows($db,'SELECT UUID_FACTURA_RECTIFICADA FROM factura_rectificacio
                WHERE UUID_FACTURA_RECTIFICATIVA=? LIMIT 2 FOR UPDATE',[$r]);
            TransitionalCourseChangeFiscalHandoff::assertSingleDifferenceRelation($matching[0],$inverse,$o,$r);
            self::need(self::rows($db,'SELECT UUID_FACTURA_RECTIFICATIVA FROM factura_rectificacio
                WHERE UUID_FACTURA_RECTIFICADA=? LIMIT 1 FOR UPDATE',[$r])===[]);
            InvoicePaymentReservationGuard::assertAvailable($db,$o);
            self::need(self::rows($db,'SELECT UUID_PAYMENT FROM payment_allocation WHERE UUID_FACTURA=? LIMIT 1 FOR UPDATE',[$r])===[]
                &&self::rows($db,'SELECT UUID_CREDIT FROM credit_balance WHERE UUID_FACTURA_RECTIFICATIVA=? LIMIT 1 FOR UPDATE',[$r])===[]);
            $audits[$o]=TransitionalCourseChangeFiscalHandoff::rectificationAudit($db,$o,$r,$p['corrections'][$o]['classification_event_uuid']);
            if($proof!==null){
                $event=self::rows($db,'SELECT CHANGESET_JSON FROM sif_audit_event WHERE UUID_EVENT=? FOR UPDATE',[$audits[$o]['rectification_audit_event_uuid']]);
                self::need(count($event)===1);
                $audit=json_decode($event[0]['CHANGESET_JSON'],true,64,JSON_THROW_ON_ERROR);
                self::need(GroupedUc004Coverage::sameCorrection($proof,$audit[($proof['schema']??null)==='UC004_MEMBER_CORRECTION_V1'?'grouped_uc004_correction':'specialist_line_correction']??[]));
            }
            $memberCents=self::sourceDocument($db,$o,$a,$scope,$n,$proof,$r,$batchSet);
            if($joint){
                self::need(array_sum($memberCents)===$fiscalDelta&&array_keys($memberCents)===array_keys($batchSet));
                $jointGroups[$o]=['parent_request'=>$parent['request_id'],'owner_request'=>StudentWalletMultiOriginTransfer::childRequest($parent['request_id'],array_key_last($batchSet)),
                    'rectification'=>$r,'classification'=>$p['corrections'][$o]['classification_event_uuid'],
                    'member_cents'=>$memberCents,'kind'=>$proof['schema']];
            }
            if($isScoped)$scoped[]=$o;
            if($batchSet!==[])$shared[$o]=$batchSet;

            $links[$o]=$matching[0];
        }
        $target=$scope['baseline'][$a['destination']];
        $first=$scope['terms']['first_usoc_student']??null;
        Fac044UsocStudentTransfer::assertPartition($a,$scope);
        if(isset($target['shared_family'])){
            if($first!==null&&$parent!==null){
                $expected=[];
                foreach($parent['children'] as $sibling){
                    self::need($sibling['schema']===self::APPROVAL&&isset($sibling['batch_sha256'])
                        &&count(array_unique($sibling['destinations']))===1);
                    $expected[]=reset($sibling['destinations']);
                }
            }else $expected=$parent===null?array_keys($p['replacement_cents'])
                :StudentWalletMultiOriginTransfer::fiscalDestinationSet($parent,$a,$target);
            self::assertDestinationSet($db,$a['destination'],$target,$expected,$first,$a['request_id']);
        }
        foreach($p['replacement_cents'] as $t=>$n){
            if($first!==null)Fac044UsocStudentTransfer::candidate($db,$t,$first,$a['request_id']);
            else self::memberDocument($db,$t,$a['destination'],$scope['baseline'][$a['destination']]);
            self::need(self::rows($db,'SELECT UUID_PAYMENT FROM payment_allocation WHERE UUID_FACTURA=? LIMIT 1 FOR UPDATE',[$t])===[]
                &&self::rows($db,'SELECT UUID_MOVEMENT FROM enrollment_fund_movement WHERE DESTINATION_UUID_FACTURA=? LIMIT 1 FOR UPDATE',[$t])===[]
                &&self::rows($db,'SELECT UUID_FACTURA_RECTIFICATIVA FROM factura_rectificacio WHERE UUID_FACTURA_RECTIFICADA=? LIMIT 1 FOR UPDATE',[$t])===[]);
            InvoicePaymentReservationGuard::assertAvailable($db,$t);
        }
        return $p+($scoped===[]?[]:['scoped_originals'=>$scoped])+($shared===[]?[]:['batch_shared_originals'=>$shared])+($jointGroups===[]?[]:['joint_corrections'=>$jointGroups])+['audits'=>$audits,'documents_sha256'=>self::sha([$docs,$links])]+
            (isset($scope['fiscal_owners_by_lot'])?['owner_partition_sha256'=>self::sha($scope['fiscal_owners_by_lot'])]:[]);
    }

    /** Every child carries the same immutable group proof. The highest
     * member's deterministic child owns the ONLY original/R claim, written
     * last inside the parent's savepoint. Never claim these documents twice. */
    public static function jointClaims(array $facts,string $request,?string $batch=null):array
    {
        $joint=$facts['joint_corrections']??[];self::need(is_array($joint));
        foreach($joint as $o=>$g){
            self::need(self::uuid($o)&&is_array($g)&&count($g)===6&&is_array($g['member_cents']??null)
                &&count($g['member_cents'])>=2&&count($g['member_cents'])<=10
                &&self::uuid($g['parent_request']??null)&&($batch===null||$g['parent_request']===$batch)
                &&self::uuid($g['owner_request']??null)&&self::uuid($g['rectification']??null)&&self::uuid($g['classification']??null)
                &&in_array($g['kind']??null,['SPECIALIST_LINE_CHAIN_V1','UC004_MEMBER_CORRECTION_V1'],true)
                &&in_array($o,$facts['scoped_originals']??[],true));
            $m=$g['member_cents'];ksort($m,SORT_NUMERIC);$local=null;$set=[];
            foreach($m as $member=>$n){
                self::need(is_int($member)&&$member>0&&is_int($n)&&$n>0&&$n<=999999999999);
                $set[$member]=$g['rectification'];
                if(StudentWalletMultiOriginTransfer::childRequest($g['parent_request'],$member)===$request)$local=$n;
            }
            self::need($local!==null&&($facts['original_cents'][$o]??null)===$local
                &&$g['owner_request']===StudentWalletMultiOriginTransfer::childRequest($g['parent_request'],array_key_last($m))
                &&self::sha($facts['batch_shared_originals'][$o]??[])===self::sha($set)
                &&($facts['corrections'][$o]['rectification_invoice_uuid']??null)===$g['rectification']
                &&($facts['corrections'][$o]['classification_event_uuid']??null)===$g['classification']);
        }
        return $joint;
    }

    private static function claims(array $facts,string $request):array
    {
        $out=[];$joint=self::jointClaims($facts,$request);
        foreach($facts['corrections'] as $o=>$c){
            if(isset($joint[$o])&&$joint[$o]['owner_request']!==$request)continue;
            $out['ORIGINAL:'.$o]=['ORIGINAL',$o];
            $out['RECTIFICATION:'.$c['rectification_invoice_uuid']]=['RECTIFICATION',$c['rectification_invoice_uuid']];}
        foreach($facts['replacement_cents'] as $t=>$_)$out['REPLACEMENT:'.$t]=['REPLACEMENT',$t];
        ksort($out,SORT_STRING);return $out;
    }

    public static function record(PDO $db,string $request,array $facts,string $decision,array $audit):void
    {
        self::need($db->inTransaction()&&self::uuid($decision));
        $hash=self::sha($facts);$journal=new SifAuditEventRepository();
        foreach(self::claims($facts,$request) as [$role,$doc]){
            self::assertUnclaimed($db,$role,$doc,$request,in_array($doc,$facts['scoped_originals']??[],true));
            $body=['request_id'=>$request,'decision_event_uuid'=>$decision,'facts_sha256'=>$hash,'role'=>$role,'document'=>$doc];
            $journal->append($db,['resource_type'=>self::RESOURCE,'resource_id'=>$doc,
                'correlation_id'=>'FAC044|FREE|'.$request,'action'=>'FAC044_CLAIM_'.$role,'result'=>'SUCCESS',
                'after_hash'=>self::sha($body),'changeset'=>$body,'causation_id'=>$decision]+$audit);
        }
    }

    /** The committed manifest remains recoverable even if a later
     * authorized correction changes the current invoice status. */
    private static function verifyClaim(PDO $db,string $request,array $facts,string $decision,string $role,string $doc):void
    {
        $rows=self::rows($db,'SELECT RESULT,CAUSATION_ID,AFTER_HASH,CHANGESET_JSON FROM sif_audit_event
            WHERE RESOURCE_TYPE=? AND RESOURCE_ID=? AND ACTION=?'.($role==='ORIGINAL'?' AND CORRELATION_ID=?':'').' LIMIT 2 FOR UPDATE',
            array_merge([self::RESOURCE,$doc,'FAC044_CLAIM_'.$role],$role==='ORIGINAL'?['FAC044|FREE|'.$request]:[]));
        $body=['request_id'=>$request,'decision_event_uuid'=>$decision,'facts_sha256'=>self::sha($facts),'role'=>$role,'document'=>$doc];
        self::need(count($rows)===1&&$rows[0]['RESULT']==='SUCCESS'&&$rows[0]['CAUSATION_ID']===$decision
            &&$rows[0]['AFTER_HASH']===self::sha($body)
            &&self::sha(json_decode($rows[0]['CHANGESET_JSON'],true,16,JSON_THROW_ON_ERROR))===self::sha($body));
    }

    public static function verify(PDO $db,string $request,array $facts,string $decision):void
    {
        foreach(self::claims($facts,$request) as [$role,$doc])self::verifyClaim($db,$request,$facts,$decision,$role,$doc);
    }
}
