<?php
declare(strict_types=1);
/** UC076 closure regressions against the shared UC075/076 implementation. SQLite only. */
require __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/Support/CommonRecordCaseFixture.php';
use Prisma\Sif\Service\FiscalCorrectionCaseRuntime;
$checks = 0;
function closureCheck(bool $ok, string $message): void {
    global $checks; commonRecordAssert($ok, $message); ++$checks; echo "PASS $message\n";
}
foreach (['ACCEPTED', 'REJECTED', 'PENDING'] as $state) {
    $f = commonRecordFixture($state);
    $p = $f->core->handle($f->actor, commonRecordRequest($f, 'SUBSANACIO'));
    $f->db->failCommitAt = $f->db->commits + 2;
    $f->db->durableOnFailure = true;
    $r = commonRecordConfirm($f, $p);
    closureCheck($r['state'] === 'COMPLETED', "$state UC076 recovers lost durable COMMIT acknowledgement");
    closureCheck($f->db->countRows('factura_registres') === 2 && $f->db->countRows('fiscal_queue') === 2,
        "$state recovery retains one subsanation and queue item");
    closureCheck((int) $f->db->query("SELECT COUNT(*) FROM sif_audit_event WHERE ACTION = 'FISCAL_SUBSANATION_EXECUTED'")->fetchColumn() === 1,
        "$state recovery retains one execution audit");
    commonRecordConfirm($f, $p);
    closureCheck($f->db->countRows('factura_registres') === 2, "$state explicit replay never issues again");
}
foreach (['approval_enabled', 'execution_enabled', 'approval_roles', 'execution_roles', 'allowed_record_types', 'subsanacio_reason_codes'] as $key) {
    $f = commonRecordFixture();
    $p = $f->core->handle($f->actor, commonRecordRequest($f, 'SUBSANACIO'));
    $config = $f->config;
    $config['fiscal_record_correction'][$key] = str_ends_with($key, '_enabled') ? false : ['OTHER'];
    $f->core = FiscalCorrectionCaseRuntime::make($f->db, $config);
    commonRecordReject(static fn () => commonRecordConfirm($f, $p), 403);
    closureCheck($f->db->countRows('factura_registres') === 1 && $f->db->countRows('fiscal_queue') === 1,
        "UC076 $key is mandatory before fiscal mutation");
}
$f = commonRecordFixture();
$p = $f->core->handle($f->actor, commonRecordRequest($f, 'SUBSANACIO'));
$f->db->exec("UPDATE factura SET TOTAL = '999.00'");
commonRecordReject(static fn () => commonRecordConfirm($f, $p), 409);
closureCheck($f->db->countRows('factura_registres') === 1
    && (int) $f->db->query("SELECT COUNT(*) FROM sif_audit_event WHERE ACTION = 'FISCAL_CORRECTION_CLASSIFIED'")->fetchColumn() === 0,
    'UC076 stale source creates neither approval nor registration');
echo json_encode(['checks' => $checks, 'failed' => 0, 'real_mysql' => false, 'deployed' => false]), "\n";
