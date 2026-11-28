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
check2024(str_starts_with($p['sql'], 'UPDATE inscripcions SET MOTIU_BAIXA = ? WHERE ID = ? AND BINARY CONVERT(DNI USING utf8mb4) = BINARY ?'));
check2024(str_contains($p['sql'], 'QUI_BAIXA') && str_contains($p['sql'], 'DATA_BAIXA'));
foreach (['0','1','D'] as $state) rejects2024(array_replace($old, ['state'=>$state]), 'text', 409);
rejects2024(array_replace($old, ['date'=>null]), 'text', 409);
rejects2024(array_replace($old, ['date'=>'2026-02-30 12:00:00']), 'text', 409);
rejects2024($old + ['CERTIFICAT'=>'fake'], 'text', 422);
foreach (['', '<script>', 'x // y', '[RECTIFICACIÓ]', "a\n b", '😀', str_repeat('a',2001)] as $note) rejects2024($old, $note, 422);
$p = IntranetAcademicCorrectionCandidate::plan(17, 'TEST123', array_replace($old, ['state'=>'X','reason'=>null,'who'=>null]), 'Text');
check2024($p['new'] === '[RECTIFICACIÓ] Text' && $p['params'][5] === null && $p['params'][6] === null);
putenv('INTRA_DEV_ACADEMIC_CORRECTION_AUDIT_KEY=' . str_repeat('a', 64)); // synthetic key, not runtime config
$operation = str_repeat('a', 32);
$q = IntranetAcademicCorrectionCandidate::pendingEvidenceQuery(17, 'TEST123', $operation);
check2024($q['types'] === 'ssis' && $q['params'] === ['TEST123', $operation, 17, hash_hmac('sha256', 'academic-correction:v1:17:TEST123', hex2bin(str_repeat('a', 64)))]);
check2024(substr_count($q['sql'], '?') === strlen($q['types']));
check2024(str_starts_with($q['sql'], 'SELECT CASE'));
check2024(!preg_match('/\b(UPDATE|DELETE|INSERT|REPLACE|ALTER|DROP)\b/i', $q['sql']));
check2024(str_contains($q['sql'], "a.outcome = 'PENDING'"));
check2024(str_contains($q['sql'], 'i.ID = a.enrollment_id AND BINARY CONVERT(i.DNI USING utf8mb4) = BINARY ?'));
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
putenv('INTRA_DEV_ACADEMIC_CORRECTION_ENABLED=1');
putenv('INTRA_DEV_ACADEMIC_CORRECTION_REVIEWERS=["reviewer-test"]');
check2024(IntranetAcademicCorrectionCandidate::canReview('reviewer-test'));
check2024(!IntranetAcademicCorrectionCandidate::canReview('Reviewer-test'));
foreach (['MATCH_NEW', 'MATCH_OLD'] as $label) {
    $p = IntranetAcademicCorrectionCandidate::reviewPlan(17, 'TEST123', $operation, 'reviewer-test', $label, 'CASE-2024-01');
    check2024($p['types'] === 'sssssis' && substr_count($p['sql'], '?') === strlen($p['types']));
    check2024($p['params'] === ['TEST123', 'reviewer-test', $label, 'CASE-2024-01', $operation, 17, $q['params'][3]]);
    check2024(str_starts_with($p['sql'], 'UPDATE intra_academic_correction_audit a'));
    check2024(str_contains($p['sql'], "a.outcome = 'REVIEWED'") && str_contains($p['sql'], "a.outcome = 'PENDING'"));
    check2024(str_contains($p['sql'], 'a.identity_mac = ?') && !str_contains($p['sql'], 'SET i.'));
    check2024(str_ends_with($p['sql'], $label === 'MATCH_NEW' ? 'BINARY a.new_reason)' : 'BINARY a.old_reason)'));
}
foreach ([['reviewer-test','DIVERGED','CASE-2024',422],['other','MATCH_NEW','CASE-2024',403],
    ['reviewer-test','MATCH_OLD','text with spaces',422]] as [$actor,$label,$reference,$status]) {
    try { IntranetAcademicCorrectionCandidate::reviewPlan(17,'TEST123',$operation,$actor,$label,$reference); }
    catch (RuntimeException $e) { check2024($e->getCode() === $status); continue; }
    check2024(false);
}
putenv('INTRA_DEV_ACADEMIC_CORRECTION_AUDIT_KEY');
try { IntranetAcademicCorrectionCandidate::pendingEvidenceQuery(17,'TEST123',$operation); check2024(false); }
catch (RuntimeException $e) { check2024($e->getCode() === 503); }
putenv('INTRA_DEV_ACADEMIC_CORRECTION_ENABLED');
putenv('INTRA_DEV_ACADEMIC_CORRECTION_REVIEWERS');
check2024(!IntranetAcademicCorrectionCandidate::canReview('reviewer-test'));
echo "$checks checks PASS\n";
