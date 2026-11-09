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
        'UC020B_INTAKE_REQUEST_ROLES_INVALID' => 'UC020B_INTAKE_REQUEST_ROLES_INVALID',
        'UC020B_INTAKE_PENDING_STATES_INVALID' => 'UC020B_INTAKE_PENDING_STATES_INVALID',
        'UC020B_INTAKE_BENEFICIARY_ROLES_INVALID' => 'UC020B_INTAKE_BENEFICIARY_ROLES_INVALID',
        'UC020B_INTAKE_RULES_INVALID' => 'UC020B_INTAKE_RULES_INVALID',
        'UC020B_INTAKE_RULE_PRODUCT_CODES_INVALID' => 'UC020B_INTAKE_RULE_PRODUCT_CODES_INVALID',
        'UC020b documentary policy shape invalid.' => 'UC020B_INTAKE_POLICY_SHAPE_INVALID',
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
