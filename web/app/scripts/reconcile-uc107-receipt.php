<?php
declare(strict_types=1);
require_once __DIR__ . '/../PrismaWebLayout.php';

// CLI operator action; never called by a browser or enrollment failure handler.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once PrismaWebLayout::path('inc/WebDatabaseConfig.php');
require_once PrismaWebLayout::path('inc/Uc107MysqliEnrollmentMutexStore.php');
$options = getopt('', ['read-only', 'commit-abort', 'request-hash:', 'actor:', 'reason:']);
$commit = isset($options['commit-abort']);
$hash = $options['request-hash'] ?? '';
if (!is_string($hash) || preg_match('/^[a-f0-9]{64}$/D', $hash) !== 1
    || ($commit && isset($options['read-only'])) || (!$commit && !isset($options['read-only']))) {
    fwrite(STDERR, "Use --read-only OR --commit-abort, and --request-hash=<sha256>.\n"); exit(2);
}
$env = getenv('SIF_ENV');
$expectedSchema = ['development'=>'web_dev','preproduction'=>'web_pre'][$env ?: ''] ?? null;
if ($expectedSchema === null) { fwrite(STDERR, "REFUSED: only configured WEB DEV/PRE operator workflow.\n"); exit(2); }
$exitCode = 0;
$db = null; $store = null; $lock = null; $held = false; $tx = false;
try {
    $config = WebDatabaseConfig::read();
    if ($config['name'] !== $expectedSchema) throw new RuntimeException('UC107_OPERATOR_SCHEMA_MISMATCH');
    // Do not operate with a reusable pooled MySQL session: a lost
    // connection while holding GET_LOCK must never be returned to a pool.
    if (!is_string($config['host']) || trim($config['host']) === ''
        || str_starts_with($config['host'], 'p:')) {
        throw new RuntimeException('UC107_OPERATOR_PERSISTENT_CONNECTION_FORBIDDEN');
    }
    $db = new mysqli($config['host'], $config['user'], $config['password'], $config['name'], (int) $config['port']);
    if (!$db->set_charset('utf8mb4')) throw new RuntimeException('UC107_OPERATOR_CHARSET_FAILED');
    $engineResult = $db->query("SELECT COUNT(*) AS n FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('inscripcions','uc107_enrollment_receipt') AND ENGINE='InnoDB'");
    if (!$engineResult) throw new RuntimeException('UC107_OPERATOR_ENGINE_CHECK_FAILED');
    $engineRow = $engineResult->fetch_assoc(); $engineResult->free();
    if ((int)($engineRow['n'] ?? 0) !== 2) throw new RuntimeException('UC107_INNODB_REQUIRED');
    $stmt = $db->prepare('SELECT ACADEMIC_KEY FROM uc107_enrollment_receipt WHERE REQUEST_HASH=?');
    $stmt->bind_param('s', $hash); $stmt->execute(); $stmt->bind_result($lock);
    $found = $stmt->fetch(); $stmt->close();
    if (!$found || !is_string($lock) || preg_match('/^uc107:reg:[a-f0-9]{54}$/D', $lock) !== 1) {
        throw new RuntimeException('UC107_OPERATOR_ATTEMPT_NOT_FOUND');
    }
    $store = new Uc107MysqliEnrollmentMutexStore($db);
    if (!$store->acquire($lock, 0)) throw new RuntimeException('UC107_OPERATOR_ATTEMPT_BUSY');
    $held = true; $store->assertOwned($lock);
    if (!$db->begin_transaction()) throw new RuntimeException('UC107_OPERATOR_BEGIN_FAILED');
    $tx = true;
    // The request hash was read before GET_LOCK. Under the same MySQL
    // transaction and academic lock, revalidate that the locked row still
    // names the original key; never act on a differently scoped attempt.
    $stmt = $db->prepare('SELECT ACADEMIC_KEY,CHANNEL,PAYLOAD_HASH,STATUS,IDPAG,ID_INSC,(RETURN_TOKEN IS NULL) AS TOKEN_ABSENT,(RESOLUTION_JSON IS NULL) AS RESOLUTION_ABSENT FROM uc107_enrollment_receipt WHERE REQUEST_HASH=? FOR UPDATE');
    if (!$stmt || !$stmt->bind_param('s', $hash) || !$stmt->execute()
        || !$stmt->bind_result($lockedAcademic,$channel,$payloadHash,$status,$idpag,$id,$tokenAbsent,$resolutionAbsent)
        || !$stmt->fetch()) {
        throw new RuntimeException('UC107_OPERATOR_ATTEMPT_NOT_FOUND');
    }
    $stmt->close();
    if (!is_string($lockedAcademic) || !hash_equals($lock, $lockedAcademic)) {
        throw new RuntimeException('UC107_OPERATOR_LOCK_MISMATCH');
    }
    $count = 0;
    if ($idpag !== null) {
        $stmt = $db->prepare('SELECT COUNT(*) FROM inscripcions WHERE IDPAG=?');
        if (!$stmt || !$stmt->bind_param('i', $idpag) || !$stmt->execute()
            || !$stmt->bind_result($count) || $stmt->fetch() !== true || !is_numeric($count)) {
            throw new RuntimeException('UC107_OPERATOR_ENROLLMENT_CHECK_FAILED');
        }
        $stmt->close();
    }
    // Preserve the actual receipt lifecycle: STARTED has not reserved an
    // IDPAG; ID_RESERVED must have an exact positive, representable IDPAG.
    // A RETURN_TOKEN (even empty) is inconsistent with aborting. The CLI
    // receives only a boolean nullness flag, never the raw V2 bearer.
    $idpagValid = is_string($idpag) || is_int($idpag);
    $idpagValid = $idpagValid && preg_match('/^[1-9][0-9]*$/D', (string)$idpag) === 1
        && (string)(int)$idpag === (string)$idpag;
    $stateShapeValid = $status === 'STARTED' ? $idpag === null
        : ($status === 'ID_RESERVED' && $idpagValid);
    // Unknown channel or malformed source fingerprint is not a safe
    // candidate for an irreversible human reconciliation decision.
    $receiptShapeValid = in_array($channel, ['CURS','USOC','TALLER','PACK','GRUP'], true)
        && is_string($payloadHash)
        && preg_match('/^[a-f0-9]{64}$/D', $payloadHash) === 1;
    // PACK/GRUP participants belong to ONE product attempt and share IDPAG.
    // Retiring an individual member would leave the durable product batch
    // inconsistent. Their original product journal owns reconciliation.
    $individualChannel = in_array($channel, ['CURS','USOC','TALLER'], true);
    $eligible = $stateShapeValid && $receiptShapeValid && $individualChannel
        && $id === null && (int)$tokenAbsent === 1
        && (int)$resolutionAbsent === 1
        && (int)$count === 0;
    // A completed enrollment may have been recorded by another UC107
    // attempt under the SAME academic key but a different IDPAG. Checking
    // only this receipt's IDPAG is insufficient for an operator abort.
    // This is a conservative fail-closed candidate check; legacy rows
    // without UC107 receipts remain an explicit manual reconciliation gate.
    $stmt = $db->prepare(
        "SELECT EXISTS(
           SELECT 1 FROM uc107_enrollment_receipt r
           JOIN inscripcions i ON i.IDPAG=r.IDPAG
           WHERE r.ACADEMIC_KEY=? AND r.REQUEST_HASH<>?
             AND r.STATUS<>'RECONCILED_ABORTED'
             AND (i.`INSC CURS`='0' OR i.`INSC CURS`='1')
        )"
    );
    if (!$stmt || !$stmt->bind_param('ss', $lock, $hash) || !$stmt->execute()
        || !$stmt->bind_result($otherActive) || !$stmt->fetch()
        || !is_numeric($otherActive)) {
        throw new RuntimeException('UC107_OPERATOR_ACADEMIC_CHECK_FAILED');
    }
    $stmt->close();

    // A sibling non-retired UC107 attempt is evidence of an unresolved or
    // committed activity even when its IDPAG has NO inscripcions row yet.
    // That case escaped the previous JOIN-based active-enrollment query.
    // Lock the matching rows with the original academic GET_LOCK still held.
    $stmt = $db->prepare(
        "SELECT 1 FROM uc107_enrollment_receipt
         WHERE ACADEMIC_KEY=? AND REQUEST_HASH<>?
           AND STATUS<>'RECONCILED_ABORTED'
         LIMIT 1 FOR UPDATE"
    );
    if (!$stmt || !$stmt->bind_param('ss', $lock, $hash) || !$stmt->execute()
        || !$stmt->bind_result($siblingFlag)) {
        throw new RuntimeException('UC107_OPERATOR_SIBLING_CHECK_FAILED');
    }
    $siblingFetched = $stmt->fetch();
    $stmt->close();
    if ($siblingFetched === false) {
        throw new RuntimeException('UC107_OPERATOR_SIBLING_CHECK_FAILED');
    }
    $otherReceiptPresent = $siblingFetched === true;

    // UC106 writes an independent attempt journal on a fresh WEB connection.
    // A UC107 receipt alone cannot prove that the UC106 attempt has no
    // reserved payment, persisted active enrollment or operator incident.
    // Check only individuals: PACK/GRUP have product-owned journals and
    // cannot be retired by this single-receipt CLI in any case.
    $uc106Evidence = false;
    if ($individualChannel) {
        $stmt = $db->prepare(
            "SELECT ENGINE FROM information_schema.TABLES
             WHERE TABLE_SCHEMA=DATABASE()
               AND TABLE_NAME='course_enrollment_attempt_journal'"
        );
        if (!$stmt || !$stmt->execute() || !$stmt->bind_result($uc106Engine)
            || !$stmt->fetch() || strcasecmp((string)$uc106Engine, 'InnoDB') !== 0) {
            throw new RuntimeException('UC107_OPERATOR_UC106_JOURNAL_REQUIRED');
        }
        $stmt->close();
        // Historic PERSISTED journals for D/M withdrawals must not
        // automatically veto a legitimate new academic re-entry.
        // But ANY UC106 STARTED is an unresolved durable attempt, even if
        // the UC107 receipt was still STARTED with IDPAG NULL when the
        // UC106 journal independently reserved an IDPAG. In that crash
        // window the previous exact-IDPAG comparison was always NULL.
        // REVIEW_REQUIRED is also unresolved, irrespective of IDPAG.
        $stmt = $db->prepare(
            "SELECT EXISTS(
               SELECT 1 FROM course_enrollment_attempt_journal j
               LEFT JOIN inscripcions i ON i.ID=j.ID_INSC
               WHERE j.ACADEMIC_LOCK_KEY=?
                 AND (j.STATE IN ('STARTED','REVIEW_REQUIRED')
                      OR (j.IDPAG IS NOT NULL AND j.IDPAG=?)
                      OR (i.ID IS NOT NULL
                          AND (i.`INSC CURS`='0' OR i.`INSC CURS`='1')))
            )"
        );
        if (!$stmt || !$stmt->bind_param('ss', $lock, $idpag)
            || !$stmt->execute() || !$stmt->bind_result($uc106Observed)
            || !$stmt->fetch() || !is_numeric($uc106Observed)) {
            throw new RuntimeException('UC107_OPERATOR_UC106_JOURNAL_CHECK_FAILED');
        }
        $stmt->close();
        $uc106Evidence = (int)$uc106Observed !== 0;
    }
    $eligible = $eligible && (int)$otherActive === 0
        && !$otherReceiptPresent && !$uc106Evidence;
    if ($commit) {
        $actor = trim((string) ($options['actor'] ?? ''));
        $reason = trim((string) ($options['reason'] ?? ''));
        if (!$eligible || $actor === '' || $reason === '' || strlen($actor)>100 || strlen($reason)>2000
            || preg_match('/[\x00-\x1f\x7f]/', $actor.$reason)) {
            throw new RuntimeException('UC107_OPERATOR_ABORT_NOT_AUTHORIZED');
        }
        $resolution = json_encode(['actor'=>$actor,'reason'=>$reason,'action'=>'ABORT_WITHOUT_ENROLLMENT'], JSON_THROW_ON_ERROR);
        $stmt = $db->prepare("UPDATE uc107_enrollment_receipt SET STATUS='RECONCILED_ABORTED',RESOLUTION_JSON=?,UPDATED_AT=CURRENT_TIMESTAMP(6) " .
            "WHERE REQUEST_HASH=? AND ACADEMIC_KEY=? AND IDPAG <=> ? " .
            "AND STATUS IN ('STARTED','ID_RESERVED') AND ID_INSC IS NULL " .
            "AND RETURN_TOKEN IS NULL AND RESOLUTION_JSON IS NULL");
        // Bind NULL as NULL for STARTED; compare IDPAG null-safely to the
        // locked row to prevent retiring a different receipt incarnation.
        $stmt->bind_param('ssss',$resolution,$hash,$lock,$idpag);
        if (!$stmt->execute() || $stmt->affected_rows !== 1) throw new RuntimeException('UC107_OPERATOR_ABORT_CONFLICT');
        $stmt->close(); $store->assertOwned($lock);
        if (!$db->commit()) throw new RuntimeException('UC107_OPERATOR_COMMIT_UNCERTAIN');
        $tx = false;
    } else { $db->rollback(); $tx = false; }
    $store->release($lock); $held = false;
    echo json_encode(['read_only'=>!$commit,'status'=>$commit?'RECONCILED_ABORTED':$status,
        'enrollment_present'=>(int)$count>0 || (int)$otherActive>0,
        'other_academic_attempt_present'=>$otherReceiptPresent,
        'uc106_operational_evidence_present'=>$uc106Evidence,
        'uc106_journal_applicable'=>$individualChannel,
        'product_reconciliation_required'=>!$individualChannel,
        'eligible_for_operator_abort'=>$eligible], JSON_THROW_ON_ERROR)."\n";
} catch (Throwable $failure) {
    // SQL errors and connection credentials must never be printed.
    fwrite(STDERR,"UC107_OPERATOR_REVIEW_REQUIRED ".get_class($failure)."\n"); $exitCode = 2;
} finally {
    if ($tx && $db) { try { $db->rollback(); } catch(Throwable $ignored) {} }
    if ($held && $store && $lock) { try { $store->release($lock); } catch(Throwable $ignored) {} }
    if ($db) { try { $db->close(); } catch(Throwable $ignored) {} }
}

exit($exitCode);
