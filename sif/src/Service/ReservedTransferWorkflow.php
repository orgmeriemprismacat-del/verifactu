<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Repository\EnrollmentFundMovementRepository;

/** Signed FAC044 commands. Selection and approval belong to private readers.
 * Each preview is rolled back. Confirmation repeats the entire locked read. */
final class ReservedTransferWorkflow
{
    public static function validate(array $c):void
    {
        $confirm=in_array($c['action']??null,['transfer_confirm','transfer_status'],true);
        $fields=['action','origin','destination','case_id'];
        if ($confirm) array_push($fields,'version','digest');
        if ((!$confirm&&($c['action']??null)!=='transfer_preview')||count($c)!==count($fields)
            ||array_diff($fields,array_keys($c))||!TransitionalReservedTransferDecision::uuid($c['case_id'])
            ||!is_int($c['origin'])||!is_int($c['destination'])||min($c['origin'],$c['destination'])<1
            ||max($c['origin'],$c['destination'])>2147483647||$c['origin']===$c['destination']
            ||($confirm&&(!is_int($c['version'])||$c['version']<1||$c['version']>=4294967295||!is_string($c['digest'])
                ||!preg_match('/^[a-f0-9]{64}$/D',$c['digest'])))) throw new \DomainException();
    }

    public static function proposal(array $scope,array $baseline,array $source,array $held,array $choice,int $dest):array
    {
        $origin=$scope['origin'];
        $parts=TransitionalReservedTransferDecision::map($choice['parts']??[]);
        $ref=$choice['approval_ref']??null;
        if (!is_string($ref)||trim($ref)===''||strlen($ref)>160||isset($source['ownership_review_only'])
            ||isset($source['course_change_authorization'])||($source['web_cents']??null)!==$baseline[$origin]['before_cents']
            ||PendingRefundCases::availabilityForLots($source,$held)['status']!=='CALCULATED') throw new \DomainException();
        $partition=TransitionalMassCancellationFundPlan::reservationPartition($source['eligible_lots'],$held,
            $scope['own'],$parts,'TRANSFER',false);
        $roots=array_intersect_key($source['receipt_roots_by_lot'],$parts);
        ksort($roots,SORT_STRING);
        $n=$partition['selected_cents'];
        $input=['idempotency_key'=>'FAC044|TRANSFER|'.$scope['case_id'].'|'.$scope['version'],
            'source_enrollment_id'=>$origin,'target_enrollment_id'=>$dest,
            'amount'=>intdiv($n,100).'.'.str_pad((string)($n%100),2,'0',STR_PAD_LEFT)];
        $payload=(new EnrollmentFundTransferPayloadBuilder())->build($input);
        TransitionalEnrollmentFundTransferGuard::batchChildren($payload,$parts,$roots);
        $approval=['case_id'=>$scope['case_id'],'version'=>$scope['version'],'actor_id'=>$scope['actor_id'],
            'approval_ref'=>$ref,'payload'=>$payload,'parts'=>$parts,'roots'=>$roots,'baseline'=>$baseline,
            'own_reservation'=>$scope['own']];
        $digest=hash('sha256',json_encode($approval,JSON_THROW_ON_ERROR));
        return ['input'=>$input,'approval'=>$approval,'preview'=>['status'=>'PREVIEW','version'=>$scope['version'],
            'digest'=>$digest,'origin'=>$origin,'destination'=>$dest,'amount'=>$n,'remaining'=>$partition['pending_cents']]];
    }

    public static function run(PDO $db,array $base,array $identity,array $cmd,array $private):array
    {
        self::validate($cmd);
        if (getenv('SIF_ENV')!=='development'||$db->inTransaction()
            ||getenv('SIF_TRANSITIONAL_RESERVED_TRANSFER_DEV')!=='1'||getenv('SIF_PENDING_REFUNDS_WRITE_DEV')!=='1'
            ||getenv('SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_DEV')!=='1'
            ||array_diff(['FAC044_WRITE','FAC044_TRANSFER'],$identity['roles'])
            ||!array_intersect(array_diff($identity['roles'],['FAC044_WRITE','FAC044_TRANSFER']),$private['roles']??[]))
            throw new \DomainException();
        if ($cmd['action']==='transfer_status') {
            return (new PendingRefundCases($db))->ownTransferStatus($cmd,$identity['actor_id']);
        }
        if (($private['signed_approval']??false)===true) $private=SignedReservedTransferApproval::providers($private);
        foreach (['selection','authorization','all_channel_fence','assert_fence_held','release_fence'] as $name)
            if (!($private[$name]??null) instanceof \Closure) throw new \LogicException('Missing private transfer reader');
        $web=ConnectionFactory::makeLegacy(['legacy_db'=>$private['web_db']]);
        $ids=[$cmd['origin'],$cmd['destination']];sort($ids,SORT_NUMERIC);
        $locks=[];$failure=null;$leaseAttempted=false;$leaseScope=null;
        try {
            foreach ($ids as $id) {
                $name='SIF.CURS.'.substr(hash('sha256',(string)$id),0,40);
                $q=$db->prepare('SELECT GET_LOCK(?, 5)');$q->execute([$name]);
                if ((string)$q->fetchColumn()!=='1') throw new \DomainException();
                $locks[]=$name;
            }
            if (!$web->beginTransaction()) throw new \RuntimeException();
            $run=static function(PDO $db) use ($web,$base,$identity,$private,$ids,$cmd,$locks,&$leaseAttempted,&$leaseScope):array {
                CourseReceiptOwnershipJournal::assertEvidenceConnections($db,$web);
                SensitiveDiscountPaymentFence::lockAndAssertIds($db,$ids);
                $actor=$identity['actor_id'];$origin=$cmd['origin'];$dest=$cmd['destination'];
                $q=$db->prepare('SELECT version FROM pending_refund_case WHERE case_id=? FOR UPDATE');
                $q->execute([$cmd['case_id']]);$version=(int)$q->fetchColumn();
                if (isset($cmd['version'])&&$cmd['version']!==$version) throw new \DomainException();
                $queue=new PendingRefundCases($db);
                $scope=$queue->lockedOwnTransferReservation($cmd['case_id'],$version,$actor,$origin);
                $baseline=(new TransitionalEnrollmentPaymentProjection())->capturePreEffectBaseline($db,$web,$ids);
                // This picker only lists enrollments on the same student's page.
                // This check limits navigation scope. It never certifies ownership.
                $same=$web->prepare("SELECT ID,DNI FROM inscripcions WHERE ID IN (?,?) ORDER BY ID FOR UPDATE");
                $same->execute($ids);
                $students=$same->fetchAll(PDO::FETCH_ASSOC);
                if (count($students)!==2 || trim((string)$students[0]['DNI'])===''
                    || $students[0]['DNI']!==$students[1]['DNI']) throw new \DomainException();
                $providers=$private['providers'];
                if (!($providers['ownership_receipt_approval']??null) instanceof \Closure
                    ||!($providers['destination_consent_service']??null) instanceof CourseDestinationConsent)
                    throw new \LogicException('Missing receipt or consent authority');
                $evidence=CourseTermsFundEvidence::commercialEvidence($web,$providers);
                $snapshot=new TransitionalEnrollmentFundSnapshot();
                $source=$snapshot->read($db,$origin,$evidence,$dest);
                $choice=$private['selection']($db,$web,$scope,$dest,$baseline,$source);
                $plan=self::proposal($scope,$baseline,$source,$queue->reservations($origin),$choice,$dest);
                $a=$plan['approval'];$preview=$plan['preview'];
                $checkpoint=static function(PDO $sif,PDO $web,array $approval,string $phase) use ($private,$locks):bool {
                    if ($private[$phase]($sif,$web,$approval)!==true) return false;
                    CourseReceiptOwnershipJournal::assertEvidenceConnections($sif,$web);
                    foreach ($locks as $name) {
                        $q=$sif->prepare('SELECT IS_USED_LOCK(?)=CONNECTION_ID()');$q->execute([$name]);
                        if ((string)$q->fetchColumn()!=='1') return false;
                    }
                    return true;
                };
                $fence=static function(PDO $sif,PDO $web,array $a) use ($checkpoint,&$leaseAttempted,&$leaseScope):bool {
                    if ($leaseAttempted) throw new \LogicException('Transfer lease already attempted');
                    $leaseAttempted=true;$leaseScope=$a;
                    return $checkpoint($sif,$web,$a,'all_channel_fence');
                };
                $held=static fn(PDO $sif,PDO $web,array $a):bool=>$checkpoint($sif,$web,$a,'assert_fence_held');
                if ($cmd['action']==='transfer_preview') {
                    $proof=$private['authorization']($db,$web,$a);
                    if (($proof['approved']??null)!==true||($proof['approval_ref']??null)!==$a['approval_ref']
                        ||($proof['scope_sha256']??null)!==$preview['digest']||($proof['fiscal_resolved']??null)!==true
                        ||($proof['requires_invoice_scope']??null)!==false||!$fence($db,$web,$a)||!$held($db,$web,$a)) throw new \DomainException();
                    return $preview;
                }
                if (!hash_equals($preview['digest'],$cmd['digest'])) throw new \DomainException();
                $audit=(new PaymentAuditContextFactory())->build($base,$identity,[],'REALLOCATE','INTRANET','FAC044_TRANSFER');
                $writer=new EnrollmentFundTransferService(new TransactionRunner($db),
                    new EnrollmentFundMovementRepository(new UuidGenerator()),new EnrollmentFundTransferPayloadBuilder());
                $guard=new TransitionalEnrollmentFundTransferGuard($writer,$snapshot);
                $result=$guard->transferReservedBatchAndPrepareProjectionInTransaction($db,$web,$plan['input'],$a['parts'],
                    $a['roots'],$evidence,$scope['case_id'],$version,$actor,$actor,$a['approval_ref'],$audit,$private['authorization'],$fence,$held);
                return ['status'=>$result['status'],'operation'=>$result['projection']['operation'],'amount'=>$preview['amount'],'remaining'=>$preview['remaining']];
            };
            if ($cmd['action']==='transfer_preview') {
                if (!$db->beginTransaction()) throw new \RuntimeException();
                $result=$run($db);
                if (!$db->rollBack()) throw new \RuntimeException();
                return $result;
            }
            $committed=(new TransactionRunner($db))->run($run);
        } catch (\Throwable $e) { $failure=$e;throw $e; }
        finally {
            $bad=false;
            foreach ([$db,$web] as $connection) {
                try { if ($connection->inTransaction()&&!$connection->rollBack()) $bad=true; }
                catch (\Throwable) { $bad=true; }
            }
            if ($leaseAttempted&&!$bad) {
                try { if ($private['release_fence']($db,$web,$leaseScope)!==true) $bad=true; }
                catch (\Throwable) { $bad=true; }
            }
            foreach (array_reverse($locks) as $name) {
                try {
                    $q=$db->prepare('SELECT RELEASE_LOCK(?)');$q->execute([$name]);
                    if ((string)$q->fetchColumn()!=='1') $bad=true;
                } catch (\Throwable) { $bad=true; }
            }
            if ($bad) throw new \RuntimeException('Check original FAC044 case before retry',0,$failure);
        }
        return ReservedTransferProjection::afterCommit($base,$committed);
    }
}
