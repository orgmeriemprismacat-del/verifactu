<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;

use Prisma\Sif\Domain\DecimalAmount;
use Prisma\Sif\Exception\SifException;

/**
 * UC-116 source loader for the existing checkout owner (PR #996).
 * Both caller-owned SIF and WEB transactions MUST already be held under
 * checkout's established lock order. WEB is a reader-only account: FOR SHARE
 * needs SELECT, unlike FOR UPDATE which requires extra write privileges. This service never makes an intent,
 * invoice, payment, mail or migration, and does not enable its own feature.
 */
final class DiscountEvidenceCheckoutProvenanceReader
{
    public function verify(\PDO $sif, \PDO $web, array $enrollment): array
    {
        if (!$sif->inTransaction() || !$web->inTransaction()) {
            throw new \LogicException('UC116 checkout provenance requires both owner transactions.');
        }
        $id = (int) ($enrollment['ID'] ?? 0);
        $idpag = (int) ($enrollment['IDPAG'] ?? 0);
        if ($id < 1 || $idpag < 1 || trim((string) ($enrollment['DNI'] ?? '')) === '') {
            throw SifException::conflict('UC116 checkout source identity is missing.');
        }
        $this->assertEngines($sif, [
            'commercial_operation','commercial_operation_party','discount_validation',
            'discount_evidence','discount_evidence_work',
        ]);
        $this->assertEngines($web, [
            'inscripcions','discount_documentary_projection','discount_documentary_acceptance',
        ]);
        $operation = $this->one($sif,
            "SELECT * FROM commercial_operation WHERE SOURCE_TYPE='UC116_DOC' AND SOURCE_ID=? LIMIT 2 FOR UPDATE",
            [(string) $id], false);
        $acceptance = $this->one($web,
            'SELECT * FROM discount_documentary_acceptance WHERE ID_INSC=? LIMIT 2 FOR SHARE', [$id], false);
        if ($operation === null) {
            // A reclassified UC116 0/1 MUST NOT masquerade as an ordinary/AP course.
            if ($acceptance !== null || in_array((int)($enrollment['TIPUS_DESC'] ?? 0), [5,6,7,8], true)) {
                throw SifException::conflict('UC116 checkout provenance is missing.');
            }
            return ['provenance' => 'NOT_DOCUMENTARY'];
        }
        $op=(string)($operation['UUID_OPERATION']??'');
        $edition=(string)($enrollment['ANY']??'').'/'.str_pad((string)($enrollment['MES']??''),2,'0',STR_PAD_LEFT);
        if($op==='' || (string)($operation['PRODUCT_CODE']??'')!==(string)($enrollment['CURS']??'')
           ||(string)($operation['PRODUCT_EDITION']??'')!==$edition) {
            throw SifException::conflict('UC116 origin course changed.');
        }
        foreach(['GROSS_AMOUNT','DISCOUNT_AMOUNT','NET_AMOUNT'] as $field) {
            try {$cents=DecimalAmount::cents($operation[$field]??null);}
            catch (\Throwable) {throw SifException::conflict('UC116 origin amount malformed.');}
            if($cents!==0)throw SifException::conflict('UC116 document-only operation has a fiscal amount.');
        }
        $validation=$this->one($sif,
            'SELECT * FROM discount_validation WHERE UUID_OPERATION=? LIMIT 2 FOR UPDATE',[$op]);
        $party=$this->one($sif,
            "SELECT PARTY_KEY FROM commercial_operation_party WHERE UUID_OPERATION=? AND PARTY_ROLE='PARTICIPANT' LIMIT 2 FOR UPDATE",[$op]);
        if($validation===null || $party===null
            ||(string)($party['PARTY_KEY']??'')!==(string)($validation['SUBJECT_PARTY_KEY']??'')) {
            throw SifException::conflict('UC116 participant and validation are not unique.');
        }
        $source=json_decode((string)($validation['RULE_SNAPSHOT_JSON']??''),true);
        if(!is_array($source) || ($source['document_only']??null)!==true
            ||($source['idpag']??null)!==$idpag) {
            throw SifException::conflict('UC116 initial IDPAG was not verified.');
        }
        $uuid=(string)$validation['UUID_VALIDATION'];
        $review=$this->one($sif,
            "SELECT * FROM discount_evidence_work WHERE WORK_KIND='REVIEW' AND UUID_VALIDATION=? LIMIT 2 FOR UPDATE",[$uuid]);
        if($review===null)throw SifException::conflict('UC116 review is absent or ambiguous.');
        $evidence=$this->one($sif,
            'SELECT * FROM discount_evidence WHERE UUID_VALIDATION=? AND UUID_EVIDENCE=? LIMIT 2 FOR UPDATE',
            [$uuid, (string)$review['UUID_EVIDENCE']]);
        $projection=$this->one($web,
            'SELECT * FROM discount_documentary_projection WHERE ID_INSC=? LIMIT 2 FOR SHARE',[$id]);
        if($evidence===null || $projection===null) {
            throw SifException::conflict('UC116 documentary evidence or projection missing.');
        }
        $active=$sif->prepare("SELECT COUNT(*) FROM discount_evidence WHERE UUID_VALIDATION=? AND DELETED_AT IS NULL");
        $active->execute([$uuid]);
        $activeCount=$active->fetchColumn();
        if ((!is_int($activeCount) && (!is_string($activeCount)||!ctype_digit($activeCount)))
            || (int)$activeCount!==((string)($evidence['STORAGE_STATUS']??'')==='READY'?1:0)) {
            throw SifException::conflict('UC116 documentary evidence versions are missing or ambiguous.');
        }
        $erasure=null;
        if((string)($evidence['STORAGE_STATUS']??'')==='DELETED') {
            // The status/64-char digest alone is not proof of physical erasure.
            // Lock and verify the exact completed erasure journal too.
            $erasure=$this->one($sif,
                "SELECT * FROM discount_evidence_work "
                . "WHERE WORK_KIND='ERASURE' AND UUID_VALIDATION=? "
                . "AND UUID_EVIDENCE=? LIMIT 2 FOR UPDATE",
                [$uuid,(string)$evidence['UUID_EVIDENCE']]
            );
        }
        return DiscountEvidenceCheckoutProvenancePolicy::assertEligible(
            $enrollment,$operation,$validation,$review,$evidence,$projection,$acceptance,$erasure
        );
    }

    private function assertEngines(\PDO $db,array $tables):void
    {
        $sql="SELECT TABLE_NAME,ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ("
            .implode(',',array_fill(0,count($tables),'?')).')';
        $stmt=$db->prepare($sql);$stmt->execute($tables);
        $rows=$stmt->fetchAll(\PDO::FETCH_ASSOC);
        $seen=[];
        foreach($rows as $row)$seen[(string)($row['TABLE_NAME']??'')]=strtoupper((string)($row['ENGINE']??''));
        foreach($tables as $table) {
            if(($seen[$table]??'')!=='INNODB')throw SifException::unavailable('UC116 checkout cannot lock all sources.');
        }
    }

    private function one(\PDO $db,string $sql,array $params,bool $required=true):?array
    {
        $stmt=$db->prepare($sql);$stmt->execute($params);
        $rows=$stmt->fetchAll(\PDO::FETCH_ASSOC);
        if(!is_array($rows)||count($rows)>1||($required&&count($rows)!==1)) {
            throw SifException::conflict('UC116 checkout source is missing or ambiguous.');
        }
        return $rows[0]??null;
    }
}
