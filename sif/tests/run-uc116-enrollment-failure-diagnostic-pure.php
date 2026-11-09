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
];
foreach ($cases as [$message, $status, $expected]) {
    $error = new RuntimeException($message, $status);
    $verify(Diagnostic::reason($error) === $expected, $expected);
}
$verify(Diagnostic::reason(new PDOException('SQLSTATE[42000]: SELECT sensitive data')) === 'DATABASE_FAILURE', 'no SQL leakage');
$verify(Diagnostic::reason(new JsonException('private JSON values')) === 'JSON_CONFIGURATION_OR_PAYLOAD_INVALID', 'no JSON leakage');
$verify(Diagnostic::reason(SifException::unauthorized('Unrecognized auth header')) === 'AUTHENTICATION_REJECTED', 'unlisted auth');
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
echo 'UC116 enrollment private diagnostics: '.$checks.' PASS (pure, no DB/HTTP)'.PHP_EOL;
