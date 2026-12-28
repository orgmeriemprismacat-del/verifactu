<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\EnrollmentPaymentFlowLockRepository;

/** Signed allocation-to-reserve partition. No new case, no transfer of title,
 * no release/re-reserve: each case retains its own immutable approval. */
final class RefundRegistrationReservationScope
{
    private static function need(bool $ok):void
    {if(!$ok)throw SifException::conflict('Refund requires an exact signed partition of authorized case reserves');}

    private static function uuid(mixed $v):bool
    {return is_string($v)&&preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-[1-5][a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/D',$v)===1;}

    public static function identity(array $part):string
    {return $part['uuid_factura'].'|'.$part['source_enrollment_id'];}

    /** All member parts explicitly identify their own case/lot amounts or
     * all use the legacy single-case contract. Specialists never use this. */
    public static function selectors(array $parts):array
    {
        $byCase=[];$byPart=[];$members=0;$explicit=0;$count=0;$applications=[];
        foreach($parts as $part){
            self::need(is_array($part));
            $member=RefundRegistrationSourceResolver::kind($part)==='MEMBER';
            if(isset($part['uuid_application'])){
                $application=RefundRegistrationSourceResolver::applicationIdentity($part);
                self::need(!isset($applications[$application]));$applications[$application]=true;
            }
            if($member)$members++;
            if(!array_key_exists('pending_refund_reservations',$part))continue;
            self::need($member&&($part['uuid_credit']??null)===null&&is_int($part['source_enrollment_id']??null)&&$part['source_enrollment_id']>0);
            $explicit++;$id=$part['source_enrollment_id'];$key=self::identity($part);
            self::need(!isset($byPart[$key]));
            $list=$part['pending_refund_reservations'];
            self::need(is_array($list)&&array_is_list($list)&&$list!==[]&&count($list)<=50);
            $seen=[];$partLots=[];$sum=0;
            foreach($list as $entry){
                self::need(is_array($entry)&&count($entry)===2&&self::uuid($entry['case_id']??null)
                    &&is_array($entry['lots']??null)&&array_is_list($entry['lots'])&&$entry['lots']!==[]);
                $case=$entry['case_id'];self::need(!isset($seen[$case]));$seen[$case]=true;
                $local=[];
                foreach($entry['lots'] as $lot){
                    self::need(is_array($lot)&&count($lot)===2&&self::uuid($lot['uuid_movement']??null)
                        &&array_key_exists('amount',$lot)&&++$count<=256);
                    $uuid=$lot['uuid_movement'];$n=RefundRegistrationSourceResolver::cents($lot['amount']);
                    self::need($n>0&&!isset($local[$uuid]));$local[$uuid]=true;
                    $byCase[$case][$id][$uuid]=($byCase[$case][$id][$uuid]??0)+$n;
                    $partLots[$uuid]=($partLots[$uuid]??0)+$n;$sum+=$n;
                }
            }
            self::need($sum===RefundRegistrationSourceResolver::cents($part['amount']));
            ksort($partLots,SORT_STRING);$byPart[$key]=$partLots;
        }
        self::need($explicit===0||$explicit===$members);
        self::need(count($byCase)<=50);
        foreach($byCase as &$selection)self::sortSelection($selection);unset($selection);
        ksort($byCase,SORT_STRING);ksort($byPart,SORT_STRING);
        return ['cases'=>$byCase,'parts'=>$byPart];
    }

    public static function sorted(array $selection):array
    {self::sortSelection($selection);return $selection;}

    private static function sortSelection(array &$selection):void
    {ksort($selection,SORT_NUMERIC);foreach($selection as &$lots)ksort($lots,SORT_STRING);unset($lots);}

    public static function cents(array $selection):int
    {return array_sum(array_map('array_sum',$selection));}

    public static function merge(array $selections):array
    {
        $out=[];
        foreach($selections as $selection)foreach($selection as $id=>$lots)foreach($lots as $lot=>$n){
            self::need(is_int($id)&&$id>0&&is_string($lot)&&$lot!==''&&is_int($n)&&$n>0);
            $out[$id][$lot]=($out[$id][$lot]??0)+$n;
        }
        return self::sorted($out);
    }

    public static function anchor(string $decision):string
    {self::need(preg_match('/^FAC044:([0-9a-f-]{36})$/D',$decision,$m)===1&&self::uuid($m[1]));return $m[1];}

    public static function caseIds(string $decision,array $parts):array
    {
        $anchor=self::anchor($decision);$scope=self::selectors($parts);
        if($scope['cases']===[])return [$anchor];
        self::need(isset($scope['cases'][$anchor]));
        return array_keys($scope['cases']);
    }

    public static function caseCents(array $evidence,string $id):int
    {
        $scope=self::selectors($evidence['allocations']??[])['cases'];
        if($scope===[])return RefundRegistrationSourceResolver::memberCents($evidence);
        self::need(isset($scope[$id]));return self::cents($scope[$id]);
    }

    /** Migration prerequisite: fail before recording money if the DB still
     * has the original unique-per-registration or unique-per-payment key. */
    public static function assertSchema(PDO $db):void
    {
        $rows=RefundRegistrationSql::rows($db,"SELECT INDEX_NAME,NON_UNIQUE,COLUMN_NAME,SEQ_IN_INDEX FROM information_schema.STATISTICS
            WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='pending_refund_settlement' ORDER BY INDEX_NAME,SEQ_IN_INDEX",[]);
        $keys=[];
        foreach($rows as $r)if((int)$r['NON_UNIQUE']===0)$keys[$r['INDEX_NAME']][]=$r['COLUMN_NAME'];
        self::need(($keys['PRIMARY']??null)===['registration_id','case_id']
            &&in_array(['uuid_payment','case_id'],$keys,true)
            &&in_array(['case_id','version'],$keys,true)
            &&!in_array(['registration_id'],$keys,true)&&!in_array(['uuid_payment'],$keys,true));
    }

    /** Discover all case grants and enrollment FLOW keys BEFORE row locks. */
    public static function lockFlows(PDO $db,array $ids,string $actor,array $extra=[]):void
    {
        $all=[];
        foreach($ids as $id){
            $rows=RefundRegistrationSql::rows($db,'SELECT DISTINCT l.enrollment_id FROM pending_refund_lot l
                JOIN pending_refund_access a ON a.case_id=l.case_id
                WHERE l.case_id=? AND a.actor_id=? AND a.can_manage=1 ORDER BY l.enrollment_id',[$id,$actor]);
            self::need($rows!==[]);
            foreach($rows as $row){$n=(int)$row['enrollment_id'];self::need($n>0);$all[$n]=true;}
        }
        foreach($extra as $n){self::need(is_int($n)&&$n>0);$all[$n]=true;}
        ksort($all,SORT_NUMERIC);
        foreach(array_keys($all) as $n)(new EnrollmentPaymentFlowLockRepository())->lockInscription($db,$n);
    }

    /** Compatibility with old single-case immutable journal. For explicit
     * partitions require BOTH the signed selectors and the exact durable proof. */
    public static function proofs(array $case):array
    {
        $p=$case['reservation_proof']??null;
        self::need(is_array($p)&&is_string($p['case_id']??null)&&self::uuid($p['case_id'])
            &&is_array($p['selection']??null)&&($case['input']['decision_ref']??null)==='FAC044:'.$p['case_id']);
        $anchor=$p['case_id'];
        $signed=self::selectors($case['evidence']['allocations']??[])['cases'];
        if($signed===[]){
            self::need(!isset($p['cases']));
            $proofs=[$anchor=>['case_id'=>$anchor,'version'=>$p['version']??null,'selection'=>$p['selection']??null]];
        }else{
            $proofs=$p['cases']??null;
            self::need(is_array($proofs)&&array_keys($proofs)===array_keys($signed)&&isset($proofs[$anchor])
                &&$p['version']===$proofs[$anchor]['version']);
        }
        foreach($proofs as $id=>&$proof){
            self::need(is_array($proof)&&($proof['case_id']??null)===$id&&is_int($proof['version']??null)&&$proof['version']>0&&$proof['version']<=4294967295
                &&is_array($proof['selection']??null)&&$proof['selection']!==[]);
            $selection=self::merge([$proof['selection']]);
            self::need($selection===self::sorted($proof['selection'])&&($signed===[]||$selection===$signed[$id]));
            $proof['selection']=$selection;
            $proof['cents']=self::cents($selection);
        }unset($proof);
        $merged=self::merge(array_column($proofs,'selection'));
        self::need($merged===self::sorted($p['selection'])&&self::cents($merged)===RefundRegistrationSourceResolver::memberCents($case['evidence']));
        return $proofs;
    }

    public static function proof(array $case,string $id):array
    {$p=self::proofs($case);self::need(isset($p[$id]));return $p[$id];}

    /** A single registration/payment owns ALL the settlement events. No
     * partially linked set, foreign payment or surplus row is admissible. */
    public static function assertSettlements(array $rows,array $proofs,string $payment):void
    {
        $byId=[];
        foreach($rows as $r){
            $id=$r['case_id']??null;self::need(is_string($id)&&isset($proofs[$id])&&!isset($byId[$id]));
            $p=$proofs[$id];
            RefundRegistrationSettlementProof::assertMatches($r,$id,$payment,$p['cents'],$p['version']);
            $byId[$id]=true;
        }
        self::need(count($byId)===count($proofs));
    }

    /** The composite settlement key permits different cases for one receipt,
     * not reuse of that payment by a different UC028 registration. */
    public static function assertReceiptIdentity(PDO $db,string $registration,string $payment,bool $locked=true):void
    {
        $rows=RefundRegistrationSql::rows($db,'SELECT registration_id FROM pending_refund_settlement
            WHERE uuid_payment=?'.($locked?' FOR UPDATE':''),[$payment]);
        foreach($rows as $row)self::need($row['registration_id']===$registration);
    }

    /** Keep discovery SQL in one place. JSON path is a parameter built only
     * from the validated case UUID, matching both old and new journals. */
    public static function membershipPath(string $id):string
    {self::need(self::uuid($id));return '$.case.reservation_proof.cases."'.$id.'"';}
}
