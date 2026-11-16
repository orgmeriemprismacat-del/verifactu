<?php
declare(strict_types=1);

namespace Prisma\Sif\Http;

use Prisma\Sif\Exception\SifException;

/**
 * PAY-DEV-only diagnostics for signed UC020b price projection.
 * Use fixed reason/phase categories; never log exception free text, request
 * identifiers, actors, SQL, amounts, document contents or secret headers.
 */
final class Uc020bProjectionFailureDiagnostic
{
    public static function reason(\Throwable $error): string
    {
        $known = [
            'Authenticated Intranet discount assertion required.' => 'INTRA_HMAC_ASSERTION_DENIED',
            'Intranet discount actor is absent, ambiguous or disabled.' => 'INTRA_ACTOR_DISABLED',
            'Intranet discount section policy is absent or ambiguous.' => 'INTRA_APARTATS_POLICY_MISSING',
            'Current Intranet discount section permission denied.' => 'INTRA_APARTATS_PERMISSION_DENIED',
            'Intranet discount database does not match the environment.' => 'INTRA_DATABASE_MISMATCH',
            'UC020b projection action or case not authorized.' => 'ACTION_OR_CASE_DENIED',
            'UC020b authenticated roles invalid.' => 'SIGNED_ROLES_INVALID',
            'UC020b projection actor role is not permitted.' => 'PROJECTION_ROLE_DENIED',
            'UC020b case owner is absent or ambiguous.' => 'CASE_OWNER_NOT_FOUND',
            'UC020b case is not a resolved documentary enrollment.' => 'CASE_NOT_RESOLVED_OR_NOT_INSCRIPCIO',
            'UC020b case is not a trusted pending documentary origin.' => 'CASE_ORIGIN_REJECTED',
            'UC020b projection business request belongs to another case or does not exist.' => 'REQUEST_ID_BINDING_DENIED',
            'UC020b staff projection section permission denied.' => 'PROJECTION_ACTION_ACL_DENIED',
            'UC020b price action lacks an active case grant.' => 'NON_STAFF_CASE_GRANT_DENIED',
            'UC020b grant changed before writer commit.' => 'NON_STAFF_GRANT_REVOKED',
            'UC020b projection permissions not configured.' => 'PROJECTION_ROLES_NOT_CONFIGURED',
            'UC020b case action/grant configuration invalid.' => 'PROJECTION_POLICY_INVALID',
            'UC020b commercial authority provider not installed.' => 'COMMERCIAL_PROVIDER_MISSING',
            'UC020b policy provider path unsafe.' => 'COMMERCIAL_PROVIDER_PATH_UNSAFE',
            'UC020b signed projection provider incomplete.' => 'COMMERCIAL_PROVIDER_INCOMPLETE',
            'UC020b signed projection disabled.' => 'PROJECTION_DISABLED',
            'UC020b projection endpoint disabled.' => 'PROJECTION_DISABLED',
            'UC020b projection policy not configured.' => 'PROJECTION_POLICY_MISSING',
            'UC020b WEB-DEV writer connection missing.' => 'WEB_WRITER_CONFIG_MISSING',
        ];
        $message = $error->getMessage();
        if (isset($known[$message])) return $known[$message];
        return match (true) {
            $error instanceof \PDOException => 'DATABASE_FAILURE',
            $error instanceof \JsonException => 'JSON_INVALID',
            $error instanceof \TypeError => 'PHP_TYPE_ERROR',
            $error instanceof \ParseError => 'PHP_PARSE_ERROR',
            $error instanceof \Error => 'PHP_RUNTIME_FAILURE',
            $error instanceof SifException && $error->getCode() === 403 => 'AUTHORIZATION_REJECTED',
            $error instanceof SifException && $error->getCode() === 409 => 'STATE_CONFLICT',
            $error->getCode() === 401 => 'AUTHENTICATION_REJECTED',
            $error->getCode() === 403 => 'AUTHORIZATION_REJECTED',
            $error->getCode() === 409 => 'STATE_CONFLICT',
            $error->getCode() === 422 => 'PAYLOAD_REJECTED',
            default => 'SERVICE_UNAVAILABLE',
        };
    }

    public static function report(string $phase, mixed $action, \Throwable $error, int $status): void
    {
        $allowedPhases = [
            'RUNTIME','CONTENT_TYPE','INPUT','SIF_CONFIG','SIF_DATABASE',
            'HMAC_AUTH','SIGNED_PAYLOAD','INTRA_APARTATS','PROJECTION_POLICY',
            'WEB_WRITER','SERVICE_FACTORY','APPLICATION','RESPONSE',
        ];
        $allowedActions = [
            'inspect','bind-approved-amount','prepare','complete',
            'reconcile','reconcile-notification',
        ];
        $phase = in_array($phase,$allowedPhases,true) ? $phase : 'UNKNOWN';
        $action = is_string($action) && in_array($action,$allowedActions,true) ? $action : 'UNKNOWN';
        $ref = bin2hex(random_bytes(8));
        header('X-Prisma-UC020b-Projection-Reference: ' . $ref);
        error_log('UC020B_PROJECTION_FAILURE ref=' . $ref
            . ' action=' . $action . ' phase=' . $phase
            . ' reason=' . self::reason($error) . ' http=' . $status);
    }
}
