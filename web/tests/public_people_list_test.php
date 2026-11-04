<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/app/inc/PublicPeopleListPage.php';
function pAssert(bool $condition, string $message): void {
    if (!$condition) { fwrite(STDERR, "FAIL $message\n"); exit(1); }
}
function pReject(callable $fn): void {
    try { $fn(); pAssert(false, 'invalid row accepted'); }
    catch (RuntimeException $e) { pAssert(
        in_array($e->getMessage(), ['WEB_PEOPLE_LIST_INVALID','WEB_PEOPLE_LIST_INVALID_ROW'], true),
        'typed invalid-list rejection'
    ); }
}
$people = [['Laia <X>', 'Gómez & Roca'], ['Marta', 'Pons']];
foreach (['docents','autors'] as $kind) {
    $html = PublicPeopleListPage::renderList($kind, $people);
    pAssert(str_contains($html, 'Laia &lt;X&gt; Gómez &amp; Roca'), 'escaped names');
    pAssert(!str_contains($html, '<script') && !str_contains($html, '<form'), 'no scripts/forms');
    pAssert(!str_contains($html, 'https://') && !str_contains($html, 'mailto:'), 'no third-party/PII links');
    pAssert(!str_contains($html, 'DNI') && !str_contains($html, 'IBAN'), 'no identifiers');
    pAssert(str_contains($html, '<h1>'), 'accessible heading');
}
pReject(static fn() => PublicPeopleListPage::renderList('docents', []));
pReject(static fn() => PublicPeopleListPage::renderList('autors', [['', 'Pons']]));
pReject(static fn() => PublicPeopleListPage::renderList('autors', [['Ana', '']]));
pReject(static fn() => PublicPeopleListPage::renderList('autors', [['Ana', str_repeat('A',251)]]));
pReject(static fn() => PublicPeopleListPage::renderList('desconegut', $people));
echo "Public people lists pure renderer PASS (no DB/network)\n";
