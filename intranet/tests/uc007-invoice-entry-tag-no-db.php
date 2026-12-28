<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') { http_response_code(404); return; }
require dirname(__DIR__) . '/app/Uc007InvoiceEntryPageTag.php';

$passed = 0;
$check = static function (bool $condition, string $name) use (&$passed): void {
    if (!$condition) throw new RuntimeException($name);
    ++$passed;
    echo '[PASS] ', $name, PHP_EOL;
};
putenv('SIF_UC080_DOCUMENT_ENABLED=0');
$check(Uc007InvoiceEntryPageTag::documentReadiness()==='DISABLED' && !Uc007InvoiceEntryPageTag::documentReady(), 'Disabled document read diagnostic');
$query = 'SIF_UC007_QUERY_ENABLED';
$page = 'SIF_UC001_INVOICE_PAGE_ENABLED';
$check(Uc007InvoiceEntryPageTag::render([]) === '', 'Missing flags render no entry');
foreach (['', '0', 'true', ' 1', 1, true] as $value) {
    $check(Uc007InvoiceEntryPageTag::render([$query => $value, $page => '1']) === '',
        'Query flag requires literal one: ' . var_export($value, true));
    $check(Uc007InvoiceEntryPageTag::render([$query => '1', $page => $value]) === '',
        'Page flag requires literal one: ' . var_export($value, true));
}
$html = Uc007InvoiceEntryPageTag::render([$query => '1', $page => '1']);
$check(str_contains($html, 'id="uc007-invoice-entry-form"'), 'Enabled entry renders the form');
$check(str_contains($html, 'data-uc007-max-id="' . PHP_INT_MAX . '"'), 'Browser receives exact host integer bound as text');
$check(str_contains($html, '/js/uc007-invoice-entry.js?v=20261028-1'), 'Canonical adapter is composed');
$check(preg_match('/<input[^>]*\bname=/', $html) !== 1, 'No-JavaScript submit does not put an identifier in the URL query');
$check(!str_contains($html, 'csrf') && !str_contains($html, 'SIF_INTERNAL'), 'Entry exposes no token or internal configuration');
$pageSource = file_get_contents(dirname(__DIR__) . '/app/pages/alumnes-mostrar-alumne.php');
$entryOffset = strpos($pageSource, 'name="prisma-uc007-query"');
$discountOffset = strpos($pageSource, '<?php if ($uc116DiscountSummaryAuthorized): ?>', $entryOffset ?: 0);
$check($entryOffset !== false && $discountOffset !== false && $entryOffset < $discountOffset,
    'Invoice entry does not inherit the discount access gate');
echo $passed, " passed, 0 failed (entry markup only; no session, database or HTTP)\n";
