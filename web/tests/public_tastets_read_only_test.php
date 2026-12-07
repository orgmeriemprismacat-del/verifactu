<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/app/inc/PublicTastetsReadOnlyPage.php';
function ok(bool $v, string $msg): void {
    if (!$v) { fwrite(STDERR, "FAIL: $msg\n"); exit(1); }
}
function rejected(callable $f): void {
    try { $f(); } catch (RuntimeException $e) { return; }
    fwrite(STDERR, "FAIL: invalid input accepted\n"); exit(1);
}
$row=['Tastet <X> & Y','/tastets/tastet-digital'];
$html=PublicTastetsReadOnlyPage::renderList([$row]);
ok(str_contains($html,'Tastet &lt;X&gt; &amp; Y'), 'escaped title');
ok(str_contains($html,'/tastets/tastet-digital'), 'local url');
ok(!str_contains($html, '<script>') && !str_contains($html, '<form'), 'no untrusted inline script or form');
ok(str_contains($html, 'tastets-images.js'), 'fallback script on the same host');
ok(!str_contains($html,'https://'), 'no remote resources');
$detail=PublicTastetsReadOnlyPage::renderDetail($row);
ok(str_contains($detail,'Veure tots els tastets'), 'back link');
rejected(static fn()=>PublicTastetsReadOnlyPage::renderList([]));
rejected(static fn()=>PublicTastetsReadOnlyPage::renderList([$row,$row]));
rejected(static fn()=>PublicTastetsReadOnlyPage::renderDetail(['X','https://evil.example']));
rejected(static fn()=>PublicTastetsReadOnlyPage::renderDetail(['','/tastets/safe']));
echo "Tastets read-only pure renderer PASS (no DB/network)\n";
