<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;
if (!class_exists('Cur010PdoEditionLease', false)) require_once __DIR__.'/Cur010PdoEditionLease.php';

/** Durable SIF->WEB projection. No charges, invoices, mails or uploaded bytes. */
final class DiscountEvidenceCommercialProjectionService
{
    public function project(\PDO $sif, \PDO $web, string $request, bool $apply): array
    {
        if ($sif->inTransaction() || $web->inTransaction()) throw new \LogicException('UC116 projection owns its DB transactions.');
        if (!preg_match('/^[A-Za-z0-9._:-]{8,120}$/D',$request)) throw SifException::validation('Invalid UC116 review work.');
        $editionLease=null;
        $sif->beginTransaction();
        try {
            $job=$this->single($sif, 'SELECT w.REQUEST_ID,w.STATUS AS WORK_STATUS,w.UUID_VALIDATION,w.UUID_EVIDENCE,w.PAYLOAD_JSON,w.PAYLOAD_HASH,'
                .'v.UUID_OPERATION,v.DISCOUNT_TYPE,v.SUBJECT_PARTY_KEY,v.STATUS AS DECISION,v.VALIDATED_AT,v.VALIDATED_BY,'
                .'v.RULE_SNAPSHOT_JSON,o.SOURCE_ID,o.SOURCE_TYPE,o.PRODUCT_CODE,o.PRODUCT_EDITION,'
                .'o.CLASSIFICATION,o.UUID_INTENT,o.UUID_FACTURA FROM discount_evidence_work w '
                .'JOIN discount_validation v ON v.UUID_VALIDATION=w.UUID_VALIDATION '
                .'JOIN commercial_operation o ON o.UUID_OPERATION=v.UUID_OPERATION '
                ."WHERE w.REQUEST_ID=? AND w.WORK_KIND='REVIEW' FOR UPDATE",[$request]);
            if ($job===null || $job['WORK_STATUS']!=='PENDING_PROJECTION'
                || !in_array($job['DECISION'],['APPROVED','REJECTED'],true)
                || $job['SOURCE_TYPE']!=='UC116_DOC' || $job['CLASSIFICATION']!=='NON_BILLABLE'
                || (string)($job['UUID_INTENT']??'')!=='' || (string)($job['UUID_FACTURA']??'')!==''
                || empty($job['VALIDATED_AT']) || empty($job['VALIDATED_BY'])
                || !ctype_digit((string)$job['SOURCE_ID']) || (int)$job['SOURCE_ID']<1) {
                throw SifException::conflict('UC116 review is not a pending non-fiscal projection.');
            }
            $id=(int)$job['SOURCE_ID'];$validation=(string)$job['UUID_VALIDATION'];
            $parties=$this->many($sif,"SELECT PARTY_KEY FROM commercial_operation_party WHERE UUID_OPERATION=? AND PARTY_ROLE='PARTICIPANT' LIMIT 2 FOR UPDATE",[$job['UUID_OPERATION']]);
            $proofs=$this->many($sif,"SELECT * FROM discount_evidence WHERE UUID_VALIDATION=? LIMIT 2 FOR UPDATE",[$validation]);
            if (count($parties)!==1 || (string)$parties[0]['PARTY_KEY']!==(string)$job['SUBJECT_PARTY_KEY']
                || count($proofs)!==1 || (string)$proofs[0]['UUID_EVIDENCE']!==(string)$job['UUID_EVIDENCE']) {
                throw SifException::conflict('UC116 decision participant/proof inconsistent.');
            }
            $review=json_decode((string)($job['PAYLOAD_JSON']??''),true);
            $reviewCanonical=json_encode(['actor'=>$job['VALIDATED_BY'],'validation'=>$validation,
                'operation'=>$job['UUID_OPERATION'],'subject'=>$job['SUBJECT_PARTY_KEY'],
                'decision'=>$job['DECISION'],'content_hash'=>$proofs[0]['CONTENT_HASH']??null],JSON_THROW_ON_ERROR);
            if(!is_array($review) || ($review['actor']??null)!==$job['VALIDATED_BY']
                || ($review['validation']??null)!==$validation || ($review['operation']??null)!==$job['UUID_OPERATION']
                || ($review['subject']??null)!==$job['SUBJECT_PARTY_KEY'] || ($review['decision']??null)!==$job['DECISION']
                || !is_string($job['PAYLOAD_HASH']??null)
                || !hash_equals($job['PAYLOAD_HASH'],hash('sha256',$reviewCanonical))) {
                throw SifException::conflict('UC116 review digest does not match its decision and evidence.');
            }
            DiscountEvidenceReviewedCustody::assertReviewed($sif,
                ['UUID_VALIDATION'=>$validation,'STATUS'=>$job['DECISION'],
                    'VALIDATED_BY'=>$job['VALIDATED_BY'],'VALIDATED_AT'=>$job['VALIDATED_AT']],
                $proofs[0],(string)($review['content_hash']??''));
            $source=json_decode((string)$job['RULE_SNAPSHOT_JSON'],true);
            $idpag=$source['idpag']??null;
            if (!is_int($idpag)||$idpag<1||($source['document_only']??null)!==true) {
                throw SifException::conflict('UC116 document-only source id is unavailable.');
            }
            foreach ([
                ["SELECT UUID_INTENT FROM redsys_payment_intent WHERE IDPAG=? LIMIT 1",[$idpag]],
                ["SELECT UUID_FACTURA FROM factura_linia WHERE SOURCE_TYPE='INSCRIPCIO' AND SOURCE_ID=? LIMIT 1",[(string)$id]],
                ["SELECT UUID_OPERATION FROM commercial_operation WHERE SOURCE_TYPE IN ('CURS','INSCRIPCIO','USOC_ALUMNE','USOC_ENTITAT') AND SOURCE_ID=? LIMIT 1",[(string)$id]],
            ] as [$sql,$params]) {
                if ($this->many($sif,$sql,$params)!==[]) throw SifException::conflict('UC116 invoice/payment requires separate reconciliation.');
            }
            $editionLease=$apply?\Cur010PdoEditionLease::forEnrollment($web,$id):null;
            $web->beginTransaction();
            try {
                $enrollment=$this->single($web,'SELECT ID,IDPAG,TIPUS_DESC,VALID_DESC,DNI,CURS,`ANY`,MES,`INSC CURS`,'
                    .'PAGAMENT,A_PAGAR,GENERAT,FACTURA_RELACIONADA FROM inscripcions WHERE ID=? FOR UPDATE',[$id]);
                if ($enrollment===null) throw SifException::conflict('UC116 WEB enrollment is missing.');
                $binding=['ID_INSC'=>$id,'IDPAG'=>$idpag,'DISCOUNT_TYPE'=>(string)$job['DISCOUNT_TYPE'],
                    'DECISION'=>(string)$job['DECISION'],'SUBJECT_PARTY_KEY'=>(string)$job['SUBJECT_PARTY_KEY'],
                    'PRODUCT_CODE'=>(string)$job['PRODUCT_CODE'],'PRODUCT_EDITION'=>(string)$job['PRODUCT_EDITION']];
                $saved=$this->many($web,'SELECT * FROM discount_documentary_projection WHERE ID_INSC=? LIMIT 2 FOR UPDATE',[$id]);
                $plan=$saved===[] ? $this->freshPlan($web,$enrollment,$binding) : $this->validateReplay($saved,$enrollment,$request,$validation,$binding);
                if ($apply) {
                    if ($saved===[]) {
                        $editionLease?->assertClear();
                        $this->writeWeb($web,$request,$validation,$enrollment,$plan);
                    }
                    $web->commit(); // WEB-first. Retry resumes from the idempotent WEB journal.
                    $stmt=$sif->prepare("UPDATE discount_evidence_work SET STATUS=?,COMPLETED_AT=UTC_TIMESTAMP() WHERE REQUEST_ID=? AND WORK_KIND='REVIEW' AND STATUS='PENDING_PROJECTION'");
                    $stmt->execute([$plan['state']==='APPLIED'?'PROJECTED':'AWAITING_RECONFIRMATION',$request]);
                    if ($stmt->rowCount()!==1) throw SifException::conflict('UC116 review projection journal changed.');
                    $sif->commit();
                } else { $web->rollBack();$sif->rollBack(); }
                return ['state'=>$plan['state'],'decision'=>$plan['decision'],'target_type'=>$plan['target_type'],
                    'target_amount'=>$plan['target_amount'],'applied'=>$apply];
            } catch(\Throwable $error) {if ($web->inTransaction())$web->rollBack();throw $error;}
        } catch (\Throwable $error) {if ($sif->inTransaction())$sif->rollBack();throw $error;}
        finally { $editionLease?->release(); }
    }

    private function freshPlan(\PDO $web,array $enrollment,array $binding): array
    {
        DiscountEvidenceCommercialProjectionPolicy::assertBinding($enrollment,$binding);
        $courses=$this->many($web,'SELECT ID_PREU,HORES FROM curs WHERE `ANY`=? AND MES=? AND CURS=? LIMIT 2',
            [$enrollment['ANY'],$enrollment['MES'],$enrollment['CURS']]);
        if (count($courses)!==1 || (int)$courses[0]['ID_PREU']<1) throw SifException::conflict('UC116 course price reference missing.');
        $priceId=(int)$courses[0]['ID_PREU'];$hours=(string)$courses[0]['HORES'];
        $base=$this->uniqueAmount($web,'SELECT IMPORT AS AMOUNT FROM preu WHERE ID=? '
            .'AND DATAI<=CURRENT_TIMESTAMP AND (DATAF IS NULL OR DATAF>=CURRENT_TIMESTAMP) LIMIT 2',[$priceId]);
        $document=$this->uniqueAmount($web,"SELECT PREU AS AMOUNT FROM descomptes WHERE ID_PREU=? AND TIPUS=? "
            ."AND DATAI<=CURRENT_TIMESTAMP AND (DATAF IS NULL OR DATAF>=CURRENT_TIMESTAMP) "
            ."AND (CURS='TOTS' OR CURS=? OR CURS=?) AND (MES='TOTS' OR MES=?) LIMIT 2",
            [$priceId,(int)$enrollment['TIPUS_DESC'],$enrollment['CURS'],$hours,$enrollment['MES']]);
        $ap=false;$apPrice=null;
        if ($binding['DECISION']==='REJECTED') {
            $eligible=$this->many($web,"SELECT ID FROM inscripcions WHERE DNI=? AND ID<>? "
                ."AND ((A_PAGAR>0 AND PAGAMENT>0) OR (A_PAGAR=0 AND OBSERVACIONS LIKE '%CURS REGAL%') OR GENERAT=1) "
                ."AND UPPER(`INSC CURS`) NOT IN ('D','M') LIMIT 1",[$enrollment['DNI'],(int)$enrollment['ID']]);
            $ap=$eligible!==[];
            if ($ap) {
                $apPrice=$this->uniqueAmount($web,"SELECT PREU AS AMOUNT FROM descomptes WHERE ID_PREU=? AND TIPUS=1 "
                    ."AND DATAI<=CURRENT_TIMESTAMP AND (DATAF IS NULL OR DATAF>=CURRENT_TIMESTAMP) "
                    ."AND (CURS='TOTS' OR CURS=? OR CURS=?) AND (MES='TOTS' OR MES=?) LIMIT 2",
                    [$priceId,$enrollment['CURS'],$hours,$enrollment['MES']]);
            }
        }
        return DiscountEvidenceCommercialProjectionPolicy::plan($enrollment,$binding,$base,$document,$ap,$apPrice);
    }

    private function validateReplay(array $rows,array $enrollment,string $request,string $validation,array $binding): array
    {
        if (count($rows)!==1) throw SifException::conflict('UC116 duplicate WEB commercial projection.');
        $saved=$rows[0];$state=(string)($saved['STATE']??'');
        if ((string)$saved['REQUEST_ID']!==$request || (string)$saved['UUID_VALIDATION']!==$validation
            || (int)$saved['ID_INSC']!==(int)$binding['ID_INSC'] || (int)$saved['IDPAG']!==(int)$binding['IDPAG']
            || (string)$saved['DECISION']!==$binding['DECISION']
            || !in_array($state,['APPLIED','AWAITING_RECONFIRMATION'],true)
            || (string)$enrollment['IDPAG']!==(string)$binding['IDPAG']) {
            throw SifException::conflict('UC116 replay cannot change a persisted commercial decision.');
        }
        if (($state==='APPLIED' && ((string)$enrollment['VALID_DESC']!=='1'
                || (int)$enrollment['TIPUS_DESC']!==(int)$saved['TARGET_TYPE']))
            || ($state==='AWAITING_RECONFIRMATION' && (string)$enrollment['VALID_DESC']!=='0')) {
            throw SifException::conflict('UC116 projected WEB enrollment drifted.');
        }
        return ['state'=>$state,'decision'=>(string)$saved['DECISION'],
            'target_type'=>(int)$saved['TARGET_TYPE'],'target_amount'=>(string)$saved['TARGET_AMOUNT']];
    }

    private function writeWeb(\PDO $web,string $request,string $validation,array $enrollment,array $plan): void
    {
        $stmt=$web->prepare('INSERT INTO discount_documentary_projection '
            .'(REQUEST_ID,UUID_VALIDATION,ID_INSC,IDPAG,ORIGINAL_TYPE,ORIGINAL_AMOUNT,DECISION,'
            .'TARGET_TYPE,BASE_AMOUNT,TARGET_AMOUNT,STATE) VALUES (?,?,?,?,?,?,?,?,?,?,?)');
        $stmt->execute([$request,$validation,(int)$enrollment['ID'],(int)$enrollment['IDPAG'],
            (int)$enrollment['TIPUS_DESC'],$plan['original_amount'],$plan['decision'],
            $plan['target_type'],$plan['base_amount'],$plan['target_amount'],$plan['state']]);
        if ($plan['state']==='APPLIED') {
            $stmt=$web->prepare('UPDATE inscripcions SET TIPUS_DESC=?,VALID_DESC=1,A_PAGAR=? WHERE ID=? AND IDPAG=? '
                .'AND TIPUS_DESC=? AND VALID_DESC=0 AND A_PAGAR=? AND PAGAMENT=0 AND GENERAT=0');
            $stmt->execute([$plan['target_type'],$plan['target_amount'],(int)$enrollment['ID'],
                (int)$enrollment['IDPAG'],(int)$enrollment['TIPUS_DESC'],$plan['original_amount']]);
            if ($stmt->rowCount()!==1) throw SifException::conflict('UC116 approval changed under WEB lock.');
        }
        // No money is collected here. Canonical checkout still verifies the
        // completed projection, identity, ledger and payment controls.
    }

    private function uniqueAmount(\PDO $db,string $sql,array $params): mixed
    {
        $rows=$this->many($db,$sql,$params);
        if (count($rows)!==1||!array_key_exists('AMOUNT',$rows[0])) throw SifException::conflict('UC116 current tariff missing or ambiguous.');
        return $rows[0]['AMOUNT'];
    }
    private function single(\PDO $db,string $sql,array $params): ?array
    {
        $rows=$this->many($db,$sql,$params);return $rows[0]??null;
    }
    private function many(\PDO $db,string $sql,array $params): array
    {
        $stmt=$db->prepare($sql);$stmt->execute($params);
        $rows=$stmt->fetchAll(\PDO::FETCH_ASSOC);
        return is_array($rows)?$rows:[];
    }
}
