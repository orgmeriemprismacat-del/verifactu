<?php
declare(strict_types=1);

namespace Prisma\Sif\Http;

use Prisma\Sif\Exception\SifException;

/**
 * Bounded, server-private UC116 enrollment diagnostics.
 * No request body, headers, key material, PII, SQL or free-form exception text.
 */
final class Uc116EnrollmentFailureDiagnostic
{
    private const KNOWN_REASONS = [
        'UC116 enrollment authorization is not configured.' => 'UC116_ACTOR_TTL_CONFIG',
        'UC116 role configuration is invalid.' => 'UC116_ROLE_POLICY_INVALID',
        'Internal API authentication is not configured' => 'HMAC_SERVER_CONFIG',
        'Invalid internal API key' => 'HMAC_KEY_REJECTED',
        'Invalid internal API timestamp' => 'HMAC_TIMESTAMP_INVALID',
        'Expired internal API request' => 'HMAC_CLOCK_SKEW',
        'Invalid internal API request id' => 'HMAC_REQUEST_ID_INVALID',
        'Invalid internal API actor' => 'HMAC_ACTOR_INVALID',
        'Internal API actor roles are required' => 'HMAC_ROLES_MISSING',
        'Internal API actor roles are too long' => 'HMAC_ROLES_TOO_LONG',
        'Invalid internal API signature' => 'HMAC_SIGNATURE_INVALID',
        'Internal API request replay detected' => 'HMAC_REPLAY_REJECTED',
        'Internal API replay journal requires autocommit' => 'HMAC_JOURNAL_UNAVAILABLE',
        'Internal API replay journal is unavailable' => 'HMAC_JOURNAL_UNAVAILABLE',
        'Internal API replay journal write failed' => 'HMAC_JOURNAL_UNAVAILABLE',
        'Internal API replay journal is not committed' => 'HMAC_JOURNAL_UNAVAILABLE',
        'UC116 enrollment actor has no submitted-document authority.' => 'UC116_ROLE_DENIED',
        'UC020b enrollment document intake disabled.' => 'UC020B_INTAKE_DISABLED',
        // Config-only UC020b failures, reported as fixed reason codes (no secret values).
        'UC020b projection endpoint disabled.' => 'UC020B_PROJECTION_DISABLED',
        'UC020b projection policy not configured.' => 'UC020B_PROJECTION_POLICY_MISSING',
        'UC020b projection policy malformed.' => 'UC020B_PROJECTION_POLICY_JSON_INVALID',
        'UC020b projection policy shape invalid.' => 'UC020B_PROJECTION_POLICY_SHAPE_INVALID',
        'UC020b WEB-DEV writer connection missing.' => 'UC020B_PROJECTION_WEB_WRITER_MISSING',
        'UC020b pending-case intake is disabled.' => 'UC020B_INTAKE_DISABLED',
        'UC020b intake policy is not configured.' => 'UC020B_INTAKE_POLICY_MISSING',
        'UC020b intake policy JSON invalid.' => 'UC020B_INTAKE_POLICY_JSON_INVALID',
        'UC020b intake policy is empty.' => 'UC020B_INTAKE_POLICY_EMPTY',

        'UC020B_INTAKE_REQUEST_ROLES_INVALID' => 'UC020B_INTAKE_REQUEST_ROLES_INVALID',
        'UC020B_INTAKE_PENDING_STATES_INVALID' => 'UC020B_INTAKE_PENDING_STATES_INVALID',
        'UC020B_INTAKE_BENEFICIARY_ROLES_INVALID' => 'UC020B_INTAKE_BENEFICIARY_ROLES_INVALID',
        'UC020B_INTAKE_RULES_INVALID' => 'UC020B_INTAKE_RULES_INVALID',
        'UC020B_INTAKE_RULE_PRODUCT_CODES_INVALID' => 'UC020B_INTAKE_RULE_PRODUCT_CODES_INVALID',
        'UC020b documentary policy shape invalid.' => 'UC020B_INTAKE_POLICY_SHAPE_INVALID',
        // Known UC020b case-registration conflicts: fixed private reason codes
        // preserve the actual cause without logging SQL, identity, rule payloads
        // or a free-form exception. Unknown conflicts still map to STATE_CONFLICT.
        'UC020b commercial operation must be staged exactly once.' => 'UC020B_OPERATION_NOT_UNIQUE',
        'UC020b proof cannot attach to a changed commercial operation.' => 'UC020B_OPERATION_CHANGED',
        'UC020b proof request does not match the signed staged receipt.' => 'UC020B_SIGNED_RECEIPT_MISMATCH',
        'UC020b registration requires its own transaction.' => 'UC020B_REGISTRATION_TRANSACTION_CONFLICT',
        'UC020b operation is not a pending unfiscalized enrollment.' => 'UC020B_OPERATION_NOT_PENDING',
        'UC020b subject is not a declared beneficiary of this operation.' => 'UC020B_BENEFICIARY_ROLE_CONFLICT',
        'UC020b idempotency key was reused for a different case or rule.' => 'UC020B_CASE_IDEMPOTENCY_CONFLICT',
        'UC020b duplicate documentary case needs explicit reconciliation.' => 'UC020B_DUPLICATE_DOCUMENTARY_CASE',
        'UC020b operation has an incoherent commercial snapshot.' => 'UC020B_MONETARY_SNAPSHOT_CONFLICT',
        'UC020b monetary snapshot is not exact.' => 'UC020B_MONETARY_SNAPSHOT_INVALID',
        'UC020b pending case was not durably inserted.' => 'UC020B_CASE_INSERT_NOT_CONFIRMED',
        'UC020b evidence case was decided or changed.' => 'UC020B_CASE_STATE_CHANGED',
        'UC020b duplicate upload grant.' => 'UC020B_DUPLICATE_UPLOAD_GRANT',
        'UC020b WEB read lock lost.' => 'UC020B_WEB_LOCK_LOST',
        'UC020b proof does not belong to the original enrollment.' => 'UC020B_WEB_RECEIPT_BINDING_CONFLICT',
        'UC020b proof price is invalid.' => 'UC020B_PROOF_PRICE_INVALID',
        'UC020b proof quote differs from the staged operation.' => 'UC020B_PROOF_PRICE_MISMATCH',
        'UC020b WEB intake lock is already held.' => 'UC020B_WEB_LOCK_ALREADY_HELD',
        'UC020b WEB intake lost its shared row lock.' => 'UC020B_WEB_SHARED_LOCK_LOST',
        'UC020b WEB read rollback could not be confirmed.' => 'UC020B_WEB_ROLLBACK_UNCERTAIN',
        'UC020b pending enrollment reader cannot borrow a transaction.' => 'UC020B_WEB_READER_TRANSACTION_CONFLICT',
        'UC020b pending WEB locking read has no transaction.' => 'UC020B_WEB_LOCK_MISSING',
        'UC020b SIF pending operation is not eligible for documentary intake.' => 'UC020B_OPERATION_INELIGIBLE',
        'UC020b pending WEB enrollment missing or ambiguous.' => 'UC020B_WEB_ENROLLMENT_MISSING',
        'UC020b WEB enrollment type or course changed.' => 'UC020B_WEB_ENROLLMENT_CHANGED',
        'UC020b enrollment has invalid exact amounts.' => 'UC020B_ENROLLMENT_AMOUNT_INVALID',
        'UC020b SIF snapshot differs from pending WEB price.' => 'UC020B_WEB_PRICE_MISMATCH',
        'UC020b WEB receipt identity is not canonical.' => 'UC020B_WEB_RECEIPT_IDENTITY_INVALID',
        'UC020b provisional WEB receipt commitment changed.' => 'UC020B_WEB_RECEIPT_COMMITMENT_MISMATCH',
        'UC020b academic document declaration is incomplete.' => 'UC020B_ACADEMIC_DOCUMENT_INCOMPLETE',
        'UC020b academic document declaration is not canonical.' => 'UC020B_ACADEMIC_DOCUMENT_INVALID',
        'UC020b enrollment payment identity is unavailable.' => 'UC020B_PAYMENT_IDENTITY_CONFLICT',
        'UC020b provisional payment amount is unavailable.' => 'UC020B_PAYMENT_AMOUNT_CONFLICT',
        'UC020b provisional enrollment has a payment.' => 'UC020B_PAYMENT_ALREADY_PRESENT',

        // UC116 manage.php / evidence storage, all classified only in private logs.
        'UC116 case access denied.' => 'UC116_SUBMIT_GRANT_DENIED',
        'Discount evidence private root is not safely configured.' => 'UC116_PRIVATE_ROOT_UNAVAILABLE',
        'Discount evidence private root permissions are too broad.' => 'UC116_PRIVATE_ROOT_PERMISSIONS',
        'Private evidence folder is unavailable.' => 'UC116_PRIVATE_FOLDER_UNAVAILABLE',
        'Private evidence folder is not isolated.' => 'UC116_PRIVATE_FOLDER_PERMISSIONS',
        'UC116 staging failed.' => 'UC116_PRIVATE_STAGING_FAILED',
        'Could not allocate private evidence staging.' => 'UC116_PRIVATE_ALLOCATION_FAILED',
        'Could not write private discount evidence.' => 'UC116_PRIVATE_WRITE_FAILED',
        'Could not publish private discount evidence.' => 'UC116_PRIVATE_PUBLISH_FAILED',
        'Private discount evidence is unavailable.' => 'UC116_PRIVATE_EVIDENCE_UNAVAILABLE',
        'UC-116 evidence retry conflicts with an existing record.' => 'UC116_EVIDENCE_RETRY_CONFLICT',
        'UC-116 private evidence metadata is not ready.' => 'UC116_EVIDENCE_NOT_READY',
        'UC-116 validation is not pending for this internal subject and operation.' => 'UC116_CASE_NOT_PENDING',
        'UC-116 evidence binding changed during private storage.' => 'UC116_EVIDENCE_BINDING_CHANGED',
        'UC-116 evidence status changed during private storage.' => 'UC116_EVIDENCE_STATE_CHANGED',
        'UC116 case already resolved.' => 'UC116_CASE_RESOLVED',
        'UC116 evidence unavailable for review.' => 'UC116_DOCUMENT_ABSENT',
        'UC-116 evidence versions require reconciliation.' => 'UC116_DOCUMENT_VERSIONS_CONFLICT',
        'UC-116 private proof verification is inconsistent.' => 'UC116_DOCUMENT_INTEGRITY',
    ];

    public static function reason(\Throwable $error): string
    {
        // Never return arbitrary exception messages. All other reasons are
        // classified only by exception type or status.
        $known = self::KNOWN_REASONS[$error->getMessage()] ?? null;
        if ($known !== null) {
            return $known;
        }
        if ($error instanceof \PDOException) {
            return 'DATABASE_FAILURE';
        }
        if ($error instanceof \JsonException) {
            return 'JSON_CONFIGURATION_OR_PAYLOAD_INVALID';
        }
        if ($error instanceof SifException) {
            return match ($error->getCode()) {
                401 => 'AUTHENTICATION_REJECTED',
                403 => 'AUTHORIZATION_REJECTED',
                409 => 'STATE_CONFLICT',
                422 => 'VALIDATION_REJECTED',
                default => 'SIF_UNAVAILABLE',
            };
        }
        if ($error instanceof \TypeError) {
            return 'PHP_TYPE_ERROR';
        }
        if ($error instanceof \ParseError) {
            return 'PHP_PARSE_ERROR';
        }
        if ($error instanceof \Error) {
            // No exception details are ever returned to HTTP or logs.
            // These fixed categories distinguish incomplete FTP deployment
            // from a type mismatch without naming PHP classes/paths.
            $message = $error->getMessage();
            if (preg_match('/^Class "[^"]+" not found$/D', $message) === 1) {
                return 'PHP_CLASS_NOT_DEPLOYED';
            }
            if (str_starts_with($message, 'Call to undefined method ')) {
                return 'PHP_METHOD_NOT_FOUND';
            }
            if (str_contains($message, 'Failed opening required ')) {
                return 'PHP_REQUIRED_FILE_MISSING';
            }
            return 'PHP_RUNTIME_FAILURE';
        }
        return 'UNCLASSIFIED_FAILURE';
    }

    public static function reference(): string
    {
        return bin2hex(random_bytes(8));
    }
}
