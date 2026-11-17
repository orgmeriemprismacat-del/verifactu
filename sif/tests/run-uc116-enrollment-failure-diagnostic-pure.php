<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(1); }
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Http\Uc116EnrollmentFailureDiagnostic as Diagnostic;

$checks = 0;
$verify = static function (bool $ok, string $label) use (&$checks): void {
    if (!$ok) throw new RuntimeException('UC116 diagnostic regression: ' . $label);
    ++$checks;
};
$cases = [
    ['Invalid internal API key', 401, 'HMAC_KEY_REJECTED'],
    ['Invalid internal API signature', 401, 'HMAC_SIGNATURE_INVALID'],
    ['Expired internal API request', 401, 'HMAC_CLOCK_SKEW'],
    ['Internal API request replay detected', 409, 'HMAC_REPLAY_REJECTED'],
    ['Internal API authentication is not configured', 0, 'HMAC_SERVER_CONFIG'],
    ['UC116 enrollment authorization is not configured.', 503, 'UC116_ACTOR_TTL_CONFIG'],
    ['UC116 role configuration is invalid.', 0, 'UC116_ROLE_POLICY_INVALID'],
    ['UC116 enrollment actor has no submitted-document authority.', 403, 'UC116_ROLE_DENIED'],
    ['UC020b enrollment document intake disabled.', 503, 'UC020B_INTAKE_DISABLED'],
    ['UC116 case access denied.', 403, 'UC116_SUBMIT_GRANT_DENIED'],
    ['Discount evidence private root is not safely configured.', 503, 'UC116_PRIVATE_ROOT_UNAVAILABLE'],
    ['Discount evidence private root permissions are too broad.', 403, 'UC116_PRIVATE_ROOT_PERMISSIONS'],
    ['Private evidence folder is unavailable.', 503, 'UC116_PRIVATE_FOLDER_UNAVAILABLE'],
    ['Private evidence folder is not isolated.', 403, 'UC116_PRIVATE_FOLDER_PERMISSIONS'],
    ['UC116 staging failed.', 503, 'UC116_PRIVATE_STAGING_FAILED'],
    ['Could not allocate private evidence staging.', 503, 'UC116_PRIVATE_ALLOCATION_FAILED'],
    ['Could not write private discount evidence.', 503, 'UC116_PRIVATE_WRITE_FAILED'],
    ['Could not publish private discount evidence.', 503, 'UC116_PRIVATE_PUBLISH_FAILED'],
    ['Private discount evidence is unavailable.', 503, 'UC116_PRIVATE_EVIDENCE_UNAVAILABLE'],
    ['UC-116 evidence retry conflicts with an existing record.', 409, 'UC116_EVIDENCE_RETRY_CONFLICT'],
    ['UC-116 private evidence metadata is not ready.', 409, 'UC116_EVIDENCE_NOT_READY'],
    ['UC-116 validation is not pending for this internal subject and operation.', 409, 'UC116_CASE_NOT_PENDING'],
    ['UC-116 evidence binding changed during private storage.', 409, 'UC116_EVIDENCE_BINDING_CHANGED'],
    ['UC-116 evidence status changed during private storage.', 409, 'UC116_EVIDENCE_STATE_CHANGED'],
    ['UC020b commercial operation must be staged exactly once.', 409, 'UC020B_OPERATION_NOT_UNIQUE'],
    ['UC020b operation is not a pending unfiscalized enrollment.', 409, 'UC020B_OPERATION_NOT_PENDING'],
    ['UC020b subject is not a declared beneficiary of this operation.', 409, 'UC020B_BENEFICIARY_ROLE_CONFLICT'],
    ['UC020b idempotency key was reused for a different case or rule.', 409, 'UC020B_CASE_IDEMPOTENCY_CONFLICT'],
    ['UC020b duplicate documentary case needs explicit reconciliation.', 409, 'UC020B_DUPLICATE_DOCUMENTARY_CASE'],
    ['UC020b proof does not belong to the original enrollment.', 409, 'UC020B_WEB_RECEIPT_BINDING_CONFLICT'],
    ['UC020b provisional WEB receipt commitment changed.', 409, 'UC020B_WEB_RECEIPT_COMMITMENT_MISMATCH'],
    ['UC020b WEB enrollment type or course changed.', 409, 'UC020B_WEB_ENROLLMENT_CHANGED'],
    ['UC020b SIF snapshot differs from pending WEB price.', 409, 'UC020B_WEB_PRICE_MISMATCH'],

];
foreach ($cases as [$message, $status, $expected]) {
    $error = new RuntimeException($message, $status);
    $verify(Diagnostic::reason($error) === $expected, $expected);
}
$verify(Diagnostic::reason(new PDOException('SQLSTATE[42000]: SELECT sensitive data')) === 'DATABASE_FAILURE', 'no SQL leakage');
$verify(Diagnostic::reason(new JsonException('private JSON values')) === 'JSON_CONFIGURATION_OR_PAYLOAD_INVALID', 'no JSON leakage');
$verify(Diagnostic::reason(SifException::unauthorized('Unrecognized auth header')) === 'AUTHENTICATION_REJECTED', 'unlisted auth');
$verify(Diagnostic::reason(SifException::conflict('UC020b unknown sensitive conflict')) === 'STATE_CONFLICT', 'unlisted conflict does not leak details');
$verify(Diagnostic::reason(new RuntimeException('private-secret=abc user DNI')) === 'UNCLASSIFIED_FAILURE', 'no arbitrary log');
$verify(Diagnostic::reason(new Error('private file paths')) === 'PHP_RUNTIME_FAILURE', 'no runtime details');
$reference=Diagnostic::reference();
$verify(preg_match('/^[a-f0-9]{16}$/D',$reference) === 1, 'random opaque reference');
$verify($reference !== Diagnostic::reference(), 'unique references');

$endpoint=file_get_contents(dirname(__DIR__).'/public/api/discount-evidence/enrollment.php');
$verify(is_string($endpoint) && str_contains($endpoint,'UC116_ENROLLMENT_FAILURE ref='), 'private diagnostic is connected');
$verify(is_string($endpoint) && str_contains($endpoint,"'UC116_ENROLLMENT_REJECTED'"), 'public error unchanged');
$verify(is_string($endpoint) && str_contains($endpoint,"=== 'pay-dev.prisma.cat'"), 'PAY-DEV only');
$verify(is_string($endpoint) && substr_count($endpoint,'->authenticate($_SERVER, $raw') === 1, 'HMAC path unchanged');
$verify(is_string($endpoint) && substr_count($endpoint,"file_get_contents('php://input'") === 1, 'bounded input read once');
$verify(is_string($endpoint) && str_contains($endpoint,"'UC020B_CASE_REGISTRATION'"), 'postauth phase kept');
$verify(is_string($endpoint) && !str_contains($endpoint,'error_log($error->getMessage()'), 'no freeform logging');
$manage=file_get_contents(dirname(__DIR__).'/public/api/discount-evidence/manage.php');
$verify(is_string($manage) && str_contains($manage,'UC116_CUSTODY_FAILURE ref='), 'private evidence log wired');
$verify(is_string($manage) && str_contains($manage,"=== 'pay-dev.prisma.cat'"), 'custody logger DEV-only');
$verify(is_string($manage) && str_contains($manage,"'UC116_REQUEST_REJECTED'"), 'custody public JSON unchanged');
$verify(is_string($manage) && substr_count($manage,'->authenticate($_SERVER,$raw') === 1, 'custody HMAC unchanged');
$verify(is_string($manage) && str_contains($manage,"'SUBMIT_EVIDENCE',$roles"), 'custody grant still required');
$verify(is_string($manage) && str_contains($manage,'$services->submission->submit('), 'custody storage still delegated');
$verify(is_string($manage) && !str_contains($manage,'error_log($e->getMessage()'), 'no custody freeform error logging');
echo 'UC116 enrollment and custody private diagnostics: '.$checks.' PASS (pure, no DB/HTTP)'.PHP_EOL;
