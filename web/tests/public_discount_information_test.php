<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/app/inc/PublicDiscountInformationPage.php';
function assertTrue(bool $ok, string $label): void {
    if (!$ok) { fwrite(STDERR, "FAIL: $label\n"); exit(1); }
}
foreach (['overview', 'usoc'] as $kind) {
    $html = PublicDiscountInformationPage::renderContent($kind);
    assertTrue(str_contains($html, 'Informació orientativa.'), 'price caveat');
    assertTrue(!str_contains($html, '<script') && !str_contains($html, '<form'), 'no active content');
    assertTrue(!str_contains($html, 'https://') && !str_contains($html, 'http://'), 'no remote resources');
    assertTrue(!str_contains($html, 'mailto:'), 'no external action');
    assertTrue(!str_contains($html, 'href="/descompte-amic"'), 'no broken friend route');
    assertTrue(!str_contains($html, 'href="/descompte-curs-grup"'), 'no broken group route');
    assertTrue(!str_contains($html, '20 %') && !str_contains($html, ' €'), 'no unverified prices');
    assertTrue(str_contains($html, '<h1>'), 'accessible heading');
}
try {
    PublicDiscountInformationPage::renderContent('wrong');
    assertTrue(false, 'invalid kind accepted');
} catch (InvalidArgumentException $error) {
    assertTrue($error->getMessage() === 'WEB_DISCOUNT_INFO_KIND_INVALID', 'invalid kind rejected');
}
echo "Discount informational pages pure renderer PASS (no DB)\n";
