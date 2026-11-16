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
            // Exact operational 503 boundaries reached only when applying the
            // prepared WEB projection. Fixed classifications, never raw SQL.
            'UC020b WEB transactional tables not installed/verified.' => 'WEB_TRANSACTIONAL_TABLES_UNAVAILABLE',
            'UC020b WEB engine preflight unavailable.' => 'WEB_ENGINE_METADATA_UNAVAILABLE',
            'UC020b WEB engine metadata query failed.' => 'WEB_ENGINE_METADATA_QUERY_FAILED',
            'UC020b WEB engine metadata fetch failed.' => 'WEB_ENGINE_METADATA_FETCH_FAILED',
            'Enrollment payment flow lock insert unavailable' => 'ENROLLMENT_FLOW_LOCK_INSERT_FAILED',
            'Enrollment payment flow lock select unavailable' => 'ENROLLMENT_FLOW_LOCK_SELECT_FAILED',
            'Enrollment payment flow lock unavailable' => 'ENROLLMENT_FLOW_LOCK_UNAVAILABLE',
            'UC020b payment fence lookup unavailable.' => 'PAYMENT_FENCE_LOOKUP_UNAVAILABLE',
            'UC020b all-channel payment fence is not proven.' => 'PAYMENT_FENCE_NOT_PROVEN',
            'UC020b payment fence is not proven across all channels.' => 'PAYMENT_FENCE_NOT_PROVEN',
            'UC020b economic ledger unavailable.' => 'ECONOMIC_LEDGER_UNAVAILABLE',
            'UC020b canonical source lookup unavailable.' => 'CANONICAL_SOURCE_UNAVAILABLE',
            'UC020b WEB writer quote is not freshly confirmed.' => 'WEB_FRESH_QUOTE_UNAVAILABLE',
            'UC020b WEB CAS unavailable.' => 'WEB_CAS_PREPARE_UNAVAILABLE',
            'UC020b WEB CAS execution unavailable.' => 'WEB_CAS_EXECUTION_UNAVAILABLE',
            'UC020b WEB receipt insert unavailable.' => 'WEB_RECEIPT_INSERT_UNAVAILABLE',
            'UC020b WEB receipt execution unavailable.' => 'WEB_RECEIPT_WRITE_UNAVAILABLE',
            'UC020b cannot begin WEB writer transaction.' => 'WEB_TRANSACTION_START_UNAVAILABLE',
            'UC020b cannot begin SIF writer transaction.' => 'SIF_TRANSACTION_START_UNAVAILABLE',
            'UC020b WEB commit outcome requires durable receipt reconciliation.' => 'WEB_COMMIT_OUTCOME_UNCERTAIN',
            'UC020b WEB receipt tables are not transactional.' => 'WEB_RECEIPT_TABLES_NOT_TRANSACTIONAL',
            'UC020b WEB receipt query unavailable.' => 'WEB_RECEIPT_QUERY_UNAVAILABLE',
            'UC020b WEB receipt query execution unavailable.' => 'WEB_RECEIPT_QUERY_FAILED',
            'UC020b WEB durable receipt fetch failed.' => 'WEB_RECEIPT_FETCH_FAILED',
            'UC020b cannot begin verified WEB read transaction.' => 'WEB_RECEIPT_READ_TRANSACTION_UNAVAILABLE',
            'UC020b WEB engine metadata unavailable.' => 'WEB_RECEIPT_ENGINE_METADATA_UNAVAILABLE',
            'UC020b catalogue clock unavailable.' => 'CATALOGUE_CLOCK_UNAVAILABLE',
            'UC020b SIF reconciliation query unavailable.' => 'SIF_RECONCILE_QUERY_UNAVAILABLE',
            'UC020b SIF reconciliation SELECT failed.' => 'SIF_RECONCILE_SELECT_FAILED',
            'UC020b SIF reconciliation fetch failed.' => 'SIF_RECONCILE_FETCH_FAILED',
            'UC020b SIF reconciliation fetchAll failed.' => 'SIF_RECONCILE_FETCH_ALL_FAILED',
            'UC020b cannot begin SIF finalization transaction.' => 'SIF_FINALIZE_TRANSACTION_UNAVAILABLE',
            'UC020b finalization status policy not configured.' => 'SIF_FINALIZATION_POLICY_MISSING',
            'UC020b projection completion update unavailable.' => 'SIF_PROJECTION_FINISH_UPDATE_MISSING',
            'UC020b projection completion SQL failed.' => 'SIF_PROJECTION_FINISH_UPDATE_FAILED',
            'UC020b review completion update unavailable.' => 'SIF_REVIEW_FINISH_UPDATE_MISSING',
            'UC020b review completion SQL failed.' => 'SIF_REVIEW_FINISH_UPDATE_FAILED',
            'UC020b WEB/SIF projection row fetch failed.' => 'WEB_SIF_PROJECTION_ROW_FETCH_FAILED',
            'UC020b WEB/SIF projection rows fetch failed.' => 'WEB_SIF_PROJECTION_ROWS_FETCH_FAILED',
            'UC020b query unavailable.' => 'WEB_SIF_PROJECTION_QUERY_UNAVAILABLE',
            'UC020b query execution failed.' => 'WEB_SIF_PROJECTION_QUERY_FAILED',
            'UC020b WEB projection policy not configured.' => 'WEB_WRITER_POLICY_MISSING',
            // Read-only recovery rejects a missing/mismatched WEB receipt with
            // 409; classify these separately from an economic state mismatch.
            'UC020b durable WEB enrollment/receipt is missing or ambiguous.' => 'WEB_RECEIPT_MISSING_OR_AMBIGUOUS',
            'UC020b persisted WEB receipt differs from the authorized projection.' => 'WEB_RECEIPT_BINDING_MISMATCH',
            'UC020b WEB receipt and current enrollment are not reconciled.' => 'WEB_RECEIPT_ENROLLMENT_MISMATCH',
            'UC020b WEB receipt lacks a trusted SIF case and proposal.' => 'WEB_RECEIPT_CASE_UNTRUSTED',
            'UC020b review/projection work is absent or contradictory.' => 'SIF_REVIEW_PROJECTION_STATE_MISMATCH',
            'UC020b current trusted quote diverges from the projected offer.' => 'SIF_TRUSTED_QUOTE_DRIFT',
            'UC020b durable projection not found.' => 'SIF_PROJECTION_JOURNAL_NOT_FOUND',
            'UC020b projection owner cannot be resolved.' => 'SIF_PROJECTION_OWNER_NOT_FOUND',
            'UC020b source operation or resolved case is no longer eligible.' => 'SIF_CASE_NOT_ELIGIBLE',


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
