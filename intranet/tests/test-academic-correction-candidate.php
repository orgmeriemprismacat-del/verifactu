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
echo "$checks checks PASS\n";
