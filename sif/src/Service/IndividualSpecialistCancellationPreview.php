<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\EditionCancellationManifestRepository as Editions;
use Prisma\Sif\Repository\EnrollmentPaymentFlowLockRepository as Locks;

/** Read the actual specialist owner and FAC044 partitions from an individual
 * withdrawal. This is deliberately not the CUR010 academic approval or a
 * reservation: the existing specialist writer must still authorize execution. */
final class IndividualSpecialistCancellationPreview
{
    private static function rows(PDO $db,string $sql,array $args):array
    {
        $q=$db->prepare($sql);
        if(!$q||!$q->execute($args))throw SifException::unavailable('Specialist withdrawal evidence unavailable');
        return $q->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function owner(array $row):?string
    {
        $owners=[];
        if(($row['TIPUS_INSC']??null)==='P')$owners[]='PACK';
        if(($row['TIPUS_INSC']??null)==='G')$owners[]='GRUP';
        if((int)($row['TIPUS_DESC']??0)===4||trim((string)($row['USOC_PAYMENT_MODEL']??''))!=='')$owners[]='USOC';
        if(($row['TIPUS_INSC']??null)==='R')return null;
        return count($owners)===1?$owners[0]:null;
    }

    public static function summarize(array $plan):array
    {
        $out=[];
        foreach($plan['partitions'] as $role=>$part){
            $out[]=['payer_role'=>$role==='STUDENT'?'ALUMNE':($role==='ENTITY'?'ENTITAT':($role==='UNPAID'?'SENSE_COBRAMENT':'TITULAR_ACREDITAT')),
                'receipt_cents'=>array_sum($part['lots']),'receipt_lots'=>count($part['lots']),
                'documents'=>count($part['invoice_ids'])];
        }
        return $out;
    }

    public function read(PDO $sif,PDO $web,int $id,string $actor):array
    {
        if(getenv('SIF_ENV')!=='development'||!ManualLinkedRuntime::fenceEnabled()
            ||$id<=0||$actor===''||$sif->inTransaction()||$web->inTransaction())
            throw SifException::forbidden('Specialist withdrawal preview unavailable');
        TransitionalBusinessRuntime::assertDatabase($sif,'sif');
        TransitionalBusinessRuntime::assertDatabase($web,'web');
        $sql="SELECT ID,`ANY`,MES,CURS,DNI,NOM,COGNOMS,TIPUS_INSC,TIPUS_DESC,USOC_PAYMENT_MODEL,
            `INSC CURS` AS state,DATA_BAIXA FROM inscripcions WHERE ID=?";
        $rows=self::rows($web,$sql,[$id]);$person=$rows[0]??[];
        $owner=self::owner($person);
        if (($person['state']??null)==='M') EnrollmentCancellationWebApproval::assertFinishedCourse($web,$id);
        if(count($rows)!==1||$owner===null||!in_array($person['state']??null,['0','1','M'],true)
            ||!in_array((string)($person['DATA_BAIXA']??''),['','0000-00-00','0000-00-00 00:00:00'],true))
            throw SifException::conflict('No unambiguous active specialist enrollment');
        $edition=sprintf('%s:%02d:%s',$person['ANY'],(int)$person['MES'],$person['CURS']);
        $binding=['owner'=>$owner,'enrollment_id'=>$id,'edition_id'=>$edition,'actor'=>$actor];
        $name=Editions::editionLock($edition);
        $session=$sif->query('SELECT CONNECTION_ID()')->fetchColumn();
        $q=$sif->prepare('SELECT GET_LOCK(?,0)');$q->execute([$name]);
        if((string)$q->fetchColumn()!=='1')throw SifException::conflict('Specialist edition busy');
        $fence=static function()use($sif,$name,$session):bool{
            $q=$sif->prepare('SELECT IS_USED_LOCK(?)');$q->execute([$name]);
            return (string)$q->fetchColumn()===(string)$session;
        };
        try{
            (new Editions())->assertIngressAvailable($sif,$edition);
            return CourseCancellationSpecialistLease::run($sif,$web,$binding,$fence,
                static function(callable $current,array $scope)use($sif,$web,$id,$binding,$person,$sql):array{
                    if(!$sif->beginTransaction())throw SifException::unavailable('Specialist preview transaction unavailable');
                    try{
                        if(!$web->beginTransaction())throw SifException::unavailable('Specialist WEB snapshot unavailable');
                        foreach(array_keys($scope['members']) as $member)(new Locks())->lockInscription($sif,$member);
                        if(!$current()||self::rows($web,$sql.' FOR SHARE',[$id])!==[$person])
                            throw SifException::conflict('Specialist enrollment changed');
                        CourseCancellationSpecialistLease::assertIdlePay($sif,$scope);
                        foreach(array_keys($scope['members']) as $member)InvoicePaymentReservationGuard::assertEnrollmentAvailable($sif,$member);
                        (new TransitionalEnrollmentPaymentProjection())->assertNoPending($sif,[$id]);
                        if((new PendingRefundCases($sif))->reservations($id)!==[])
                            throw SifException::conflict('Existing refund reservation requires review');
                        // ENTITY_FINANCING has its own fiscal allocation ledger.
                        // It must never be treated as an enrollment receipt lot.
                        if($binding['owner']==='USOC'&&$scope['members'][$id]['usoc_model']==='ENTITY_FINANCING'){
                            $quotas=UsocIndividualWithdrawalQuotas::read($sif,$id,$scope['idpag'],$scope['members'][$id]['payment_cents']);
                            if(!$current())throw SifException::conflict('Specialist commercial scope changed');
                            return ['ok'=>true,'read_only'=>true,'owner'=>'USOC','partitions'=>[],
                                'quotas'=>$quotas,'separate_entity_refund_review'=>true];
                        }
                        $plan=CourseCancellationSpecialistFac044::nativePlan($sif,$web,$binding,$scope,$person);
                        if(!$current())throw SifException::conflict('Specialist commercial scope changed');
                        return ['ok'=>true,'read_only'=>true,'owner'=>$binding['owner'],'partitions'=>self::summarize($plan)];
                    }finally{
                        if($web->inTransaction())$web->rollBack();
                        if($sif->inTransaction())$sif->rollBack();
                    }
                });
        }finally{
            if(!$fence())throw SifException::conflict('Specialist preview lease lost');
            $q=$sif->prepare('SELECT RELEASE_LOCK(?)');$q->execute([$name]);
            if((string)$q->fetchColumn()!=='1')throw SifException::conflict('Specialist preview lease release failed');
        }
    }
}
