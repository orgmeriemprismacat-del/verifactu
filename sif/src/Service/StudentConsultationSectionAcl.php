<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Exception\SifException;

/** Live legacy INTRANET READ authority, only for the explicit DEV consultation
 * actions after HMAC authentication. No extra role settings or write authority. */
final class StudentConsultationSectionAcl
{
    private const ROUTE = '/alumnes/mostrar-alumne/';

    public static function readResolver(array $config, PDO $sif, array $actor): InternalStudentEconomicScopeResolver
    {
        if (($config['env'] ?? null) !== 'development' || getenv('SIF_ENV') !== 'development') {
            throw SifException::unavailable('STUDENT_READ_ENVIRONMENT');
        }
        if (!TransitionalBusinessRuntime::payRequest($_SERVER)) {
            throw SifException::unavailable('STUDENT_READ_PAY_REQUEST');
        }
        if (getenv('INTRA_RBAC_NORMALIZED_READ_WRITE_ENABLED')) {
            throw SifException::unavailable('STUDENT_READ_NORMALIZED_RBAC');
        }
        try {
            TransitionalBusinessRuntime::assertDatabase($sif, 'sif');
        } catch (\Throwable $error) {
            throw new SifException('STUDENT_READ_SIF_SCHEMA',503,$error);
        }
        $intranet = ConnectionFactory::makeStudentConsultationReader($config,'intranet',$actor);
        return new InternalStudentEconomicScopeResolver(self::readRoles($intranet, $actor));
    }

    /** Independent verification of current account and exact canonical route.
     * Never retrieve password bytes or trust a client-supplied ACL. */
    public static function readRoles(PDO $intranet, array $actor): array
    {
        $id = $actor['actor_id'] ?? null;
        if (($actor['source_channel'] ?? null) !== 'INTERNAL_API'
            || !is_string($id) || $id === '' || $id !== trim($id) || strlen($id) > 120
            || preg_match('/[\x00-\x1f\x7f]/', $id) === 1 || !is_array($actor['roles'] ?? null)) {
            throw SifException::forbidden('Student consultation read permission denied');
        }
        try {
            $users = $intranet->prepare(
                "SELECT ROLS, CASE WHEN PASSWORD IS NOT NULL AND PASSWORD <> '' THEN 1 ELSE 0 END AS LOGIN_ENABLED "
                . 'FROM usuaris WHERE BINARY USUARI = BINARY ? LIMIT 2');
            if (!$users || !$users->execute([$id])) throw SifException::unavailable('Student consultation ACL lookup failed');
            $accounts = $users->fetchAll(PDO::FETCH_ASSOC);
            $routes = $intranet->prepare('SELECT ROLS_VISUALITZAR FROM apartats WHERE BINARY URL = BINARY ? LIMIT 2');
            if (!$routes || !$routes->execute([self::ROUTE])) throw SifException::unavailable('Student consultation ACL lookup failed');
            $policies = $routes->fetchAll(PDO::FETCH_ASSOC);
        } catch (\PDOException $error) {
            throw new SifException('STUDENT_READ_INTRA_ACL_QUERY',503,$error);
        }
        if (count($accounts) !== 1 || count($policies) !== 1
            || !in_array($accounts[0]['LOGIN_ENABLED'] ?? null,[1,'1'],true)) {
            throw SifException::forbidden('Student consultation read permission denied');
        }
        return self::matchReadRoles($actor['roles'], $accounts[0]['ROLS'] ?? null, $policies[0]['ROLS_VISUALITZAR'] ?? null);
    }

    public static function matchReadRoles(array $signed, mixed $current, mixed $view): array
    {
        $parse = static function(array $values): array {
            $out = [];
            foreach ($values as $value) {
                if (!is_int($value) && !is_string($value)) return [];
                $value = trim((string)$value);
                if ($value === '') continue;
                if (preg_match('/^(0|[1-9][0-9]{0,9})$/D',$value) !== 1 || (float)$value > 2147483647) return [];
                $out[$value] = $value;
            }
            return array_values($out);
        };
        $signed = $parse($signed);
        $current = is_string($current) && strlen($current)<=4096 ? $parse(explode('|',$current)) : [];
        $view = is_string($view) && strlen($view)<=4096 ? $parse(explode('|',$view)) : [];
        $allowed = array_values(array_intersect($signed,$current,$view));
        if (!$signed || array_diff($signed,$current) || !$allowed) {
            throw SifException::forbidden('Student consultation read permission denied');
        }
        return $allowed;
    }
}
