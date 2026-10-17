<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/** User-confirmed replacement quote, with recoverable WEB-first / SIF-ack sequence. */
final class DiscountEvidenceOfferAcceptanceService
{
    public function accept(\PDO $sif, \PDO $web, int $idInsc, int $idpag,
        string $campusOrigin, string $campusUserId, string $requestId, bool $apply): array
    {
        if ($sif->inTransaction() || $web->inTransaction()) {
            throw new \LogicException('UC116 acceptance owns both transactions.');
        }
        if ($idInsc < 1 || $idpag < 1 || !preg_match('/^https:\/\/[a-z0-9.-]+$/D', $campusOrigin)
            || !preg_match('/^[1-9][0-9]*$/D', $campusUserId)) {
            throw SifException::validation('UC116 verified campus context invalid.');
        }
        $sif->beginTransaction();
        try {
            $cases=$this->many($sif,'SELECT o.UUID_OPERATION,o.SOURCE_TYPE,o.SOURCE_ID,o.CLASSIFICATION,'
                .'o.PRODUCT_CODE,o.PRODUCT_EDITION,o.UUID_INTENT,o.UUID_FACTURA,'
                .'v.UUID_VALIDATION,v.STATUS AS DECISION,v.SUBJECT_PARTY_KEY,'
                .'w.REQUEST_ID,w.STATUS AS WORK_STATUS '
                .'FROM commercial_operation o JOIN discount_validation v ON v.UUID_OPERATION=o.UUID_OPERATION '
                .'JOIN discount_evidence_work w ON w.UUID_VALIDATION=v.UUID_VALIDATION '
                ."AND w.WORK_KIND='REVIEW' WHERE o.SOURCE_TYPE='UC116_DOC' AND o.SOURCE_ID=? LIMIT 2 FOR UPDATE",
                [(string)$idInsc]);
            if (count($cases)!==1) throw SifException::conflict('UC116 decision work missing or ambiguous.');
            $case=$cases[0];
            $proofs=$this->many($sif,"SELECT UUID_EVIDENCE FROM discount_evidence WHERE UUID_VALIDATION=? "
                ."AND STORAGE_STATUS='READY' AND DELETED_AT IS NULL LIMIT 2 FOR UPDATE",
                [$case['UUID_VALIDATION']]);
            if (count($proofs)!==1) throw SifException::conflict('UC116 decision evidence is not singular and ready.');
            foreach ([
                ['SELECT UUID_INTENT FROM redsys_payment_intent WHERE IDPAG=? LIMIT 1',[$idpag]],
                ["SELECT UUID_FACTURA FROM factura_linia WHERE SOURCE_TYPE='INSCRIPCIO' AND SOURCE_ID=? LIMIT 1",[(string)$idInsc]],
                ["SELECT UUID_OPERATION FROM commercial_operation WHERE SOURCE_TYPE IN ('CURS','INSCRIPCIO','USOC_ALUMNE','USOC_ENTITAT') AND SOURCE_ID=? LIMIT 1",[(string)$idInsc]],
            ] as [$sql,$args]) {
                if ($this->many($sif,$sql,$args)!==[]) throw SifException::conflict('UC116 existing fiscal/payment effects need reconciliation.');
            }
            $web->beginTransaction();
            try {
                $enrollment=$this->single($web,'SELECT ID,IDPAG,TIPUS_DESC,VALID_DESC,`INSC CURS`,GENERAT,'
                    .'FACTURA_RELACIONADA,PAGAMENT,A_PAGAR,USUARI,DNI,CURS,`ANY`,MES '
                    .'FROM inscripcions WHERE ID=? FOR UPDATE',[$idInsc]);
                $offer=$this->single($web,'SELECT * FROM discount_documentary_projection WHERE ID_INSC=? FOR UPDATE',[$idInsc]);
                if ($enrollment===null || $offer===null) throw SifException::conflict('UC116 WEB enrollment/offer absent.');
                if ((int)$enrollment['IDPAG']!==$idpag) throw SifException::conflict('UC116 checkout reference changed.');
                $bindingRows=$this->many($web,"SELECT ENROLLMENT_ID,IDPAG_SNAPSHOT,WEB_OWNER_SNAPSHOT,STATUS,VERIFIED_AT,"
                    ."VERIFIED_BY,REVOKED_AT,MOODLE_ORIGIN,MOODLE_USER_ID FROM uc106_campus_enrollment_binding "
                    ."WHERE ENROLLMENT_ID=? AND IDPAG_SNAPSHOT=? AND BINARY MOODLE_ORIGIN=BINARY ? "
                    ."AND MOODLE_USER_ID=? LIMIT 2 FOR UPDATE",
                    [$idInsc,$idpag,$campusOrigin,$campusUserId]);
                if (count($bindingRows)!==1) throw SifException::forbidden('UC116 campus ownership not verified.');
                $plan=DiscountEvidenceOfferAcceptancePolicy::validate($case,$enrollment,$offer,
                    $bindingRows[0],$campusOrigin,$campusUserId,$requestId);
                if (($case['WORK_STATUS']==='OFFER_ACCEPTED') !== $plan['idempotency_reused']
                    && !($case['WORK_STATUS']==='AWAITING_RECONFIRMATION' && $plan['idempotency_reused'])) {
                    throw SifException::conflict('UC116 SIF and WEB acceptance checkpoints diverged.');
                }
                if (!$plan['idempotency_reused']) {
                    $current=$this->currentOffer($web,$enrollment,$plan['target_type']);
                    if (!hash_equals($plan['target_amount'],$current)) {
                        throw SifException::conflict('UC116 offer price changed and must be reconfirmed.');
                    }
                }
                if (!$apply) {
                    $web->rollBack();$sif->rollBack();
                    return ['state'=>$plan['idempotency_reused']?'ACCEPTED':'AWAITING_RECONFIRMATION',
                        'target_type'=>$plan['target_type'],'target_amount'=>$plan['target_amount'],
                        'applied'=>false,'idempotency_reused'=>$plan['idempotency_reused']];
                }
                if (!$plan['idempotency_reused']) {
                    $sql='UPDATE inscripcions SET TIPUS_DESC=?,VALID_DESC=1,A_PAGAR=? '
                        .'WHERE ID=? AND IDPAG=? AND TIPUS_DESC=? AND VALID_DESC=0 '
                        .'AND A_PAGAR=? AND PAGAMENT=0 AND GENERAT=0 '
                        ."AND (FACTURA_RELACIONADA IS NULL OR FACTURA_RELACIONADA='')";
                    $change=$web->prepare($sql);
                    $change->execute([$plan['target_type'],$plan['target_amount'],$idInsc,$idpag,
                        $offer['ORIGINAL_TYPE'],$offer['ORIGINAL_AMOUNT']]);
                    if ($change->rowCount()!==1) throw SifException::conflict('UC116 WEB quote changed under lock.');
                    $journal=$web->prepare("UPDATE discount_documentary_projection SET STATE='ACCEPTED',"
                        ."ACCEPTANCE_REQUEST_HASH=?,ACCEPTED_AT=UTC_TIMESTAMP() "
                        ."WHERE ID_INSC=? AND REQUEST_ID=? AND STATE='AWAITING_RECONFIRMATION' "
                        ."AND ACCEPTANCE_REQUEST_HASH IS NULL");
                    $journal->execute([$plan['request_hash'],$idInsc,$offer['REQUEST_ID']]);
                    if ($journal->rowCount()!==1) throw SifException::conflict('UC116 acceptance journal changed.');
                }
                $web->commit(); // If SIF ACK fails, the exact same request can be replayed.
                if ($case['WORK_STATUS']==='AWAITING_RECONFIRMATION') {
                    $ack=$sif->prepare("UPDATE discount_evidence_work SET STATUS='OFFER_ACCEPTED',COMPLETED_AT=UTC_TIMESTAMP() "
                        ."WHERE REQUEST_ID=? AND WORK_KIND='REVIEW' AND STATUS='AWAITING_RECONFIRMATION'");
                    $ack->execute([$case['REQUEST_ID']]);
                    if ($ack->rowCount()!==1) throw SifException::conflict('UC116 acceptance checkpoint changed.');
                }
                $sif->commit();
                return ['state'=>'ACCEPTED','target_type'=>$plan['target_type'],
                    'target_amount'=>$plan['target_amount'],'applied'=>true,
                    'idempotency_reused'=>$plan['idempotency_reused']];
            } catch (\Throwable $error) {
                if ($web->inTransaction()) $web->rollBack();
                throw $error;
            }
        } catch (\Throwable $error) {
            if ($sif->inTransaction()) $sif->rollBack();
            throw $error;
        }
    }

    private function currentOffer(\PDO $db,array $enrollment,int $targetType): string
    {
        $courses=$this->many($db,'SELECT ID_PREU,HORES FROM curs WHERE `ANY`=? AND MES=? AND CURS=? LIMIT 2',
            [$enrollment['ANY'],$enrollment['MES'],$enrollment['CURS']]);
        if (count($courses)!==1 || (int)$courses[0]['ID_PREU']<1) throw SifException::conflict('UC116 current course tariff missing.');
        $price=(int)$courses[0]['ID_PREU'];
        $base=$this->uniqueAmount($db,'SELECT IMPORT AS AMOUNT FROM preu WHERE ID=? AND DATAI<=CURRENT_TIMESTAMP '
            .'AND (DATAF IS NULL OR DATAF>=CURRENT_TIMESTAMP) LIMIT 2',[$price]);
        // AP is proven again at acceptance, even when an ordinary offer was
        // previously generated; never silently charge ordinary if AP now applies.
        $eligible=$this->many($db,"SELECT ID FROM inscripcions WHERE DNI=? AND ID<>? "
            ."AND ((A_PAGAR>0 AND PAGAMENT>0) OR (A_PAGAR=0 AND OBSERVACIONS LIKE '%CURS REGAL%') OR GENERAT=1) "
            ."AND UPPER(`INSC CURS`) NOT IN ('D','M') LIMIT 1",
            [$enrollment['DNI'],(int)$enrollment['ID']]);
        if ($targetType===0) {
            if ($eligible!==[]) throw SifException::conflict('UC116 AP eligibility changed; the ordinary offer must be reissued.');
            return $base;
        }
        if ($eligible===[]) throw SifException::conflict('UC116 AP eligibility expired.');
        return $this->uniqueAmount($db,"SELECT PREU AS AMOUNT FROM descomptes WHERE ID_PREU=? AND TIPUS=1 "
            ."AND DATAI<=CURRENT_TIMESTAMP AND (DATAF IS NULL OR DATAF>=CURRENT_TIMESTAMP) "
            ."AND (CURS='TOTS' OR CURS=? OR CURS=?) AND (MES='TOTS' OR MES=?) LIMIT 2",
            [$price,$enrollment['CURS'],$courses[0]['HORES'],$enrollment['MES']]);
    }
    private function uniqueAmount(\PDO $db,string $sql,array $params): string
    {
        $rows=$this->many($db,$sql,$params);
        if (count($rows)!==1 || !isset($rows[0]['AMOUNT'])) throw SifException::conflict('UC116 tariff missing or ambiguous.');
        return \Prisma\Sif\Domain\DecimalAmount::normalize($rows[0]['AMOUNT']);
    }
    private function single(\PDO $db,string $sql,array $args): ?array
    {
        $rows=$this->many($db,$sql,$args);return count($rows)===1?$rows[0]:null;
    }
    private function many(\PDO $db,string $sql,array $args): array
    {
        $q=$db->prepare($sql);$q->execute($args);$rows=$q->fetchAll(\PDO::FETCH_ASSOC);
        return is_array($rows)?$rows:[];
    }
}