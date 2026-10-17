<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\NotificationOutboxRepository;

/** Durable notification intent only; WEB decision and SIF work must agree. */
final class DiscountEvidenceDecisionNotificationService
{
    public function __construct(private NotificationOutboxRepository $outbox,
        private DiscountEvidenceDecisionNotificationPlan $plan) {}

    public function enqueueCommitted(\PDO $sif,\PDO $web,int $idInsc): array
    {
        if ($idInsc<1) throw SifException::validation('Invalid UC116 enrollment notice.');
        if ($sif->inTransaction() || $web->inTransaction()) {
            throw new \LogicException('UC116 notice owns its transaction.');
        }
        $sif->beginTransaction();
        try {
            $cases=$this->many($sif,'SELECT w.REQUEST_ID,w.STATUS AS WORK_STATUS,'
                .'v.UUID_VALIDATION,v.STATUS AS DECISION,v.SUBJECT_PARTY_KEY,v.DISCOUNT_TYPE,'
                .'o.SOURCE_TYPE,o.SOURCE_ID,o.PRODUCT_CODE,o.PRODUCT_EDITION '
                .'FROM commercial_operation o '
                .'JOIN discount_validation v ON v.UUID_OPERATION=o.UUID_OPERATION '
                ."JOIN discount_evidence_work w ON w.UUID_VALIDATION=v.UUID_VALIDATION AND w.WORK_KIND='REVIEW' "
                ."WHERE o.SOURCE_TYPE='UC116_DOC' AND o.SOURCE_ID=? LIMIT 2 FOR UPDATE",[(string)$idInsc]);
            if (count($cases)!==1) throw SifException::conflict('UC116 notice case is not unique.');
            $case=$cases[0];$decision=(string)$case['DECISION'];$status=(string)$case['WORK_STATUS'];
            if (!in_array((string)$case['DISCOUNT_TYPE'],['5','6','7','8'],true)
                || !in_array($decision,['APPROVED','REJECTED'],true)
                || ($decision==='APPROVED' && $status!=='PROJECTED')
                || ($decision==='REJECTED' && !in_array($status,['AWAITING_RECONFIRMATION','OFFER_ACCEPTED'],true))) {
                throw SifException::conflict('UC116 review is not commercially projected.');
            }
            $enrollments=$this->many($web,'SELECT ID,IDPAG,CORREU,DNI,CURS,`ANY`,MES,TIPUS_DESC,VALID_DESC '
                .'FROM inscripcions WHERE ID=? LIMIT 2',[$idInsc]);
            $offers=$this->many($web,'SELECT UUID_VALIDATION,REQUEST_ID,ID_INSC,IDPAG,DECISION,STATE,'
                .'ORIGINAL_TYPE,TARGET_TYPE FROM discount_documentary_projection WHERE ID_INSC=? LIMIT 2',[$idInsc]);
            if(count($enrollments)!==1 || count($offers)!==1) {
                throw SifException::conflict('UC116 notice WEB source unavailable.');
            }
            $webRow=$enrollments[0];$offer=$offers[0];
            $idpag=(int)($webRow['IDPAG']??0);
            $normalized=strtoupper((string)preg_replace('/[\s.\-]+/u','',trim((string)($webRow['DNI']??''))));
            $edition=(string)$webRow['ANY'].'/'.str_pad((string)$webRow['MES'],2,'0',STR_PAD_LEFT);
            $state=(string)$offer['STATE'];
            if ($idpag<1 || (string)$webRow['ID']!==(string)$idInsc
                || (string)$offer['IDPAG']!==(string)$idpag
                || (string)$offer['ID_INSC']!==(string)$idInsc
                || (string)$offer['REQUEST_ID']!==(string)$case['REQUEST_ID']
                || (string)$offer['UUID_VALIDATION']!==(string)$case['UUID_VALIDATION']
                || (string)$offer['DECISION']!==$decision
                || (string)$offer['ORIGINAL_TYPE']!==(string)$case['DISCOUNT_TYPE']
                || !hash_equals((string)$case['SUBJECT_PARTY_KEY'],
                    'legacy-dni-sha256:'.hash('sha256',$normalized))
                || (string)$webRow['CURS']!==(string)$case['PRODUCT_CODE']
                || $edition!==(string)$case['PRODUCT_EDITION']
                || ($decision==='APPROVED' && ($state!=='APPLIED'
                    || (string)$webRow['VALID_DESC']!=='1'
                    || (string)$webRow['TIPUS_DESC']!==(string)$case['DISCOUNT_TYPE']))
                || ($decision==='REJECTED' && !in_array($state,['AWAITING_RECONFIRMATION','ACCEPTED'],true))
                || ($decision==='REJECTED' && $state==='AWAITING_RECONFIRMATION'
                    && (string)$webRow['VALID_DESC']!=='0')
                || ($decision==='REJECTED' && $state==='ACCEPTED'
                    && ((string)$webRow['VALID_DESC']!=='1'
                        || (string)$webRow['TIPUS_DESC']!==(string)$offer['TARGET_TYPE']))) {
                throw SifException::conflict('UC116 notice WEB/SIF decision drifted.');
            }
            // WEB email is never persisted directly to the SIF outbox.
            $message=$this->plan->build($idInsc,$idpag,(string)$webRow['CORREU'],
                $decision,$state,(string)$case['REQUEST_ID']);
            $result=$this->outbox->enqueue($sif,$message);
            $sif->commit();
            return ['status'=>$result['status'],'uuid_notification'=>$result['uuid_notification'],
                'idempotency_reused'=>$result['idempotency_reused']];
        }catch(\Throwable $error) {
            if($sif->inTransaction())$sif->rollBack();
            throw $error;
        }
    }
    private function many(\PDO $db,string $sql,array $params): array
    {
        $stmt=$db->prepare($sql);$stmt->execute($params);
        $rows=$stmt->fetchAll(\PDO::FETCH_ASSOC);
        return is_array($rows)?$rows:[];
    }
}