<?php
declare(strict_types=1);

/** Real common UC074 producer -> approved UC075/076 writer -> immutable recovery.
 * Uses the existing SQLite in-memory fixture; MySQL locks/host/AEAT not qualified.
 */
require __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/Support/Fixtures.php';
require_once __DIR__ . '/Support/SubsanationDatabase.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\{FiscalCorrectionCaseRuntime, FiscalCorrectionCaseExecutor, InternalFiscalCorrectionScopeResolver};
use Prisma\Sif\Tests\Support\SubsanationDatabase;

if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
    fwrite(STDERR, "NO EXECUTAT: PDO SQLite is required for the local in-memory model.\n");
    exit(2);
}
require_once __DIR__ . '/Support/CommonRecordCaseFixture.php';
$tests = [];
foreach (['ANULACIO' => 'UC-075', 'SUBSANACIO' => 'UC-076'] as $type => $uc) {
    foreach (['ACCEPTED', 'REJECTED', 'PENDING'] as $state) {
        $manualReview = $type === 'SUBSANACIO' && $state === 'PENDING';
        $label = $manualReview ? "$uc PENDING keeps durable manual review without a new fiscal record"
            : "$uc $state real common case creates one approved record and recovers it";
        $tests[$label] = static function () use ($type, $uc, $state, $manualReview): void {
            $f = commonRecordFixture($state);
            $proposed = $f->core->handle($f->actor, commonRecordRequest($f, $type));
            if ($manualReview) {
                // Main UC031 deliberately rejects a subsanation before the
                // initial record has a known terminal outcome. Preserve that
                // shared contract instead of restoring the retired PENDING/0 path.
                commonRecordAssert($proposed['state'] === 'REVIEW_REQUIRED'
                    && $proposed['proposal']['decision'] === 'REVIEW_REQUIRED'
                    && $proposed['proposal']['available'] === false
                    && $proposed['capabilities']['confirm'] === false, 'Pending source cannot authorize subsanation');
                commonRecordReject(static fn () => commonRecordConfirm($f, $proposed), 409);
                $status = $f->core->handle($f->actor, ['action' => 'case_status', 'case_uuid' => $proposed['case_uuid']]);
                commonRecordAssert($status['state'] === 'REVIEW_REQUIRED'
                    && $f->db->countRows('factura_registres') === 1 && $f->db->countRows('fiscal_queue') === 1,
                    'Readback preserves manual review without a second fiscal record or queue item');
                commonRecordAssert((int) $f->db->query("SELECT COUNT(*) FROM sif_audit_event
                    WHERE ACTION = 'FISCAL_CORRECTION_CASE_REVIEW_REQUIRED'")->fetchColumn() === 1
                    && (int) $f->db->query("SELECT COUNT(*) FROM sif_audit_event
                    WHERE ACTION = 'FISCAL_CORRECTION_CLASSIFIED'")->fetchColumn() === 0,
                    'One durable review event and no human fiscal approval');
                return;
            }
            commonRecordAssert($proposed['state'] === 'PROPOSED', 'Executable canonical proposal');
            commonRecordAssert($f->db->countRows('factura_registres') === 1 && $f->db->countRows('fiscal_queue') === 1,
                'Proposal creates neither a fiscal record nor a queue item');
            $result = commonRecordConfirm($f, $proposed);
            commonRecordAssert($result['state'] === 'COMPLETED' && $result['result']['executor_uc'] === $uc,
                'Common confirmed case reaches its real canonical writer');
            commonRecordAssert($result['result']['fiscal_order'] === 2 && !$result['result']['idempotency_reused'], 'One new record');
            $row = $f->db->query('SELECT * FROM factura_registres WHERE FISCAL_ORDER = 2')->fetch(PDO::FETCH_ASSOC);
            $payload = json_decode($row['PAYLOAD_JSON'], true, 64, JSON_THROW_ON_ERROR);
            $approval = $f->db->query("SELECT * FROM sif_audit_event WHERE ACTION = 'FISCAL_CORRECTION_CLASSIFIED'")->fetchAll(PDO::FETCH_ASSOC);
            commonRecordAssert(count($approval) === 1 && $approval[0]['UUID_EVENT'] === $payload['uc074_classification_event_uuid']
                && $result['result']['decision_event_uuid'] === $approval[0]['UUID_EVENT'], 'Case approval UUID is frozen in the fiscal record');
            $executionAction = $type === 'ANULACIO' ? 'FISCAL_RECORD_EXECUTED' : 'FISCAL_SUBSANATION_EXECUTED';
            $audit = $f->db->prepare('SELECT * FROM sif_audit_event WHERE ACTION = ?');
            $audit->execute([$executionAction]); $execution = $audit->fetchAll(PDO::FETCH_ASSOC);
            commonRecordAssert(count($execution) === 1 && $execution[0]['ACTOR_ID'] === $f->actor['actor_id']
                && $execution[0]['CAUSATION_ID'] === $approval[0]['UUID_EVENT'], 'Real executor is audited once against the approval');
            $queue = $f->db->query("SELECT * FROM fiscal_queue WHERE ID > 1")->fetch(PDO::FETCH_ASSOC);
            commonRecordAssert($queue['PAYLOAD_JSON'] === $row['PAYLOAD_JSON'], 'Immutable registration and queue agree exactly');
            $count = $f->db->countRows('sif_audit_event');
            $f->actor['request_id'] = '10000000-0000-4000-8000-000000000002';
            commonRecordConfirm($f, $proposed);
            $status = $f->core->handle($f->actor, ['action' => 'case_status', 'case_uuid' => $proposed['case_uuid']]);
            commonRecordAssert($status['state'] === 'COMPLETED' && $f->db->countRows('factura_registres') === 2
                && $f->db->countRows('fiscal_queue') === 2 && $f->db->countRows('sif_audit_event') === $count,
                'Confirmed replay/status adds no fiscal result, queue item or audit');
            commonRecordAssert($type === 'ANULACIO' || $f->db->countRows('factura_registre_control') === 1,
                'Subsanation uses the existing control record repository');
        };
    }
}
$tests['common case recovers a rejected cancellation from the exact earlier immutable ALTA'] = static function (): void {
    $f = commonRecordFixture(); $first = $f->core->handle($f->actor, commonRecordRequest($f));
    commonRecordConfirm($f, $first);
    $origin = json_decode($f->db->query('SELECT PAYLOAD_JSON FROM factura_registres WHERE FISCAL_ORDER = 1')->fetchColumn(), true);
    // Project the canonical REJECTED/DEAD_LETTER state for the origin/recovery
    // boundary. Full anchored attempts and transport are covered by the
    // UC030/031 composition runner; no remote call occurs in this case.
    $f->db->exec("UPDATE factura_registres SET ESTAT_AEAT = 'REJECTED' WHERE FISCAL_ORDER = 2");
    $f->db->exec("UPDATE fiscal_queue SET STATUS = 'DEAD_LETTER', ATTEMPTS = 1 WHERE ID = 2");
    $f->db->exec("UPDATE factura SET ESTAT_AEAT = 'REJECTED'");
    $request = commonRecordRequest($f); $request['operation_request_id'] = '20000000-0000-4000-8000-000000000002';
    $p = $f->core->handle($f->actor, $request);
    commonRecordAssert($p['state'] === 'PROPOSED' && $p['proposal']['display']['mode'] === 'RECHAZO_PREVIO',
        'Rejected cancellation produces its explicit recovery mode');
    $r = commonRecordConfirm($f, $p);
    $row = $f->db->query('SELECT PAYLOAD_JSON FROM factura_registres WHERE FISCAL_ORDER = 3')->fetchColumn();
    $payload = json_decode($row, true, 64, JSON_THROW_ON_ERROR);
    commonRecordAssert($r['state'] === 'COMPLETED' && $r['result']['fiscal_order'] === 3
        && $payload['aeat_original'] === $origin['aeat'] && $payload['previous_record']['fiscal_order'] === 2,
        'Recovery retains the rejected predecessor and exact earlier ALTA');
    commonRecordAssert($f->db->countRows('factura_registres') === 3 && $f->db->countRows('fiscal_queue') === 3,
        'One recovery record and queue item');
};
$tests['record role, type, reason and both independent gates remain mandatory'] = static function (): void {
    foreach (['approval_enabled', 'execution_enabled', 'approval_roles', 'execution_roles', 'allowed_record_types', 'anulacio_reason_codes'] as $key) {
        $f = commonRecordFixture(); $p = $f->core->handle($f->actor, commonRecordRequest($f));
        $config = $f->config; $config['fiscal_record_correction'][$key] = str_ends_with($key, '_enabled') ? false : ['OTHER'];
        $f->core = FiscalCorrectionCaseRuntime::make($f->db, $config);
        commonRecordReject(static fn () => commonRecordConfirm($f, $p), 403);
        commonRecordAssert($f->db->countRows('factura_registres') === 1 && $f->db->countRows('fiscal_queue') === 1,
            'Disabled or unauthorized execution leaves fiscal data untouched');
    }
};
$tests['source drift after common proposal cannot create an approval or fiscal write'] = static function (): void {
    $f = commonRecordFixture(); $p = $f->core->handle($f->actor, commonRecordRequest($f));
    $f->db->exec("UPDATE factura SET TOTAL = '999.00'");
    commonRecordReject(static fn () => commonRecordConfirm($f, $p), 409);
    commonRecordAssert($f->db->countRows('factura_registres') === 1
        && $f->db->query("SELECT COUNT(*) FROM sif_audit_event WHERE ACTION = 'FISCAL_CORRECTION_CLASSIFIED'")->fetchColumn() === 0,
        'No new human approval or record on stale source');
};
$tests['lost fiscal COMMIT acknowledgement recovers immutable result without a second write'] = static function (): void {
    $f = commonRecordFixture(); $p = $f->core->handle($f->actor, commonRecordRequest($f));
    // One approval commit precedes the fiscal writer commit. The SQLite fixture
    // commits the latter but returns false to model a lost acknowledgement.
    $f->db->failCommitAt = $f->db->commits + 2; $f->db->durableOnFailure = true;
    $r = commonRecordConfirm($f, $p);
    commonRecordAssert($r['state'] === 'COMPLETED' && $r['result']['idempotency_reused'] === true,
        'The common case reconciles the first committed result');
    commonRecordAssert($f->db->countRows('factura_registres') === 2 && $f->db->countRows('fiscal_queue') === 2,
        'No duplicate after lost COMMIT acknowledgement');
};
$tests['read-only executor recovery survives policy drift and rejects a forged mutable queue'] = static function (): void {
    $f = commonRecordFixture(); $p = $f->core->handle($f->actor, commonRecordRequest($f));
    commonRecordConfirm($f, $p);
    $row = $f->db->prepare("SELECT CHANGESET_JSON FROM sif_audit_event WHERE RESOURCE_TYPE = 'FISCAL_CORRECTION_CASE' AND RESOURCE_ID = ? ORDER BY ID DESC LIMIT 1");
    $row->execute([$p['case_uuid']]); $case = json_decode($row->fetchColumn(), true, 64, JSON_THROW_ON_ERROR)['case'];
    $changed = $f->config; $changed['fiscal_correction']['policy_version'] = 'SYNTHETIC-NEWER-POLICY';
    $executor = new FiscalCorrectionCaseExecutor($f->db, $changed);
    $before = $f->db->countRows('sif_audit_event');
    $r = $executor->reconcile($f->actor, $case);
    commonRecordAssert($r['idempotency_reused'] && $f->db->countRows('sif_audit_event') === $before, 'Recovery is read only after policy drift');
    $row = $f->db->query('SELECT ID, PAYLOAD_JSON FROM fiscal_queue WHERE ID > 1')->fetch(PDO::FETCH_ASSOC);
    $payload = json_decode($row['PAYLOAD_JSON'], true, 64, JSON_THROW_ON_ERROR); $payload['reason'] = 'FORGED';
    $f->db->prepare('UPDATE fiscal_queue SET PAYLOAD_JSON = ? WHERE ID = ?')->execute([json_encode($payload, JSON_THROW_ON_ERROR), $row['ID']]);
    commonRecordReject(static fn () => $executor->reconcile($f->actor, $case), 409);
};
foreach (['missing', 'actor', 'request', 'environment', 'record_order', 'queue_key', 'approval'] as $drift) {
    $tests['common recovery refuses ' . $drift . ' execution audit evidence without another writer'] = static function () use ($drift): void {
        $f = commonRecordFixture(); $p = $f->core->handle($f->actor, commonRecordRequest($f));
        commonRecordConfirm($f, $p);
        $row = $f->db->prepare("SELECT CHANGESET_JSON FROM sif_audit_event WHERE RESOURCE_TYPE = 'FISCAL_CORRECTION_CASE' AND RESOURCE_ID = ? ORDER BY ID DESC LIMIT 1");
        $row->execute([$p['case_uuid']]); $case = json_decode($row->fetchColumn(), true, 64, JSON_THROW_ON_ERROR)['case'];
        if ($drift === 'missing') $f->db->exec("DELETE FROM sif_audit_event WHERE ACTION = 'FISCAL_RECORD_EXECUTED'");
        elseif (in_array($drift, ['actor', 'request', 'environment'], true)) {
            $column = ['actor' => 'ACTOR_ID', 'request' => 'REQUEST_ID', 'environment' => 'SOURCE_ENVIRONMENT'][$drift];
            $f->db->exec("UPDATE sif_audit_event SET $column = 'OTHER' WHERE ACTION = 'FISCAL_RECORD_EXECUTED'");
        } else {
            $row = $f->db->query("SELECT ID, CHANGESET_JSON FROM sif_audit_event WHERE ACTION = 'FISCAL_RECORD_EXECUTED'")->fetch(PDO::FETCH_ASSOC);
            $data = json_decode($row['CHANGESET_JSON'], true, 64, JSON_THROW_ON_ERROR);
            if ($drift === 'record_order') $data['fiscal_order'] = 999;
            elseif ($drift === 'queue_key') $data['queue_idempotency_key'] = 'AEAT|OTHER';
            else $data['classification_event_uuid'] = '90000000-0000-4000-8000-000000000099';
            $f->db->prepare('UPDATE sif_audit_event SET CHANGESET_JSON = ? WHERE ID = ?')->execute([json_encode($data, JSON_THROW_ON_ERROR), $row['ID']]);
        }
        $before = [$f->db->countRows('factura_registres'), $f->db->countRows('fiscal_queue'), $f->db->countRows('sif_audit_event')];
        commonRecordReject(static fn () => (new FiscalCorrectionCaseExecutor($f->db, $f->config))->execute($f->actor, $case),
            $drift === 'missing' ? 503 : 409);
        commonRecordAssert($before === [$f->db->countRows('factura_registres'), $f->db->countRows('fiscal_queue'), $f->db->countRows('sif_audit_event')],
            'Corrupt execution evidence cannot run another fiscal writer or append approval/audit');
    };
}
$pass = 0; $fail = 0;
foreach ($tests as $name => $test) {
    try { $test(); ++$pass; echo "[PASS] $name\n"; }
    catch (Throwable $e) { ++$fail; echo "[FAIL] $name: {$e->getMessage()}\n"; }
}
echo "UC075 common approved pipeline: $pass PASS / $fail FAIL\n";
echo "NO EXECUTAT: MySQL locking/concurrency/durability, real hosting/session/HMAC, AEAT transport or activation.\n";
exit($fail === 0 ? 0 : 1);
