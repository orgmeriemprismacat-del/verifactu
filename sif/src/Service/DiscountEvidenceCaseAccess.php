<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;
use Prisma\Sif\Exception\SifException;

/**
 * WEB/CLI grants stay explicit. A live, independently verified INTRA apartats
 * ACL authorizes staff review of matching WEB documentary cases only. Neither
 * a role header nor a stored case grant can substitute for a verified session.
 */
final class DiscountEvidenceCaseAccess
{
    public function __construct(
        private \PDO $db,
        private array $rolesByAction,
        private ?DiscountSectionIntranetAcl $verifiedStaff = null
    ) {}

    public function allowed(string $actor,string $validation,string $operation,string $subject,string $action,array $roles): bool
    {
        if ($actor === '') return false;
        if ($this->verifiedStaff !== null && in_array($action,['READ_EVIDENCE','DECIDE_DISCOUNT'],true)) {
            // No fallback to an old grant if the verified documentary binding
            // fails: a grant must never repair a wrong case or stale staff ACL.
            return $this->verifiedStaff->permitsEvidenceAction($actor,$action)
                && $this->verifiedDocumentaryCase($validation,$operation,$subject);
        }
        $allowed=$this->rolesByAction[$action]??[];
        if(!is_array($allowed)||array_intersect($roles,$allowed)===[])return false;
        $s=$this->db->prepare('SELECT g.UUID_VALIDATION FROM discount_evidence_access_grant g
            JOIN discount_validation v ON v.UUID_VALIDATION=g.UUID_VALIDATION
            WHERE g.ACTOR_ID=? AND g.UUID_VALIDATION=? AND g.ACTION_CODE=?
              AND g.REVOKED_AT IS NULL AND g.EXPIRES_AT>UTC_TIMESTAMP()
              AND v.UUID_OPERATION=? AND v.SUBJECT_PARTY_KEY=?');
        if($s===false || $s->execute([$actor,$validation,$action,$operation,$subject])!==true)
            throw SifException::unavailable('UC116 legacy case grant lookup unavailable.');
        return $s->fetchColumn()===$validation;
    }

    private function verifiedDocumentaryCase(string $validation,string $operation,string $subject): bool
    {
        $s=$this->db->prepare("SELECT v.UUID_VALIDATION
            FROM discount_validation v
            JOIN commercial_operation o ON o.UUID_OPERATION=v.UUID_OPERATION
            WHERE v.UUID_VALIDATION=? AND v.UUID_OPERATION=? AND v.SUBJECT_PARTY_KEY=?
              AND v.DISCOUNT_TYPE IN ('5','6','7','8')
              AND v.STATUS IN ('PENDING','APPROVED','REJECTED')
              AND o.SOURCE_CHANNEL='WEB'
              AND ((
                  o.SOURCE_TYPE='INSCRIPCIO'
                  AND JSON_UNQUOTE(JSON_EXTRACT(v.RULE_SNAPSHOT_JSON,'$.kind'))='SENSITIVE_DOCUMENTARY_PENDING'
                  AND JSON_UNQUOTE(JSON_EXTRACT(o.PRICE_SNAPSHOT_JSON,'$.schema'))
                      IN ('UC020B_WEB_PENDING_V1','UC020B_LEGACY_PENDING_V1')
              ) OR (
                  o.SOURCE_TYPE='UC116_DOC' AND o.OPERATION_TYPE='DOCUMENTARY_VALIDATION'
                  AND o.CLASSIFICATION='NON_BILLABLE'
                  AND JSON_UNQUOTE(JSON_EXTRACT(o.PRICE_SNAPSHOT_JSON,'$.document_only'))='true'
                  AND JSON_UNQUOTE(JSON_EXTRACT(v.RULE_SNAPSHOT_JSON,'$.document_only'))='true'
              ))
            LIMIT 2");
        if($s===false || $s->execute([$validation,$operation,$subject])!==true)
            throw SifException::unavailable('UC116 staff case binding lookup unavailable.');
        $rows=$s->fetchAll(\PDO::FETCH_COLUMN,0);
        if(!is_array($rows) || count($rows)>2)
            throw SifException::unavailable('UC116 staff case binding lookup incomplete.');
        return count($rows)===1 && $rows[0]===$validation;
    }

    public function assertAllowed(string $actor,string $validation,string $operation,string $subject,string $action,array $roles): void
    {
        if(!$this->allowed($actor,$validation,$operation,$subject,$action,$roles))
            throw SifException::forbidden('UC116 case access denied.');
    }
}
