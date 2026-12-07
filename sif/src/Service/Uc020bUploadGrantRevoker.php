<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * Administrative REVOKE-ONLY of the WEB upload grant.
 * A revoked upload right can never be revived by the enrollment bridge.
 * This action never grants SUBMIT_EVIDENCE, READ_EVIDENCE or DECIDE_DISCOUNT.
 */
final class Uc020bUploadGrantRevoker
{
    /** @return array{allowed:bool,already_granted:bool,applied:bool,revoked:bool} */
    public function revoke(\PDO $sif, string $validation, string $actor): array
    {
        if ($sif->inTransaction()
            || preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/Di', $validation) !== 1
            || preg_match('/^[A-Za-z0-9@._:-]{1,100}$/D', $actor) !== 1) {
            throw SifException::validation('UC020b upload grant revocation scope invalid.');
        }
        $sif->beginTransaction();
        try {
            $q=$sif->prepare("SELECT v.STATUS,v.RULE_SNAPSHOT_JSON,o.SOURCE_TYPE,o.SOURCE_CHANNEL,
                o.PRICE_SNAPSHOT_JSON
                FROM discount_validation v JOIN commercial_operation o
                ON o.UUID_OPERATION=v.UUID_OPERATION
                WHERE v.UUID_VALIDATION=? FOR UPDATE");
            $q->execute([$validation]);
            $rows=$q->fetchAll(\PDO::FETCH_ASSOC);
            if (count($rows)!==1
                || !in_array($rows[0]['STATUS']??null,['PENDING','APPROVED','REJECTED'],true)
                || ($rows[0]['SOURCE_TYPE']??null)!=='INSCRIPCIO'
                || ($rows[0]['SOURCE_CHANNEL']??null)!=='WEB') {
                throw SifException::conflict('UC020b upload grant owner not found.');
            }
            $rule=json_decode((string)($rows[0]['RULE_SNAPSHOT_JSON']??''),true);
            $snapshot=json_decode((string)($rows[0]['PRICE_SNAPSHOT_JSON']??''),true);
            if (!is_array($rule) || !is_array($snapshot)
                || ($rule['kind']??null)!=='SENSITIVE_DOCUMENTARY_PENDING'
                || ($snapshot['schema']??null)!=='UC020B_WEB_PENDING_V1') {
                throw SifException::conflict('UC020b upload grant owner not canonical.');
            }
            $q=$sif->prepare("SELECT REVOKED_AT,GRANTED_BY FROM discount_evidence_access_grant
                WHERE UUID_VALIDATION=? AND ACTOR_ID=? AND ACTION_CODE='SUBMIT_EVIDENCE'
                FOR UPDATE");
            $q->execute([$validation,$actor]);
            $grants=$q->fetchAll(\PDO::FETCH_ASSOC);
            if (count($grants)>1) {
                throw SifException::conflict('UC020b upload grant is ambiguous.');
            }
            if ($grants===[]) {
                $sif->commit();
                return ['allowed'=>false,'already_granted'=>false,'applied'=>false,'revoked'=>false];
            }
            if (($grants[0]['GRANTED_BY']??null)!=='UC020B_ENROLLMENT_BRIDGE') {
                throw SifException::forbidden('UC020b owner may revoke only bridge-owned upload grants.');
            }
            if ($grants[0]['REVOKED_AT']!==null) {
                $sif->commit();
                return ['allowed'=>true,'already_granted'=>true,'applied'=>false,'revoked'=>true];
            }
            $q=$sif->prepare("UPDATE discount_evidence_access_grant SET REVOKED_AT=UTC_TIMESTAMP()
                WHERE UUID_VALIDATION=? AND ACTOR_ID=? AND ACTION_CODE='SUBMIT_EVIDENCE'
                AND GRANTED_BY='UC020B_ENROLLMENT_BRIDGE' AND REVOKED_AT IS NULL");
            $q->execute([$validation,$actor]);
            if ($q->rowCount()!==1) {
                throw SifException::conflict('UC020b upload grant revocation raced.');
            }
            $sif->commit();
            return ['allowed'=>true,'already_granted'=>true,'applied'=>true,'revoked'=>true];
        } catch(\Throwable $e) {
            if($sif->inTransaction())$sif->rollBack();
            throw $e;
        }
    }
}
