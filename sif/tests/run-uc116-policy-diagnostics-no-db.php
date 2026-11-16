<?php
declare(strict_types=1);

/** Tests UC116 fixed diagnostic codes and phase boundaries; no DB/HTTP/secrets. */
require_once dirname(__DIR__) . '/src/Http/Uc116EnrollmentFailureDiagnostic.php';
use Prisma\Sif\Http\Uc116EnrollmentFailureDiagnostic as Diagnostic;

$cases = [
    'UC020b projection endpoint disabled.' => 'UC020B_PROJECTION_DISABLED',
    'UC020b projection policy not configured.' => 'UC020B_PROJECTION_POLICY_MISSING',
    'UC020b projection policy malformed.' => 'UC020B_PROJECTION_POLICY_JSON_INVALID',
    'UC020b projection policy shape invalid.' => 'UC020B_PROJECTION_POLICY_SHAPE_INVALID',
    'UC020b WEB-DEV writer connection missing.' => 'UC020B_PROJECTION_WEB_WRITER_MISSING',
    'UC020b pending-case intake is disabled.' => 'UC020B_INTAKE_DISABLED',
    'UC020b intake policy is not configured.' => 'UC020B_INTAKE_POLICY_MISSING',
    'UC020b intake policy JSON invalid.' => 'UC020B_INTAKE_POLICY_JSON_INVALID',
    'UC020b intake policy is empty.' => 'UC020B_INTAKE_POLICY_EMPTY',
];
$passes = 0;
foreach ($cases as $message => $expected) {
    $actual = Diagnostic::reason(new RuntimeException($message, 503));
    if ($actual !== $expected) throw new RuntimeException('Wrong fixed reason for ' . $expected);
    ++$passes;
}
if (Diagnostic::reason(new RuntimeException('mysql:password=value',503)) !== 'UNCLASSIFIED_FAILURE')
    throw new RuntimeException('Sensitive unknown exception was not withheld');
++$passes;

$source = file_get_contents(dirname(__DIR__) . '/public/api/discount-evidence/manage.php');
if (!is_string($source)) throw new RuntimeException('UC116 manage endpoint missing');
// Parse the actual endpoint: a syntax error occurs before its HTTP/ACL/JSON guards.
try { token_get_all($source, TOKEN_PARSE); }
catch (ParseError $error) {
    throw new RuntimeException('UC116 manage endpoint contains invalid PHP syntax', 0, $error);
}
++$passes;
$boundaries = [
    ["UC020B_WEB_CONNECTION", 'ConnectionFactory::makeLegacy($config)'],
    ["UC020B_PROJECTION_POLICY", "config/uc020b-projection.php"],
    ["UC020B_INTAKE_POLICY", "config/uc020b-intake.php"],
    ["UC020B_CASE_PREPARATION", '$preparer->prepare('],
    ["UC020B_PAYMENT_ACCESS", '$s=$db->prepare('],
];
foreach ($boundaries as [$phase, $statement]) {
    $phaseAt = strpos($source, "\$uc116ManagePhase='{$phase}'");
    $callAt = $phaseAt === false ? false : strpos($source, $statement, $phaseAt);
    if ($phaseAt === false || $callAt === false || $callAt > $phaseAt + 300)
        throw new RuntimeException('Missing or stale diagnostic boundary: ' . $phase);
    ++$passes;
}
echo "UC116 policy diagnostics: {$passes} PASS / 0 FAIL (no DB or HTTP)\n";
