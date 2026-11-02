<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/app/inc/PublicAuthorDetailPage.php';
function verifyAuthor(bool $ok, string $name): void {
    if (!$ok) { fwrite(STDERR, "FAIL: $name\n"); exit(1); }
}
function rejectAuthor(callable $fn): void {
    try { $fn(); } catch (RuntimeException $error) { return; }
    fwrite(STDERR, "FAIL: invalid author data accepted\n"); exit(1);
}
$html = PublicAuthorDetailPage::renderContent(['Anna <X>', 'Vidal & Pons']);
verifyAuthor(str_contains($html, 'Anna &lt;X&gt; Vidal &amp; Pons'), 'public name escaped');
verifyAuthor(!str_contains($html, 'DNI') && !str_contains($html,'mailto:'), 'no identifiers');
verifyAuthor(!str_contains($html, '<script') && !str_contains($html, '<form'), 'no script/form');
verifyAuthor(!str_contains($html, 'https://'), 'no external origin');
rejectAuthor(static fn()=>PublicAuthorDetailPage::renderContent(['','Vidal']));
rejectAuthor(static fn()=>PublicAuthorDetailPage::renderContent(['Anna','']));
rejectAuthor(static fn()=>PublicAuthorDetailPage::renderContent(['Anna','Vidal','extra']));
echo "Public author detail pure renderer PASS (no DB)\n";
