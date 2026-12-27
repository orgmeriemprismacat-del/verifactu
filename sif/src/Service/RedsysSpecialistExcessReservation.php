<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Domain\DecimalAmount;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Repository\EnrollmentFundMovementRepository;

/** Native PACK/GRUP and funded USOC student excess receiver. A signed choice is not a bank return:
 * the canonical FAC044 reservation remains pending a financial decision. */
final class RedsysSpecialistExcessReservation
{
    private static function need(bool $ok):void
    {if(!$ok)throw new \DomainException('FAC044 specialist excess requires review');}

    public static function selection(mixed $raw,int $gross):array
    {
        self::need(is_array($raw)&&count($raw)===2&&is_array($raw['lots']??null)&&is_array($raw['grants']??null)
            &&$raw['lots']!==[]&&count($raw['lots'])<=200&&array_is_list($raw['grants'])
            &&$raw['grants']!==[]&&count($raw['grants'])<=100);
        $sum=0;$lots=[];$grants=[];
        foreach($raw['lots'] as $lot=>$p){
            self::need(CourseReceiptOwnershipJournal::uuid($lot)&&is_array($p)&&count($p)===6
                &&is_int($p['enrollment_id']??null)&&$p['enrollment_id']>0&&$p['enrollment_id']<=2147483647
                &&is_int($p['cents']??null)&&$p['cents']>0&&$p['cents']<=$gross-$sum
                &&is_int($p['paid_cents']??null)&&$p['paid_cents']>=$p['cents']
                &&is_int($p['protected_cents']??null)&&$p['protected_cents']>=0
                &&$p['protected_cents']<=$p['paid_cents']-$p['cents']
                &&CourseReceiptOwnershipJournal::sha($p['owner_key']??null)
                &&CourseReceiptOwnershipJournal::sha($p['certificate_fingerprint']??null));
            $lots[$lot]=$p;$sum+=$p['cents'];
        }
        foreach($raw['grants'] as $g){
            $actor=$g['actor_id']??null;
            self::need(is_array($g)&&count($g)===3&&is_string($actor)&&trim($actor)===$actor&&$actor!==''
                &&strlen($actor)<=100&&$actor!==RedsysUnallocatedReceiptOwner::ACTOR&&!isset($grants[$actor])
                &&($g['manage']??null)===true&&is_bool($g['decide']??null));
            $grants[$actor]=['actor_id'=>$actor,'manage'=>true,'decide'=>$g['decide']];
        }
        self::need(in_array(true,array_column($grants,'decide'),true));
        ksort($lots,SORT_STRING);ksort($grants,SORT_STRING);
        foreach($lots as &$lot)ksort($lot,SORT_STRING);unset($lot);
        return ['lots'=>$lots,'grants'=>array_values($grants)];
    }

    public static function assertMemberExcess(array $selected,int $paid,int $price):void
    {
        $sum=0;
        foreach($selected as $p){
            self::need($p['paid_cents']===$paid&&$p['protected_cents']===$price);
            $sum+=$p['cents'];
        }
        self::need($price>=0&&$paid>$price&&$sum>0&&$sum<=$paid-$price);
    }

    private static function rows(PDO $db,string $sql,array $args):array
    { $q=$db->prepare($sql);self::need($q!==false&&$q->execute($args));return $q->fetchAll(PDO::FETCH_ASSOC); }

    private static function assertLock(PDO $db,string $name):void
    {
        $r=self::rows($db,'SELECT IS_USED_LOCK(?)=CONNECTION_ID() AS owned',[$name]);
        self::need(count($r)===1&&(int)$r[0]['owned']===1);
    }

    private static function intent(PDO $db,string $order,bool $lock):array
    {
        $r=self::rows($db,'SELECT SOURCE_TYPE,SOURCE_ID,IDPAG,SNAPSHOT_JSON FROM redsys_payment_intent
            WHERE BINARY DS_ORDER=BINARY ? LIMIT 2'.($lock?' FOR UPDATE':''),[$order]);
        self::need(count($r)===1&&in_array($r[0]['SOURCE_TYPE'],['PACK','GRUP','USOC_ALUMNE'],true));
        RedsysUnallocatedReceiptOwner::specialistScope($r[0]);
        $s=json_decode($r[0]['SNAPSHOT_JSON'],true,32,JSON_THROW_ON_ERROR);
        $members=[];$idpag=(int)$r[0]['IDPAG'];
        $sourceType=$r[0]['SOURCE_TYPE'];
        $items=$sourceType==='USOC_ALUMNE'?[['inscription'=>$s['inscription']??null]]:$s['items'];
        foreach($items as $item){
            $i=$item['inscription']??null;$id=(int)($i['ID']??0);
            self::need($id>0&&(int)($i['IDPAG']??0)===$idpag&&!isset($members[$id]));
            $members[$id]=true;
        }
        self::need($idpag>0&&$members!==[]&&count($members)<=200);
        ksort($members,SORT_NUMERIC);
        return ['owner'=>$sourceType==='USOC_ALUMNE'?'USOC':$sourceType,'source_type'=>$sourceType,'idpag'=>$idpag,'members'=>$members,'items'=>$items,
            'sha256'=>hash('sha256',$r[0]['SNAPSHOT_JSON'])];
    }

    public static function run(PDO $sif,PDO $web,int $job,string $order,array $roster):string
    {
        self::need(RedsysUnallocatedReceiptOwner::enabled()&&ManualLinkedRuntime::fenceEnabled()
            &&SensitiveDiscountPaymentFence::transitionalProjectionFenceEnabled());
        self::need($sif!==$web&&!$sif->inTransaction()&&!$web->inTransaction());
        $lock=RedsysOrderCriticalSection::acquire($sif,$order);
        try{
            $scope=self::intent($sif,$order,false);
            return CourseCancellationIngressFence::withIdpag($sif,$web,$scope['idpag'],static function()use($sif,$web,$job,$order,$roster,$scope){
                $result=TransitionalProjectionIngress::runOrdinaryScope($sif,$web,array_keys($scope['members']),
                    static function(callable $checkpoint)use($sif,$web,$job,$order,$roster,$scope):array{
                        self::need($web->beginTransaction()&&$sif->beginTransaction());
                        self::need(self::intent($sif,$order,true)===$scope);
                        $status=(new PendingRefundCases($sif))->recordUnallocatedReceiptAssigned($job,$order,true,$web,$roster);
                        self::need($status==='DISPOSITION_LINKED');
                        $checkpoint();
                        self::need($web->rollBack()&&$sif->commit());
                        return ['status'=>$status];
                    });
                return $result['status'];
            },$scope['items']);
        }finally{
            if($sif->inTransaction())$sif->rollBack();
            if($web->inTransaction())$web->rollBack();
            RedsysOrderCriticalSection::release($sif,$lock);
        }
    }

    /** Caller holds order, editions, all member CURS/FLOW/WEB leases. */
    public static function reserve(PDO $db,PDO $web,string $order,array $signed,array $proof,array $roster):array
    {
        self::need($db->inTransaction()&&$web->inTransaction()&&RedsysUnallocatedReceiptOwner::enabled()
            &&ManualLinkedRuntime::fenceEnabled()&&SensitiveDiscountPaymentFence::transitionalProjectionFenceEnabled());
        CourseReceiptOwnershipJournal::assertEvidenceConnections($db,$web);
        self::need(($signed['decision']??null)==='ACCOUNTED_SPECIALIST_RESERVE'
            &&RedsysReceiptDisposition::published($order,hash('sha256',json_encode($proof,JSON_THROW_ON_ERROR)))===$signed);
        $lock='sif:redsys:order:'.substr(hash('sha256',$order),0,40);
        self::assertLock($db,$lock);
        $original=$proof['original'];
        self::need($original['bank_cents']===$signed['amount_cents']&&$original['ds_order']===$order);
        self::need(in_array($original['diagnostic_kind']??null,['DUPLICATE_REVIEW','EXCESS_REVIEW'],true));
        $scope=self::intent($db,$order,true);
        $assignment=RedsysReceiptDisposition::assignment($db,$order,$signed['receipt_sha256']);
        foreach(['uuid_payment','receipt_sha256','amount_cents','assignment_sha256'] as $k)
            self::need($assignment[$k]===$signed[$k]);
        self::need($assignment['source_type']===$scope['source_type']&&$assignment['source_scope_sha256']===$scope['sha256']
            &&$original['commercial_scope_sha256']===$scope['sha256']&&$original['source_type']===$scope['source_type']
            &&$original['receipt_sha256']===$signed['receipt_sha256']&&$proof['uuid_payment']===$signed['uuid_payment']);
        $selection=self::selection($signed['reservation'],$signed['amount_cents']);
        $roster=RedsysUnallocatedReceiptOwner::roster($roster);
        $review=RedsysUnallocatedReceiptOwner::identity($order)['case_id'];
        foreach($selection['grants'] as $g){
            self::need(in_array($g['actor_id'],$roster,true)
                &&self::rows($db,'SELECT actor_id FROM pending_refund_access WHERE case_id=? AND actor_id=? FOR UPDATE',[$review,$g['actor_id']])===[['actor_id'=>$g['actor_id']]]);
        }
        $ids=array_keys($scope['members']);
        self::need(array_map('intval',array_column(self::rows($web,
            'SELECT ID FROM inscripcions WHERE IDPAG=? ORDER BY ID LIMIT 201 FOR UPDATE',[$scope['idpag']]),'ID'))===$ids);
        foreach($ids as $id)self::assertLock($db,TransitionalProjectionIngress::lockName($id));
        foreach(CrossChannelEnrollmentLease::names($ids) as $name)self::assertLock($web,$name);
        foreach($scope['items'] as $item){
            $i=$item['inscription'];
            self::assertLock($db,\Prisma\Sif\Repository\EditionCancellationManifestRepository::editionLock($i['ANY'].':'.$i['MES'].':'.$i['CURS']));
        }
        SensitiveDiscountPaymentFence::lockAndAssertIds($db,$ids);
        (new TransitionalEnrollmentPaymentProjection())->assertNoPending($db,$ids);
        $repo=new EnrollmentFundMovementRepository(new UuidGenerator());
        $roots=[];
        foreach($repo->findLogicalExternalAllocationsForPayment($db,$signed['uuid_payment'],true) as $r)
            $roots[$r['UUID_MOVEMENT']]=$r;
        $byMember=[];
        foreach($selection['lots'] as $lot=>$p){
            $id=$p['enrollment_id'];$r=$roots[$lot]??null;
            self::need(isset($scope['members'][$id])&&is_array($r)&&(int)$r['ID_INSC_DESTI']===$id
                &&DecimalAmount::cents($r['IMPORT'])>=$p['cents']
                &&self::rows($db,'SELECT case_id FROM pending_refund_lot WHERE lot_uuid=? LIMIT 1 FOR UPDATE',[$lot])===[]);
            $byMember[$id][$lot]=$p;
        }
        $cases=new PendingRefundCases($db);$result=[];ksort($byMember,SORT_NUMERIC);
        foreach($byMember as $id=>$selected){
            $person=self::rows($web,'SELECT ID,IDPAG,NOM,COGNOMS,DNI,CURS,`ANY`,MES,A_PAGAR,PAGAMENT FROM inscripcions WHERE ID=? FOR UPDATE',[$id]);
            self::need(count($person)===1&&(int)$person[0]['IDPAG']===$scope['idpag']);
            $person=$person[0];$paid=DecimalAmount::cents($person['PAGAMENT']);$price=DecimalAmount::cents($person['A_PAGAR']);
            if($scope['owner']==='USOC'){
                $edition=sprintf('%s:%02d:%s',$person['ANY'],(int)$person['MES'],$person['CURS']);
                $commercial=CourseCancellationSpecialistLease::load($web,['enrollment_id'=>$id,'owner'=>'USOC','edition_id'=>$edition]);
                self::need($commercial['idpag']===$scope['idpag']&&array_keys($commercial['members'])===[$id]
                    &&$commercial['members'][$id]['usoc_model']==='ENTITY_FINANCING');
                foreach($selected as $lot=>$p){
                    $case=RefundRegistrationSharedFamily::assertStudentInvoice($db,$id,$scope['idpag'],$roots[$lot]['UUID_FACTURA']);
                    // Protect the student's own contract amount, never the entity share.
                    self::need(DecimalAmount::cents($case['STUDENT_AMOUNT'])===$price);
                }
                CourseCancellationSpecialistLease::assertIdlePay($db,$commercial);
            }
            self::assertMemberExcess($selected,$paid,$price);
            $lots=[];$sum=0;$owner=null;$invoices=[];
            foreach($selected as $lot=>$p){
                self::need($p['paid_cents']===$paid&&($owner===null||$owner===$p['owner_key']));
                $owner=$p['owner_key'];$sum+=$p['cents'];
                $lots[$lot]=['enrollment_id'=>$id,'cents'=>$p['cents']];
                $r=$roots[$lot];$inv=$r['UUID_FACTURA'];
                $h=self::rows($db,'SELECT NUM_VISIBLE,TIPUS_FACTURA,TOTAL FROM factura WHERE UUID_FACTURA=? FOR UPDATE',[$inv]);
                self::need(count($h)===1);
                $invoices[$inv]=['number'=>$h[0]['NUM_VISIBLE'],'type'=>$h[0]['TIPUS_FACTURA'],'cents'=>DecimalAmount::cents($h[0]['TOTAL'])];
            }
            $course=self::rows($web,'SELECT NOM_CURS FROM curs WHERE `ANY`=? AND MES=? AND CURS=? FOR SHARE',[$person['ANY'],$person['MES'],$person['CURS']]);
            self::need(count($course)===1);
            $display=['reference'=>$order,'student'=>trim($person['NOM'].' '.$person['COGNOMS']),'dni'=>$person['DNI'],
                'course'=>$course[0]['NOM_CURS'],'course_code'=>$person['CURS'],
                'origin'=>$original['diagnostic_kind']==='DUPLICATE_REVIEW'?'Pagament duplicat':'Excés',
                'specialist_role'=>$scope['owner'],'fiscal_status'=>'PENDING_REVIEW','invoices'=>array_values($invoices),
                'charges'=>[['reference'=>$order,'owner'=>'Titular acreditat','method'=>'REDSYS','cents'=>$sum]]];
            $evidence=static function(PDO $s,int $enrollment,array $all,?int $destination)use($db,$web,$scope,$id,$paid,$price,$selected):array{
                self::need($db===$s&&$enrollment===$id&&$destination===null);
                $verified=[];
                foreach($all as $lot=>$root){
                    $certificate=CourseCancellationSpecialistFac044::verifiedReceiptOwner($s,$web,$scope+['enrollment_id'=>$id],$lot,$root);
                    if(isset($selected[$lot])){
                        self::need($certificate['owner_key']===$selected[$lot]['owner_key']
                            &&$certificate['certificate_fingerprint']===$selected[$lot]['certificate_fingerprint']);
                    }
                    $verified[$lot]=true;
                }
                self::need(array_diff_key($selected,$all)===[]);
                return ['web_cents'=>$paid,'protected_cents'=>$price,'verified_lots'=>$verified];
            };
            $origin='SPECIALIST_EXCESS:'.$order.':'.$id;
            $hash=hash('sha256',$origin);
            $case=substr($hash,0,8).'-'.substr($hash,8,4).'-8'.substr($hash,13,3).'-a'.substr($hash,17,3).'-'.substr($hash,20,12);
            $result[]=$cases->reserveDirect($case,$origin,RedsysUnallocatedReceiptOwner::ACTOR,'Conciliació bancària',
                $display,$lots,$selection['grants'],true,$evidence);
        }
        $handoff=RedsysReceiptDisposition::specialistHandoff($db,$order,$signed['receipt_sha256']);
        sort($result,SORT_STRING);$actual=$handoff['monetary_case_ids'];sort($actual,SORT_STRING);
        self::need($result===$actual&&$handoff['receipt_reserved_cents']===array_sum(array_column($selection['lots'],'cents')));
        // The signed original graph was checked before the writes; bind the
        // exact new canonical reservation graph, not an invented hash.
        self::need($handoff['assignment_sha256']===$signed['assignment_sha256']);
        return $signed+['monetary_case_ids'=>$result,'receipt_reserved_cents'=>$handoff['receipt_reserved_cents'],
            'handoff_sha256'=>$handoff['handoff_sha256']];
    }
}
