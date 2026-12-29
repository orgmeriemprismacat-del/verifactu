<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Exception\SifException;

/**
 * Independent SIF backstop for the existing Intranet ACL.
 *
 * A signed HMAC role assertion is not sufficient: internal clients may share
 * credentials. The real human actor must still possess VIEW and EDIT on the
 * exact canonical apartats URL in the current, read-only INTRA database.
 */
final class PaymentLinkIntranetAcl
{
    private const ROUTE = '/facturacio-sif-bloquejar-enllac.php';

    public function assertAllowed(PDO $intranetDb, string $actorId): void
    {
        $this->assertRouteAllowed($intranetDb, $actorId, self::ROUTE);
    }

    /** CUR010 uses the same canonical ACL, never the payment-link-admin grant. */
    public function assertCourseStateAllowed(PDO $intranetDb, string $actorId): void
    {
        if (getenv('SIF_ENV') !== 'development' || getenv('INTRA_RBAC_NORMALIZED_READ_WRITE_ENABLED'))
            throw SifException::forbidden('Course-state ACL outside current DEV policy');
        $this->assertRouteAllowed($intranetDb, $actorId, '/cursos/previ-inici-cursos/estat-cursos/');
    }

    private function assertRouteAllowed(PDO $intranetDb, string $actorId, string $route): void
    {
        if ($actorId === '' || trim($actorId) !== $actorId || strlen($actorId) > 120) {
            throw SifException::forbidden('Invalid Intranet payment-link actor');
        }
        $stage='SCHEMA';
        try {
            $identityQuery = $intranetDb->query('SELECT DATABASE()');
            if ($identityQuery === false) {
                throw SifException::unavailable('Intranet database identity unreadable');
            }
            $database = $identityQuery->fetchColumn();
            $environment = strtolower(trim((string) getenv('SIF_ENV')));
            if (($environment === 'development' || $environment === 'dev')
                ? $database !== 'intra_dev'
                : ($environment !== 'test' || $database !== 'sif_test_uc001_identity_intra')) {
                throw SifException::forbidden('Payment-link ACL is outside isolated Intranet');
            }

            $stage='ACTOR';
            $userQuery = $intranetDb->prepare(
                'SELECT ROLS FROM usuaris WHERE BINARY USUARI = BINARY ? LIMIT 2'
            );
            if ($userQuery === false || $userQuery->execute([$actorId]) !== true) {
                throw SifException::unavailable('Intranet actor lookup failed');
            }
            $users = $userQuery->fetchAll(PDO::FETCH_COLUMN);
            if (!is_array($users) || count($users) !== 1
                || !is_string($users[0]) || $users[0] === '') {
                throw SifException::forbidden('Unknown or ambiguous Intranet actor');
            }

            $stage='ROUTE';
            $routeQuery = $intranetDb->prepare(
                'SELECT ROLS_VISUALITZAR, ROLS_EDITAR FROM apartats '
                . 'WHERE BINARY URL = BINARY ? LIMIT 2'
            );
            if ($routeQuery === false || $routeQuery->execute([$route]) !== true) {
                throw SifException::unavailable('Intranet payment-link ACL unavailable');
            }
            $routes = $routeQuery->fetchAll(PDO::FETCH_ASSOC);
            if (!is_array($routes) || count($routes) !== 1) {
                throw SifException::forbidden('Missing or ambiguous Intranet payment-link ACL');
            }
            $roles = $this->parseRoles($users[0]);
            $view = $this->parseRoles((string) ($routes[0]['ROLS_VISUALITZAR'] ?? ''));
            $edit = $this->parseRoles((string) ($routes[0]['ROLS_EDITAR'] ?? ''));
            if (!array_intersect($roles, $view) || !array_intersect($roles, $edit)) {
                throw SifException::forbidden('Intranet payment-link permission denied');
            }
        } catch (\PDOException $error) {
            // Keep the 503 fail-closed; retain a bounded statement stage and
            // numeric SQL diagnostics, never the driver message or bindings.
            $state=(string)($error->errorInfo[0]??$error->getCode());
            if (preg_match('/^[A-Z0-9]{5}$/D',$state)!==1) $state='-';
            $errno=(int)($error->errorInfo[1]??0);
            error_log('SIF_PAYMENT_LINK_ACL_READ_FAIL stage='.$stage.' sqlstate='.$state.' mysql_errno='.$errno);
            throw new SifException('Intranet payment-link authorization lookup failed',503,$error);
        }
    }

    private function parseRoles(string $text): array
    {
        $roles = [];
        foreach (explode('|', $text) as $token) {
            $token = trim($token);
            if (preg_match('/^[1-9][0-9]{0,9}$/D', $token) === 1
                && (float) $token <= 2147483647) {
                $roles[$token] = true;
            }
        }
        return array_keys($roles);
    }
}
