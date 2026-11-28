<?php
declare(strict_types=1);
require_once __DIR__ . '/../app/IntranetAcademicCorrectionCandidate.php';
$checks = 0;
function check2024(bool $ok): void {
    global $checks;
    if (!$ok) throw new RuntimeException('Failed case ' . ($checks + 1));
    ++$checks;
}
function rejects2024(array $snapshot, string $note, int $code): void {
    try {
        IntranetAcademicCorrectionCandidate::plan(17, 'TEST123', $snapshot, $note);
    } catch (RuntimeException $e) { check2024($e->getCode() === $code); return; }
    check2024(false);
}
$old = ['state' => 'C', 'date' => '2026-10-12 11:10:00', 'reason' => 'Canvi (Passa a 2026ABC) // historial', 'who' => 'actor-test'];
$p = IntranetAcademicCorrectionCandidate::plan(17, 'TEST123', $old, 'Correcció de text');
check2024($p['new'] === $old['reason'] . ' // [RECTIFICACIÓ] Correcció de text');
check2024($p['old'] === $old['reason']);
check2024($p['params'] === [$p['new'], 17, 'TEST123', 'C', $old['date'], $old['reason'], $old['who']]);
check2024(substr_count($p['sql'], '?') === strlen($p['types']));
check2024(str_starts_with($p['sql'], 'UPDATE inscripcions SET MOTIU_BAIXA = ? WHERE ID = ? AND DNI = ?'));
check2024(str_contains($p['sql'], 'QUI_BAIXA') && str_contains($p['sql'], 'DATA_BAIXA'));
foreach (['0','1','D'] as $state) rejects2024(array_replace($old, ['state'=>$state]), 'text', 409);
rejects2024(array_replace($old, ['date'=>null]), 'text', 409);
rejects2024(array_replace($old, ['date'=>'2026-02-30 12:00:00']), 'text', 409);
rejects2024($old + ['CERTIFICAT'=>'fake'], 'text', 422);
foreach (['', '<script>', 'x // y', '[RECTIFICACIÓ]', "a\n b", '😀', str_repeat('a',2001)] as $note) rejects2024($old, $note, 422);
$p = IntranetAcademicCorrectionCandidate::plan(17, 'TEST123', array_replace($old, ['state'=>'X','reason'=>null,'who'=>null]), 'Text');
check2024($p['new'] === '[RECTIFICACIÓ] Text' && $p['params'][5] === null && $p['params'][6] === null);
$operation = str_repeat('a', 32);
$q = IntranetAcademicCorrectionCandidate::pendingEvidenceQuery(17, 'TEST123', $operation);
check2024($q['types'] === 'ssi' && $q['params'] === ['TEST123', $operation, 17]);
check2024(substr_count($q['sql'], '?') === strlen($q['types']));
check2024(str_starts_with($q['sql'], 'SELECT CASE'));
check2024(!preg_match('/\b(UPDATE|DELETE|INSERT|REPLACE|ALTER|DROP)\b/i', $q['sql']));
check2024(str_contains($q['sql'], "a.outcome = 'PENDING'"));
check2024(str_contains($q['sql'], 'i.ID = a.enrollment_id AND i.DNI = ?'));
check2024(str_contains($q['sql'], 'a.operation_id = ? AND a.enrollment_id = ?'));
check2024(str_contains($q['sql'], 'i.DATA_BAIXA <=> a.expected_date'));
foreach (['MISSING_OR_IDENTITY_MISMATCH','CONTEXT_CHANGED','AMBIGUOUS_INTENT','MATCH_NEW','MATCH_OLD','DIVERGED'] as $label) {
    check2024(str_contains($q['sql'], "'" . $label . "'"));
}
foreach ([[0,'TEST123',$operation],[17,' ',$operation],[17,'TEST123','bad'],[17,'TEST123',str_repeat('A',32)],[17,"TEST'123",$operation]] as $args) {
    try { IntranetAcademicCorrectionCandidate::pendingEvidenceQuery(...$args); }
    catch (RuntimeException $e) { check2024($e->getCode() === 422); continue; }
    check2024(false);
}
echo "$checks checks PASS\n";
