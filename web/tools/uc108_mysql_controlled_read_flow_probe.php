<?php
/**
 * UC-108: controlled MySQL read-flow probe using a synthetic, random document.
 * Runs the real five-component read path (SELECT + GET_LOCK + TX + RELEASE).
 * NEVER enrolls, writes student rows, sends mail, or authorizes cutover.
 * Run ONLY against a controlled non-production MySQL and minimal privileges.
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(2); }
if (getenv('UC108_READ_PROBE_ACK') !== 'CONTROLLED_MYSQL_READ_ONLY') {
    fwrite(STDERR, "UC-108 controlled read probe requires explicit acknowledgement\n");
    exit(2);
}
if (!class_exists('mysqli')) {
    fwrite(STDERR, "UC-108 controlled read probe requires mysqli\n");
    exit(2);
}
$host = getenv('UC108_READ_HOST');
$user = getenv('UC108_READ_USER');
$pass = getenv('UC108_READ_PASS');
$name = getenv('UC108_READ_DB');
$route = getenv('UC108_READ_ROUTE');
$port = getenv('UC108_READ_PORT') ?: '3306';
if (!is_string($host) || $host === '' || !is_string($user) || $user === '' ||
    !is_string($pass) || !is_string($name) || $name === '' ||
    !is_string($route) || preg_match('~\A/tastets/[a-z0-9][a-z0-9-]{0,98}\z~D', $route) !== 1 ||
    !is_string($port) || !ctype_digit($port) || (int)$port < 1 || (int)$port > 65535) {
    fwrite(STDERR, "UC-108 controlled read probe: invalid configuration or tastet route\n");
    exit(2);
}
require_once dirname(__DIR__) . '/Uc108Validation.php';
require_once dirname(__DIR__) . '/Uc108AtomicEnrollment.php';
require_once dirname(__DIR__) . '/Uc108LegacyRegistrationReadModel.php';
require_once dirname(__DIR__) . '/Uc108EnrollmentReadCoordinator.php';
require_once dirname(__DIR__) . '/Uc108StrictReadSession.php';
$db = null;
$verified = false;
try {
    $db = new mysqli($host, $user, $pass, $name, (int)$port);
    if ($db->set_charset('utf8mb4') !== true) {
        throw new RuntimeException('UC-108 character-set setup failed');
    }
    $connection = new Uc108StrictReadSession($db);
    // Never look up or print a real pupil document. This is unique per run.
    $synthetic = 'UC108PROBE' . strtoupper(bin2hex(random_bytes(16)));
    $command = [
        'tastetRoute' => $route,
        'claimedCourseCode' => '',
        'documentType' => 'Altres',
        'document' => $synthetic,
    ];
    $result = Uc108EnrollmentReadCoordinator::inspect($connection, $command, 0);
    if (($result['decision'] ?? null) !== 'CANDIDATE_UNVERIFIED' ||
        ($result['phase'] ?? null) !== 'UNDER_LOCK' ||
        ($result['writeAllowed'] ?? null) !== false) {
        throw new RuntimeException('UC-108 controlled read flow unexpectedly unavailable');
    }
    echo json_encode([
        'probe' => 'UC108_CONTROLLED_READ_FLOW',
        'status' => 'READ_FLOW_VERIFIED',
        'writeAllowed' => false,
        'productionReady' => false,
        'mysqlTwoSessionContentionVerified' => false,
        'schemaUniquenessVerified' => false,
    ], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), "\n";
    $verified = true;
} catch (Throwable $error) {
    // Never print SQL diagnostics, synthetic identifier, DSN or credentials.
    fwrite(STDERR, "UC-108 controlled read flow not verified; inspect securely\n");
} finally {
    if ($db instanceof mysqli) {
        try { $db->close(); } catch (Throwable $ignored) {}
    }
}
if (!$verified) exit(3);
