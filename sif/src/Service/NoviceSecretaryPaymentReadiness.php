<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/** Only new secretary payment accesses: a WEB status alone is no SIF checkpoint. */
final class NoviceSecretaryPaymentReadiness
{
    public static function assertReady(\PDO $sif,\PDO $web,int $id,bool $requireNovice=false): void
    {
        $legacy=self::rows($web,'SELECT i.CURS,i.DNI,r.VALIDAT FROM inscripcions i
            JOIN recent_titulat r ON r.ID_INSC=i.ID WHERE i.ID=? LIMIT 2',[$id]);
        if ($legacy===[]) {
            if ($requireNovice) throw SifException::conflict('A current novice review is required for this payment access.');
            return;
        }
        if (count($legacy)!==1
            || !in_array($legacy[0]['VALIDAT']??null,[1,2,'1','2'],true)) {
            throw SifException::conflict('Novice validation remains unresolved.');
        }
        $rows=self::rows($sif,"SELECT op.*,j.STATE AS JOURNAL_STATE,j.DESIRED_VALIDAT,
                v.STATUS AS DECISION_STATUS,v.SUBJECT_PARTY_KEY,p.PARTY_KEY,p.NIF_CIF
            FROM novice_secretary_decision_journal j
            JOIN commercial_operation op ON op.UUID_OPERATION=j.UUID_OPERATION
            JOIN discount_validation v ON v.UUID_OPERATION=op.UUID_OPERATION AND v.DISCOUNT_TYPE='NOVICE_TEACHER'
            JOIN commercial_operation_party p ON p.UUID_OPERATION=op.UUID_OPERATION AND p.PARTY_ROLE='PARTICIPANT'
            WHERE j.ID_INSC=? LIMIT 2",[$id]);
        $expected=(int)$legacy[0]['VALIDAT']===1?'VALIDATED':'REJECTED';
        if (count($rows)!==1 || ($rows[0]['JOURNAL_STATE']??null)!=='OUTBOX_QUEUED'
            || (string)($rows[0]['SOURCE_ID']??'')!==(string)$id
            || ($rows[0]['PRODUCT_CODE']??null)!==$legacy[0]['CURS']
            || (int)($rows[0]['DESIRED_VALIDAT']??0)!==(int)$legacy[0]['VALIDAT']
            || ($rows[0]['DECISION_STATUS']??null)!==$expected
            || trim((string)($rows[0]['PARTY_KEY']??''))===''
            || ($rows[0]['SUBJECT_PARTY_KEY']??null)!==$rows[0]['PARTY_KEY']
            || self::identity((string)($legacy[0]['DNI']??''))===''
            || self::identity((string)($legacy[0]['DNI']??''))!==self::identity((string)($rows[0]['NIF_CIF']??''))) {
            throw SifException::conflict('Novice decision payment checkpoint is inconsistent.');
        }
        NoviceSecretaryOperationPolicy::assertProjected($rows[0]);
    }
    private static function identity(string $s): string
    {return strtoupper((string)preg_replace('/[\s.\-]+/u','',trim($s)));}
    private static function rows(\PDO $db,string $sql,array $args): array
    {
        $q=$db->prepare($sql);
        if ($q===false || !$q->execute($args)) throw SifException::unavailable('Novice payment readiness unavailable.');
        $rows=$q->fetchAll(\PDO::FETCH_ASSOC);
        if(!is_array($rows)||!in_array($q->errorCode(),['00000','02000'],true))
            throw SifException::unavailable('Novice payment readiness result incomplete.');
        return $rows;
    }
}
