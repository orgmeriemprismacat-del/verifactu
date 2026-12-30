<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Exception\SifException;

/**
 * The signed, DEV-only FAC028 commands use the original INTRA route ACL.
 * Never grant a role from a request, a stale session or a generic SIF role
 * list. The legacy lifecycle's other callers retain their configured ACL.
 */
final class DebtClaimFac028Authorization
{
    private const ROUTE='/facturacio/morosos/';

    public static function authorize(PDO $intra,array $actor): array
    {
        if (getenv('SIF_ENV')!=='development'
            || !TransitionalCronEnvironment::runtimeTransitional()
            || !TransitionalBusinessRuntime::payRequest($_SERVER)
            || getenv('INTRA_RBAC_NORMALIZED_READ_WRITE_ENABLED')
            || ($actor['source_channel']??null)!=='INTERNAL_API'
            || !is_string($actor['request_id']??null)
            || !preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/D',$actor['request_id'])
            || !is_string($actor['actor_id']??null)
            || trim($actor['actor_id'])===''
            || !preg_match('/^.{1,120}$/usD',$actor['actor_id'])
            || $intra->inTransaction() || !$intra->getAttribute(PDO::ATTR_AUTOCOMMIT)) {
            throw SifException::forbidden('FAC028_AUTHORIZATION_CONTEXT');
        }
        TransitionalBusinessRuntime::assertDatabase($intra,'intranet');
        // One statement, one fresh DB snapshot. No password, data writes,
        // cross-schema join or client-selected permission URL.
        $q=$intra->prepare('SELECT u.ROLS,a.ROLS_VISUALITZAR,a.ROLS_EDITAR
            FROM usuaris u JOIN apartats a ON BINARY a.URL=BINARY ?
            WHERE u.USUARI=? LIMIT 2');
        if (!$q || !$q->execute([self::ROUTE,$actor['actor_id']]))
            throw SifException::unavailable('FAC028_AUTHORIZATION_READ');
        $rows=$q->fetchAll(PDO::FETCH_ASSOC);
        if (count($rows)!==1) throw SifException::forbidden('FAC028_AUTHORIZATION_IDENTITY');
        return self::allowedRoles((array)($actor['roles']??[]),$rows[0]['ROLS']??null,
            $rows[0]['ROLS_VISUALITZAR']??null,$rows[0]['ROLS_EDITAR']??null);
    }

    /** Testable policy for the real legacy pipe-delimited ACL; both READ
     * and EDIT are needed to invoke management, including its preview.
     * Return only current signed roles actually authorized to edit. */
    public static function allowedRoles(array $signed,mixed $current,mixed $read,mixed $edit): array
    {
        $current=self::parse($current);
        $read=self::parse($read); $edit=self::parse($edit);
        $actor=array_values(array_intersect(self::normalize($signed),$current));
        $managers=array_values(array_intersect($actor,$edit));
        if (array_intersect($actor,$read)===[] || $managers===[])
            throw SifException::forbidden('FAC028_AUTHORIZATION_PERMISSION');
        return $managers;
    }

    private static function parse(mixed $roles): array
    {
        return is_string($roles)?self::normalize(explode('|',$roles)):[];
    }

    private static function normalize(array $roles): array
    {
        $out=[];
        foreach ($roles as $role) {
            if (!is_string($role) && !is_int($role)) continue;
            $value=strtoupper(trim((string)$role));
            if ($value!=='' && preg_match('/^[A-Z0-9._:-]{1,100}$/D',$value)) $out[$value]=$value;
        }
        return array_values($out);
    }
}
