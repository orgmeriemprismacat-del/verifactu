<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;
use Prisma\Sif\Exception\SifException;

/** Explicit, revocable per-case grants; role membership is never a case grant. */
final class DiscountEvidenceCaseAccess
{
    public function __construct(private \PDO $db, private array $rolesByAction) {}
    public function allowed(string $actor,string $validation,string $operation,string $subject,string $action,array $roles): bool
    {
        $allowed=$this->rolesByAction[$action]??[];
        if(!is_array($allowed)||array_intersect($roles,$allowed)===[]||$actor==='')return false;
        $s=$this->db->prepare('SELECT g.UUID_VALIDATION FROM discount_evidence_access_grant g
            JOIN discount_validation v ON v.UUID_VALIDATION=g.UUID_VALIDATION
            WHERE g.ACTOR_ID=? AND g.UUID_VALIDATION=? AND g.ACTION_CODE=?
              AND g.REVOKED_AT IS NULL AND g.EXPIRES_AT>UTC_TIMESTAMP()
              AND v.UUID_OPERATION=? AND v.SUBJECT_PARTY_KEY=?');
        $s->execute([$actor,$validation,$action,$operation,$subject]);
        return $s->fetchColumn()===$validation;
    }
    public function assertAllowed(string $actor,string $validation,string $operation,string $subject,string $action,array $roles): void
    {
        if(!$this->allowed($actor,$validation,$operation,$subject,$action,$roles))
            throw SifException::forbidden('UC116 case access denied.');
    }
}
