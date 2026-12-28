<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Exception\SifException;

/** DEV-only, signed request workspace ACL. Never changes environment settings
 * or authorizes another HTTP route. Existing fiscal/operation gates remain. */
final class ManualWorkspaceSectionAcl
{
    public const MANUAL = '/facturacio/factures/crear-factura-manual/';
    public const UC004 = '/alumnes/genera-factura-abans-pagar/';
    public const TPV_ANALYZER = '/facturacio/analitzador-tpv/';

    public static function roles(array $config, PDO $sif, array $actor, string $route, bool $requireEdit=true): array
    {
        if (getenv('SIF_ENV') !== 'development' || ($config['env'] ?? null) !== 'development'
            || !TransitionalBusinessRuntime::payRequest($_SERVER)
            || !in_array($route, [self::MANUAL, self::UC004, self::TPV_ANALYZER], true)
            || ($route===self::TPV_ANALYZER ? $requireEdit : !$requireEdit)) {
            throw SifException::unavailable('Workspace ACL requires PAY DEV');
        }
        TransitionalBusinessRuntime::assertDatabase($sif, 'sif');
        $intra = ($config['shared_dev_owner']??null)==='MANUAL_WORKSPACE'
            ? ConnectionFactory::makeManualWorkspaceObservationReader($config,'intranet',$actor)
            : ConnectionFactory::makeLegacyIntranet($config);
        TransitionalBusinessRuntime::assertDatabase($intra, 'intranet');
        $id = $actor['actor_id'] ?? null;
        if (!is_string($id) || $id === '' || strlen($id) > 80) {
            throw SifException::forbidden('Operator unavailable');
        }
        $q = $intra->prepare('SELECT ROLS FROM usuaris WHERE BINARY USUARI=BINARY ? LIMIT 2');
        $q->execute([$id]);
        $users = $q->fetchAll(PDO::FETCH_COLUMN);
        $q = $intra->prepare('SELECT ROLS_VISUALITZAR, ROLS_EDITAR FROM apartats WHERE BINARY URL=BINARY ? LIMIT 2');
        $q->execute([$route]);
        $acl = $q->fetchAll(PDO::FETCH_ASSOC);
        if (count($users) !== 1 || count($acl) !== 1) {
            throw SifException::forbidden('Workspace operator or ACL unavailable');
        }
        return self::matchRoles((array)($actor['roles'] ?? []), (string)$users[0],
            (string)$acl[0]['ROLS_VISUALITZAR'], (string)$acl[0][$requireEdit?'ROLS_EDITAR':'ROLS_VISUALITZAR']);
    }

    /** The AJAX workspaces already require edit for these operations.
     * A stale signed role set, missing view, or missing edit is denied. */
    public static function matchRoles(array $signed, string $current, string $view, string $edit): array
    {
        $parse = static function (array $values): array {
            $out = [];
            foreach ($values as $v) {
                if (!is_string($v) && !is_int($v)) return [];
                $v = trim((string)$v);
                if ($v === '') continue; // legacy pipe-separated ACLs may have a trailing separator
                if (!preg_match('/^(?:0|[1-9][0-9]{0,9})$/D', $v)) return [];
                $out[] = $v;
            }
            return array_values(array_unique($out));
        };
        $signed = $parse($signed);
        $current = $parse(explode('|', $current));
        $view = $parse(explode('|', $view));
        $edit = $parse(explode('|', $edit));
        $allowed = array_values(array_intersect($signed, $edit));
        if (!$signed || array_diff($signed, $current) || !array_intersect($signed, $view) || !$allowed) {
            throw SifException::forbidden('Workspace ACL denied');
        }
        return $allowed;
    }

    /** Only the already authenticated manual workspace's local service
     * configuration. Keep native routes and deployment gates independent. */
    public static function configure(array $config, PDO $sif, array $actor): array
    {
        $roles = self::roles($config, $sif, $actor, self::MANUAL);
        $config['student_economics']['full_read_roles'] = $roles;
        $config['invoice_query']['full_read_roles'] = $roles;
        $config['invoice_issue']['write_roles'] = $roles;
        $config['invoice_before_payment']['write_roles'] = $roles;
        $config['payments']['write_roles'] = $roles;
        $config['payments']['reconcile_roles'] = $roles;
        $config['usoc']['manage_roles'] = $roles;
        // Never loaded from runtime secrets or a request payload.
        $config['manual_workspace_acl_roles'] = $roles;
        return $config;
    }
}
