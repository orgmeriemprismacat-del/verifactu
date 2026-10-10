<?php
/**
 * UC-108 optional, explicitly-authorized MySQL named-lock contention probe.
 * Uses only SELECT GET_LOCK/RELEASE_LOCK; never queries or writes student rows.
 * Must run with disposable or controlled MySQL read-only credentials, NOT prod.
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(2); }
if (getenv('UC108_LOCK_PROBE_ACK') !== 'CONTROLLED_MYSQL') {
    fwrite(STDERR, "Set UC108_LOCK_PROBE_ACK=CONTROLLED_MYSQL for a controlled test database\n");
    exit(2);
}
if (!class_exists('mysqli')) {
    fwrite(STDERR, "mysqli PHP extension required\n");
    exit(2);
}
require_once dirname(__DIR__) . '/Uc108StrictReadSession.php';
require_once dirname(__DIR__) . '/Uc108AtomicEnrollment.php';
$host = getenv('UC108_LOCK_HOST');
$user = getenv('UC108_LOCK_USER');
$pass = getenv('UC108_LOCK_PASS');
$name = getenv('UC108_LOCK_DB');
$port = getenv('UC108_LOCK_PORT') ?: '3306';
if (!is_string($host) || $host === '' || !is_string($user) || $user === '' ||
    !is_string($pass) || !is_string($name) || $name === '' ||
    !ctype_digit($port) || (int)$port < 1 || (int)$port > 65535) {
    fwrite(STDERR, "Controlled MySQL connection configuration incomplete\n");
    exit(2);
}
$a = null; $b = null; $one = null; $two = null; $failed = false;
$key = Uc108AtomicEnrollment::lockName('TEST-'.bin2hex(random_bytes(12)), 'Altres', 'UC108_SYNTHETIC');
try {
    $a = new mysqli($host, $user, $pass, $name, (int)$port);
    $b = new mysqli($host, $user, $pass, $name, (int)$port);
    if ($a->thread_id === $b->thread_id) throw new RuntimeException('Two independent MySQL sessions required');
    $one = new Uc108StrictReadSession($a);
    $two = new Uc108StrictReadSession($b);
    $one->reserveNamedLock($key, 0);
    echo "PASS first session acquired named lock\n";
    $blocked = false;
    try { $two->reserveNamedLock($key, 0); }
    catch (Uc108NamedLockAcquisitionException $e) {
        // Only GET_LOCK() = 0 proves expected contention. NULL and SQL errors
        // must fail the probe, not be misclassified as successful blocking.
        if ($e->reason !== 'CONTENDED') { throw $e; }
        $blocked = true;
    }
    if (!$blocked) throw new RuntimeException('Second session not blocked');
    echo "PASS competing session denied while lock is held\n";
    $one->releaseNamedLock($key);
    echo "PASS first session RELEASE_LOCK confirmed\n";
    $two->reserveNamedLock($key, 0);
    $two->releaseNamedLock($key);
    echo "PASS competing session acquired and released after unlock\n";
    echo "UC-108 controlled MySQL probe: 4/4 PASS\n";
} catch (Throwable $e) {
    // Don't echo connection details, SQL diagnostics, or secrets.
    fwrite(STDERR, "UC-108 controlled MySQL named-lock probe failed; review locally\n");
    $failed = true;
} finally {
    // Closing a MySQL connection releases its named locks, including any left
    // after a test failure. The probe does not mutate legacy tables.
    try { if ($a instanceof mysqli) $a->close(); } catch (Throwable $ignored) {}
    try { if ($b instanceof mysqli) $b->close(); } catch (Throwable $ignored) {}
}
if ($failed) exit(1);
