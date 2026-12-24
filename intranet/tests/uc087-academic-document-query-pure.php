<?php
declare(strict_types=1);

/**
 * Prepared native regression, NOT EXECUTED during UC087 validation deferral.
 * Run later: php intranet/tests/uc087-academic-document-query-pure.php
 * No connection, environment configuration or personal data is required.
 */
require_once dirname(__DIR__) . '/UC116DiscountSummaryReader.php';

$passed = 0;
$check = static function (bool $ok, string $label) use (&$passed): void {
    if (!$ok) throw new RuntimeException($label);
    ++$passed;
};
foreach ([
    ['12345678z', '12345678Z'],
    ['X1234567L', 'X1234567L'],
    ['ABC', 'ABC'],
    ['ab.cd/12-34 56', 'AB.CD/12-34 56'],
    [str_repeat('A', 30), str_repeat('A', 30)],
    ['---123', '---123'], // Previously accepted historical punctuation.
    ['AB-12345678901234567890', 'AB-12345678901234567890'],
] as [$query, $expected]) {
    $check(UC116DiscountSummaryReader::documentQuery($query) === $expected,
        'Query canonicalizes case without dropping internal punctuation');
}
foreach ([
    '', 'AB', str_repeat('A', 31), '%123456', '_123456', "AB\n123",
    "AB\t123", "ABC\0DEF", 'ÀBC123', 'ABC\\DEF', "ABC' OR 1=1",
    [], 12345678, null,
] as $query) {
    try {
        UC116DiscountSummaryReader::documentQuery($query);
        throw new LogicException('Invalid document query accepted');
    } catch (RuntimeException $error) {
        $check($error->getMessage() === 'UC1120_DOCUMENT_QUERY_INVALID'
            && $error->getCode() === 422, 'Invalid query rejected before SQL');
    }
}
$reader = file_get_contents(dirname(__DIR__) . '/UC116DiscountSummaryReader.php');
$api = file_get_contents(dirname(__DIR__) . '/app/ajax/alumnes/uc116ResumDescompte.php');
$check(str_contains($reader, 'WHERE DNI=? ORDER BY ID DESC LIMIT 21'),
    'Lookup retains exact prepared and bounded DNI predicate');
$check(str_contains($api, 'UC116DiscountSummaryReader::documentQuery('),
    'HTTP adapter and direct reader share the input contract');
$check(str_contains($api, "LegacyInvoiceReadAuthorization::assertCanView(\$user, '/alumnes/mostrar-alumne/')")
    && str_contains($api, 'UC116DiscountSummaryAccess::assertCsrf('),
    'Permission and CSRF remain mandatory');
echo "UC087 academic document query: $passed PASS / 0 FAIL\n";
