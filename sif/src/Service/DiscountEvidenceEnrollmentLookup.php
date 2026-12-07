<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;

use PDO;
use PDOException;
use Prisma\Sif\Exception\SifException;

/** Read-only enrollment binding; no grant administration or document disclosure. */
final class DiscountEvidenceEnrollmentLookup
{
    public function __construct(private PDO $db,private DiscountEvidenceCaseAccess $access) {}

    /** Call only after authenticating the signed request and current apartats READ. */
    public function find(string $actor,array $roles,int $id):array
    {
        if($id<1||$id>2147483647)throw SifException::validation('Invalid UC116 enrollment lookup.');
        try {
            // Do not select a case by an untrusted course/name, an owner grant
            // or a legacy public document path. More than one binding is unsafe.
            // Resolved cases remain discoverable for the existing retry flow.
            $query=$this->db->prepare(
                "SELECT o.SOURCE_ID,v.UUID_VALIDATION,v.UUID_OPERATION,v.SUBJECT_PARTY_KEY
                 FROM commercial_operation o
                 JOIN discount_validation v ON v.UUID_OPERATION=o.UUID_OPERATION
                 WHERE o.SOURCE_CHANNEL='WEB' AND o.SOURCE_ID=?
                   AND v.DISCOUNT_TYPE IN ('5','6','7','8')
                   AND v.STATUS IN ('PENDING','APPROVED','REJECTED')
                   AND ((
                        o.SOURCE_TYPE='INSCRIPCIO'
                        AND JSON_UNQUOTE(JSON_EXTRACT(o.PRICE_SNAPSHOT_JSON,'$.schema'))
                            IN ('UC020B_WEB_PENDING_V1','UC020B_LEGACY_PENDING_V1')
                        AND JSON_UNQUOTE(JSON_EXTRACT(v.RULE_SNAPSHOT_JSON,'$.kind'))='SENSITIVE_DOCUMENTARY_PENDING'
                   ) OR (
                        o.SOURCE_TYPE='UC116_DOC'
                        AND o.OPERATION_TYPE='DOCUMENTARY_VALIDATION'
                        AND o.CLASSIFICATION='NON_BILLABLE'
                        AND JSON_UNQUOTE(JSON_EXTRACT(o.PRICE_SNAPSHOT_JSON,'$.document_only'))='true'
                        AND JSON_UNQUOTE(JSON_EXTRACT(v.RULE_SNAPSHOT_JSON,'$.document_only'))='true'
                   ))
                 LIMIT 2"
            );
            if($query===false||!$query->execute([(string)$id]))
                throw SifException::unavailable('UC116 enrollment lookup unavailable.');
            $rows=$query->fetchAll(PDO::FETCH_ASSOC);
            if(!is_array($rows)||count($rows)!==1)
                throw SifException::forbidden('UC116 enrollment evidence unavailable.');
            $row=$rows[0];
            $validation=$row['UUID_VALIDATION']??null;
            $operation=$row['UUID_OPERATION']??null;
            $subject=$row['SUBJECT_PARTY_KEY']??null;
            if((string)($row['SOURCE_ID']??'')!==(string)$id
                ||!is_string($validation)
                ||preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/D',$validation)!==1
                ||!is_string($operation)||$operation===''||!is_string($subject)||$subject==='')
                throw SifException::forbidden('UC116 enrollment evidence unavailable.');
            // Reuse the same live staff ACL and operation/subject binding that
            // preview/download enforce. Nonstaff callers retain explicit grants.
            if(!$this->access->allowed($actor,$validation,$operation,$subject,'READ_EVIDENCE',$roles)
                &&!$this->access->allowed($actor,$validation,$operation,$subject,'DECIDE_DISCOUNT',$roles))
                throw SifException::forbidden('UC116 enrollment case access denied.');
            return ['uuid_validation'=>$validation,'id_insc'=>$id];
        } catch(PDOException $error) {
            throw SifException::unavailable('UC116 enrollment lookup unavailable.');
        }
    }
}
