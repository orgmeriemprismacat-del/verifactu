<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\NotificationOutboxRepository;

/** Projected manual review -> durable, generic, idempotent private notification. */
final class DiscountEvidenceNoticeQueueService
{
    public function queue(\PDO $sif, \PDO $web, string $reviewRequest, bool $apply):array
    {
        if($sif->inTransaction()||$web->inTransaction())throw new \LogicException('UC116 notice queuer owns SIF transaction.');
        if(!preg_match('/^[A-Za-z0-9._:-]{8,120}$/D',$reviewRequest))throw SifException::validation('Invalid documentary review request.');
        $sif->beginTransaction();
        try{
            $q=$sif->prepare('SELECT w.REQUEST_ID, w.STATUS AS WORK_STATUS, v.STATUS AS DECISION_STATUS, '
                .'o.SOURCE_TYPE,o.SOURCE_ID,o.CLASSIFICATION,o.UUID_INTENT,o.UUID_FACTURA, '
                .'JSON_UNQUOTE(JSON_EXTRACT(v.RULE_SNAPSHOT_JSON,\'$.idpag\')) AS IDPAG '
                .'FROM discount_evidence_work w JOIN discount_validation v ON v.UUID_VALIDATION=w.UUID_VALIDATION '
                .'JOIN commercial_operation o ON o.UUID_OPERATION=v.UUID_OPERATION '
                ."WHERE w.REQUEST_ID=? AND w.WORK_KIND='REVIEW' FOR UPDATE");
            $q->execute([$reviewRequest]);$results=$q->fetchAll(\PDO::FETCH_ASSOC);
            if(count($results)!==1||!ctype_digit((string)($results[0]['SOURCE_ID']??'')))throw SifException::conflict('UC116 projected review is missing or ambiguous.');
            $state=$results[0];$id=(int)$state['SOURCE_ID'];$idpag=(int)$state['IDPAG'];
            if($id<=0||$idpag<=0)throw SifException::conflict('UC116 projected review source invalid.');
            $stmt=$web->prepare('SELECT ID,IDPAG,CORREU,TIPUS_DESC,VALID_DESC,`INSC CURS`,PAGAMENT '
                .'FROM inscripcions WHERE IDPAG=? LIMIT 2');
            $stmt->execute([$idpag]);$enrollment=$stmt->fetchAll(\PDO::FETCH_ASSOC);
            if(count($enrollment)!==1)throw SifException::conflict('UC116 notice WEB enrollment is missing or duplicate.');
            $stmt=$web->prepare('SELECT ID_INSC,IDPAG,REQUEST_ID,ORIGINAL_TYPE,STATE '
                .'FROM discount_documentary_projection WHERE ID_INSC=? LIMIT 2');
            $stmt->execute([$id]);$projection=$stmt->fetchAll(\PDO::FETCH_ASSOC);
            if(count($projection)!==1)throw SifException::conflict('UC116 WEB projection missing or ambiguous.');
            $plan=(new DiscountEvidenceNoticePlan())->build($state,$enrollment[0],$projection[0]);
            if(!$apply){$sif->rollBack();return ['checked'=>true,'enqueue'=>false,'template_code'=>$plan['template_code']];}
            $result=(new NotificationOutboxRepository(new UuidGenerator()))->enqueue($sif,$plan);
            $sif->commit();
            return ['checked'=>true,'enqueue'=>true,'status'=>$result['status'],
                'idempotency_reused'=>$result['idempotency_reused']];
        } catch(\Throwable $e){if($sif->inTransaction())$sif->rollBack();throw $e;}
    }
}
