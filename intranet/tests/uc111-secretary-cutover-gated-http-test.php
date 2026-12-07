<?php
declare(strict_types=1);

/**
 * Real UC-111 handler preflight with deliberately absent session/DB/HMAC.
 * Never perform an enabled POST: we test the default-off 503 and pre-bootstrap
 * method guard only. No secret is required.
 */
$target = dirname(__DIR__) . '/app/ajax/alumnes/sendMsgValidatProfessorNovell.php';
$source = file_get_contents($target);
if (!is_string($source)) throw new RuntimeException('Missing canonical handler source');

$pass = 0;
$cases = [
    ['development', '0', '0', '0', 'POST', 503, 'UC111_SECRETARY_CUTOVER_PENDING'],
    ['development', '1', '0', '0', 'POST', 503, 'UC111_SECRETARY_CUTOVER_PENDING'],
    ['development', '0', '1', '0', 'POST', 503, 'UC111_SECRETARY_CUTOVER_PENDING'],
    ['local', '1', '1', '1', 'POST', 503, 'UC111_SECRETARY_CUTOVER_PENDING'],
    ['production', '1', '1', '0', 'POST', 503, 'UC111_SECRETARY_CUTOVER_PENDING'],
    ['production', '1', '1', '1', 'GET', 405, 'METHOD_NOT_ALLOWED'],
    ['development', '1', '1', '0', 'GET', 405, 'METHOD_NOT_ALLOWED'],
    ['preproduction', '1', '1', '0', 'PUT', 405, 'METHOD_NOT_ALLOWED'],
];
$names = [
    'SIF_ENV', 'SIF_NOVICE_SECRETARY_DECISION_ENABLED',
    'SIF_NOVICE_SECRETARY_CUTOVER_QUALIFIED',
    'SIF_NOVICE_SECRETARY_PRODUCTION_ENABLED',
];
$original = [];
foreach ($names as $name) $original[$name] = getenv($name);
try {
    foreach ($cases as [$environment, $decision, $qualified, $prod, $method, $status, $error]) {
        foreach (array_combine($names, [$environment, $decision, $qualified, $prod]) as $key => $value) {
            putenv($key . '=' . $value);
        }
        $_SERVER['REQUEST_METHOD'] = $method;
        $_SESSION = ['uc111_test_sentinel' => 'unchanged'];
        $_POST = ['requestId' => ['untrusted']];
        http_response_code(200);
        ob_start();
        include $target;
        $body = (string) ob_get_clean();
        $json = json_decode($body, true);
        if (http_response_code() !== $status
            || ($json['error_code'] ?? null) !== $error
            || ($_SESSION ?? null) !== ['uc111_test_sentinel' => 'unchanged']
            || session_status() === PHP_SESSION_ACTIVE) {
            throw new RuntimeException('UC111 gate produced unsafe response for ' . $environment . '/' . $method);
        }
        if ($status === 503
            && (($json['mutation_performed'] ?? null) !== false
                || ($json['notification_queued'] ?? null) !== false)) {
            throw new RuntimeException('UC111 default-off response lied about effects');
        }
        ++$pass;
    }
} finally {
    foreach ($original as $name => $value) {
        if ($value === false) putenv($name);
        else putenv($name . '=' . $value);
    }
}

// Completeness contracts: the gate may be opened for qualified QA, but
// authenticated objects must be used; no serialized session values as objects.
$checks = [
    'double-gated preflight' => str_contains($source, 'NoviceSecretaryRuntimeGate::fromEnvironment()'),
    'private runtime loaded before feature gate' => strpos($source, 'IntranetRuntimeEnvironment::load()')
        < strpos($source, 'NoviceSecretaryRuntimeGate::fromEnvironment()'),
    'feature gate before session bootstrap' => strpos($source, 'NoviceSecretaryRuntimeGate::fromEnvironment()')
        < strpos($source, "require \$root . '/app/inc/comprovarSessio.php'"),
    'method checked before session bootstrap' => strpos($source, 'METHOD_NOT_ALLOWED')
        < strpos($source, 'IntranetDiscountSectionAccess::actor('),
    'current apartats edit permission' => str_contains($source, "'WRITE'"),
    'no obsolete intranet session object' => !str_contains($source, 'LegacyInvoiceReadContext::open('),
    'no serialized session objects' => !str_contains($source, "\$_SESSION['usuari']->")
        && !str_contains($source, "\$_SESSION['intranet']->"),
    'utf8mb4 before legacy writer' => strpos($source, "set_charset('utf8mb4')")
        < strpos($source, 'LegacyNoviceDecisionWriter())->apply('),
    'SIF final checkpoint before success' => strpos($source, 'NoviceSecretaryCutoverGuard::requireCompleted(')
        < strpos($source, 'NoviceValidationRequestMemo::rememberSuccess('),
];
foreach ($checks as $name => $ok) {
    if (!$ok) throw new RuntimeException('UC111 handler completeness: ' . $name);
    ++$pass;
}
echo "UC111 secretary gated HTTP preflight: {$pass} PASS / 0 FAIL; no DB/HMAC/SMTP.\n";

