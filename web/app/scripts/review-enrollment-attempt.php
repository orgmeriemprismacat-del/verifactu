<?php
declare(strict_types=1);
require_once __DIR__ . '/../PrismaWebLayout.php';


// Private operator tool. Never expose as an HTTP recovery/buyer lookup endpoint.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
if ($argc !== 2 || $argv[1] !== '--read-only') {
    fwrite(STDERR, "Use --read-only and provide the four academic fields as JSON on stdin.\n");
    exit(2);
}
require_once PrismaWebLayout::path('inc/WebDatabaseConfig.php');
require_once PrismaWebLayout::path('inc/Uc107EnrollmentMutex.php');

$db = null;
$exitCode = 0;
try {
    $raw = stream_get_contents(STDIN, 2049);
    if ($raw === false || strlen($raw) > 2048) throw new RuntimeException('INVALID_INPUT');
    $input = json_decode($raw, true, 4, JSON_THROW_ON_ERROR);
    if (!is_array($input)) throw new RuntimeException('INVALID_INPUT');
    $fields = array_keys($input); sort($fields);
    if ($fields !== ['any', 'curs', 'dni', 'mes']) throw new RuntimeException('INVALID_INPUT');
    $normalized = Uc107EnrollmentMutex::normalize($input);
    $cfg = WebDatabaseConfig::read();
    $db = new mysqli($cfg['host'], $cfg['user'], $cfg['password'], $cfg['name'], $cfg['port']);
    if ($db->connect_errno || !$db->set_charset('utf8mb4')) throw new RuntimeException('CONNECTION_FAILED');
    // A single read snapshot; no locks, writes, token generation or mail calls.
    if (!$db->begin_transaction(MYSQLI_TRANS_START_READ_ONLY)) throw new RuntimeException('READ_ONLY_FAILED');
    $key = Uc107EnrollmentMutex::lockName($normalized, $cfg['name']);
    $stmt = $db->prepare(
        'SELECT ATTEMPT_ID, STATE, ID_INSC, IDPAG, ERROR_KIND, CREATED_AT, UPDATED_AT
         FROM course_enrollment_attempt_journal WHERE ACADEMIC_LOCK_KEY=?
         ORDER BY CREATED_AT DESC, ATTEMPT_ID DESC LIMIT 20'
    );
    if (!$stmt || !$stmt->bind_param('s', $key) || !$stmt->execute()
        || !$stmt->bind_result($attempt, $state, $id, $idpag, $kind, $created, $updated)) {
        throw new RuntimeException('JOURNAL_READ_FAILED');
    }
    $attempts = [];
    while ($stmt->fetch()) {
        $attempts[] = ['attempt_id' => $attempt, 'state' => $state, 'enrollment_id' => $id,
            'idpag' => $idpag, 'error_kind' => $kind, 'created_at' => $created, 'updated_at' => $updated];
    }
    $stmt->close();
    $stmt = $db->prepare(
        "SELECT ID, IDPAG FROM inscripcions WHERE DNI=? AND CURS=? AND ANY=? AND MES=?
         AND \x60INSC CURS\x60 IN ('0','1') LIMIT 2"
    );
    $dni = (string) $input['dni']; $course = (string) $input['curs'];
    $year = $normalized['any']; $month = (string) $input['mes'];
    if (!$stmt || !$stmt->bind_param('ssis', $dni, $course, $year, $month) || !$stmt->execute()
        || !$stmt->bind_result($id, $idpag)) throw new RuntimeException('ENROLLMENT_READ_FAILED');
    $candidates = [];
    while ($stmt->fetch()) $candidates[] = ['enrollment_id' => $id, 'idpag' => $idpag];
    $stmt->close();
    $db->rollback();
    echo json_encode(['review_required' => true, 'may_retry' => false, 'payment_authorized' => false,
        'attempts' => $attempts, 'active_enrollments' => $candidates,
        'action' => count($candidates) === 1 ? 'REVIEW_ORIGINAL_ENROLLMENT' : 'RECONCILE_BEFORE_ANY_RETRY',
    ], JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT) . "\n";
} catch (Throwable $error) {
    // Deliberately do not print stdin, SQL, credentials or DB exception messages.
    fwrite(STDERR, "UC106_RECOVERY_REVIEW_UNAVAILABLE\n");
    $exitCode = 2;
} finally {
    if ($db instanceof mysqli) {
        try { $db->rollback(); } catch (Throwable $ignored) {}
        $db->close();
    }
}
exit($exitCode);
