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
