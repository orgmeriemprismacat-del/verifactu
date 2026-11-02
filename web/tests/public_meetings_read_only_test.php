<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/app/inc/PublicMeetingsReadOnlyPage.php';
function verify(bool $ok, string $what): void {
    if (!$ok) { fwrite(STDERR, "FAIL: $what\n"); exit(1); }
}
function reject(callable $call): void {
    try { $call(); } catch (RuntimeException $error) { return; }
    fwrite(STDERR, "FAIL: invalid input accepted\n"); exit(1);
}
$row = ['Trobada <digital> & més','2026-11-12 18:00:00','/trobades-en-linia/trobada-digital'];
$html = PublicMeetingsReadOnlyPage::renderList([$row]);
verify(str_contains($html,'Trobada &lt;digital&gt; &amp; més'), 'escaped title');
verify(str_contains($html,'/trobades-en-linia/trobada-digital'), 'local link');
verify(!str_contains($html,'<script') && !str_contains($html,'<form'), 'no scripts/forms');
verify(!str_contains($html,'https://'), 'no external calls');
$detail = PublicMeetingsReadOnlyPage::renderDetail($row);
verify(str_contains($detail,'Totes les trobades'), 'back to index');
reject(static fn() => PublicMeetingsReadOnlyPage::renderList([]));
reject(static fn() => PublicMeetingsReadOnlyPage::renderList([$row, $row]));
reject(static fn() => PublicMeetingsReadOnlyPage::renderDetail(['A','2026-11-12 18:00:00','https://evil.example']));
reject(static fn() => PublicMeetingsReadOnlyPage::renderDetail(['A','bad-date','/trobades-en-linia/x1']));
echo "Public meetings pure renderer PASS (no DB)\n";
