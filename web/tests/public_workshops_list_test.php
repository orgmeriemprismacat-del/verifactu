<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/app/inc/PublicWorkshopsListPage.php';
function checkWorkshop(bool $ok, string $label): void {
    if (!$ok) { fwrite(STDERR, "FAIL: $label\n"); exit(1); }
}
function rejectWorkshop(callable $fn): void {
    try { $fn(); } catch (RuntimeException $e) { return; }
    fwrite(STDERR, "FAIL: invalid workshops data accepted\n"); exit(1);
}
$rows = [['Taller & pràctica', '/tallers/taller-primaria', '2027-02-14', 'Girona']];
$html = PublicWorkshopsListPage::renderContent($rows);
checkWorkshop(str_contains($html, 'Taller &amp; pràctica'), 'escaping');
checkWorkshop(str_contains($html, '/tallers/taller-primaria'), 'safe local URL');
checkWorkshop(str_contains($html, '<time datetime="2027-02-14">'), 'date');
checkWorkshop(!str_contains($html, '<script') && !str_contains($html, '<form'), 'no active content');
checkWorkshop(!str_contains($html, 'https://'), 'no external resources');
rejectWorkshop(static fn()=>PublicWorkshopsListPage::renderContent([]));
rejectWorkshop(static fn()=>PublicWorkshopsListPage::renderContent([['X','https://evil.example','2027-02-14','Girona']]));
rejectWorkshop(static fn()=>PublicWorkshopsListPage::renderContent([$rows[0],$rows[0]]));
rejectWorkshop(static fn()=>PublicWorkshopsListPage::renderContent([['X','/tallers/taller-1','bad-date','Girona']]));
echo "Workshops read-only pure renderer PASS (no DB/network)\n";
