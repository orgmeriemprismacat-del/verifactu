<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

/** Private bridge consumer. SIF owns all intents, bank custody and fiscal issuance.
 * Every partial result is persisted by the owner before the next line; a retry
 * reuses that exact order through the canonical course checkout lock/reuse path.
 */
final class Uc130CourseCheckoutConsumer
{
    public function __construct(private RedsysCoursePaymentIntentService $owner, private string $grantSecret,
        private int $timeoutSeconds=8)
    {
        if (strlen($grantSecret) < 32) throw new \InvalidArgumentException('UC130 grant key must contain at least 32 bytes');
        if($timeoutSeconds<1||$timeoutSeconds>30)throw new \InvalidArgumentException('UC130 checkout timeout must be between 1 and 30 seconds');
    }

    public function consume(\PDO $sif, \PDO $web, \PDO $commercial, array $signedGrant): array
    {
        if ($sif === $web || $sif === $commercial || $web === $commercial
            || $sif->inTransaction() || $web->inTransaction() || $commercial->inTransaction()) {
            throw new \LogicException('UC130 consumer requires three independent transaction boundaries');
        }
        $limits=Uc130CheckoutWaitLimits::apply([$sif,$web,$commercial],$this->timeoutSeconds);
        $completed=false;
        try{
        // Same outer admission as the commercial receipt fence. Acquire before
        // ANY WEB/commercial row lock to avoid inversion across three servers.
        $schema=(string)$sif->query('SELECT DATABASE()')->fetchColumn();
        if ($schema==='') throw \Prisma\Sif\Exception\SifException::unavailable('UC130 SIF admission schema is unavailable');
        $name='uc130:admission:'.substr(hash('sha256',$schema),0,32);
        try {$q=$sif->prepare('SELECT GET_LOCK(?,?)');$q->execute([$name,$this->timeoutSeconds]);$acquired=$q->fetchColumn();}
        catch(\Throwable) {throw \Prisma\Sif\Exception\SifException::unavailable('UC130 SIF admission lock is unavailable');}
        if ($acquired!==1 && $acquired!=='1') throw \Prisma\Sif\Exception\SifException::unavailable('UC130 economic preparation is busy; retry the same request');
        try {$result=$this->consumeUnderAdmission($sif,$web,$commercial,$signedGrant);$completed=true;return $result;}
        finally {
            try {$q=$sif->prepare('SELECT RELEASE_LOCK(?)');$q->execute([$name]);$released=$q->fetchColumn();}
            catch(\Throwable) {throw \Prisma\Sif\Exception\SifException::unavailable('UC130 SIF admission release is unavailable; reconcile the original request');}
            if($released!==1 && $released!=='1') throw \Prisma\Sif\Exception\SifException::unavailable('UC130 SIF admission release was not confirmed; reconcile the original request');
        }
        }catch(\PDOException $error){
            if(in_array((int)($error->errorInfo[1]??0),[1205,1213],true))
                throw \Prisma\Sif\Exception\SifException::unavailable('UC130 checkout lock wait requires reconciliation of the original request');
            throw $error;
        }finally{$limits->restore($completed);}
    }

    private function consumeUnderAdmission(\PDO $sif, \PDO $web, \PDO $commercial, array $signedGrant): array
    {
        if ($sif === $web || $sif === $commercial || $web === $commercial
            || $sif->inTransaction() || $web->inTransaction() || $commercial->inTransaction()) {
            throw new \LogicException('UC130 consumer requires three independent transaction boundaries');
        }
        $commercial->beginTransaction();
        try {
            $web->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
            $web->beginTransaction();
            try {
                $proofs = Uc130CourseCheckoutContext::load($commercial, $web, $sif, $signedGrant, $this->grantSecret);
                $editions=[];
                foreach ($proofs as $proof) {
                    $i=$proof->context($web)['inscription'];
                    $editions[]=(string)($i['ANY']??'').':'.(string)($i['MES']??'').':'.(string)($i['CURS']??'');
                }
                return CourseCancellationIngressFence::withEditions($sif,$editions,function()use($proofs,$sif,$web,$commercial,$signedGrant):array {
                $results=[];
                foreach ($proofs as $proof) {
                    $context=$proof->context($web);
                    $result=$this->replayCompletedRequest($sif,$context,$proof->input());
                    if($result===null) $result=$this->owner->createForUc130Checkout($sif,$web,$proof);
                    $results[]=['id_insc'=>(int) $context['inscription']['ID']] + $result;
                }
                $web->commit();
                $commercial->commit();
                return ['handoff_id'=>$signedGrant['handoff_id'],'payload_hash'=>$signedGrant['payload_hash'],
                    'commercial_version'=>$signedGrant['commercial_version'],'owner_intents'=>$results,
                    'enrollment_ids'=>array_column($results,'id_insc'),'owner_snapshot_consumed'=>true,
                    'payment_authorized'=>false];
                });
            } catch (\Throwable $error) {
                if ($web->inTransaction()) $web->rollBack();
                throw $error;
            }
        } catch (\Throwable $error) {
            if ($commercial->inTransaction()) $commercial->rollBack();
            throw $error;
        }
    }
    private function replayCompletedRequest(\PDO $sif,array $context,array $input): ?array
    {
        $uuid=$input['existing_request_intent_uuid'] ?? null;
        if($uuid===null) return null;
        $records=new \Prisma\Sif\Repository\RedsysPaymentIntentRepository();
        $row=$records->findByUuid($sif,$uuid);
        if($row===null) throw \Prisma\Sif\Exception\SifException::conflict('UC130 original checkout request intent disappeared');
        $stored=json_decode((string)$row['SNAPSHOT_JSON'],true);
        if(!is_array($stored) || Uc130CourseCheckoutContext::hash($stored['uc130_checkout'] ?? null)!==Uc130CourseCheckoutContext::hash($context['uc130_checkout'])) {
            throw \Prisma\Sif\Exception\SifException::conflict('UC130 original checkout request receipt changed');
        }
        Uc130CourseCheckoutContext::assertSameAcademicDocument($stored['inscription'] ?? [], $context['inscription']);
        $status=(new RedsysCoursePaymentStatusService($records,new \Prisma\Sif\Repository\RedsysNotificationRepository(),
            new \Prisma\Sif\Repository\RedsysCallbackQueueRepository(new \Prisma\Sif\Domain\UuidGenerator())))
            ->status($sif,(string)$row['DS_ORDER'],(int)$row['IDPAG']);
        if(($status['status'] ?? null)==='PENDING') return null;
        if(!in_array($status['status'] ?? null,['CONFIRMED','PROCESSING'],true)) {
            throw \Prisma\Sif\Exception\SifException::conflict('UC130 original checkout request needs owner reconciliation');
        }
        return ['uuid_intent'=>$row['UUID_INTENT'],'ds_order'=>$row['DS_ORDER'],'idpag'=>(int)$row['IDPAG'],
            'source_id'=>(int)$row['SOURCE_ID'],'amount'=>$row['EXPECTED_AMOUNT'],
            'pending_before'=>$stored['payment']['pending_before'] ?? null,'currency'=>$row['CURRENCY'],
            'terminal'=>$row['TERMINAL'],'reused'=>true,'status'=>$status['status']];
    }

}
