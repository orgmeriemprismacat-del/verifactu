<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/app/inc/PublicJornadesReadOnlyPage.php';
function checkJornada(bool $ok, string $msg): void {
    if (!$ok) { fwrite(STDERR, "FAIL $msg\n"); exit(1); }
}
function rejectJornada(callable $f): void {
    try { $f(); } catch (RuntimeException $e) { return; }
    fwrite(STDERR, "FAIL: invalid input accepted\n"); exit(1);
}
$r=['Jornada <digital> & inclusiva','Jornades', '2027-03-15','2027-03-16','Girona','/jornades/jornada-digital'];
$l=PublicJornadesReadOnlyPage::renderList([$r]);
checkJornada(str_contains($l,'Jornada &lt;digital&gt; &amp; inclusiva'),'escape title');
checkJornada(str_contains($l,'/jornades/jornada-digital'),'local link');
checkJornada(!str_contains($l,'https://') && !str_contains($l,'<script'),'no external JS');
$d=PublicJornadesReadOnlyPage::renderDetail($r);
checkJornada(str_contains($d,'2027-03-16'),'end date');
checkJornada(str_contains($d,'Totes les jornades'),'return nav');
rejectJornada(static fn()=>PublicJornadesReadOnlyPage::renderList([]));
rejectJornada(static fn()=>PublicJornadesReadOnlyPage::renderList([$r,$r]));
rejectJornada(static fn()=>PublicJornadesReadOnlyPage::renderDetail(['X','','2027-02-30','2027-03-16','Girona','/jornades/x1']));
rejectJornada(static fn()=>PublicJornadesReadOnlyPage::renderDetail(['X','','2027-03-16','2027-03-15','Girona','/jornades/x1']));
rejectJornada(static fn()=>PublicJornadesReadOnlyPage::renderDetail(['X','','2027-03-15','2027-03-16','Girona','https://example.org']));
echo "Jornades read-only PHP renderer PASS (no DB)\n";
