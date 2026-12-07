<?php
declare(strict_types=1);

require_once __DIR__ . '/../app/inc/PublicCourseEditionLimit.php';

function expect(bool $condition, string $case): void
{
    if (!$condition) {
        throw new RuntimeException('FAIL: ' . $case);
    }
}

foreach (['1' => 1, '3' => 3, '003' => 3, '10' => 10, ' 5 ' => 5] as $raw => $expected) {
    expect(PublicCourseEditionLimit::parse((string) $raw) === $expected, 'valid ' . $raw);
}
expect(PublicCourseEditionLimit::parse(3) === 3, 'integer value');

foreach ([null, '', '0', '000', '-1', '2.5', 'abc', '1e2', true, 3.5, [], '999999999999999999999999999'] as $bad) {
    try {
        PublicCourseEditionLimit::parse($bad);
        throw new RuntimeException('Invalid LIMIT accepted: ' . gettype($bad));
    } catch (RuntimeException $exception) {
        expect($exception->getCode() === 714
            && $exception->getMessage() === 'WEB_COURSE_EDITION_LIMIT_INVALID',
            'invalid LIMIT must fail closed');
    }
}

// No DB required: protect the exact legacy statement's bind contract.
$course = (string) file_get_contents(__DIR__ . '/../app/Curs.php');
$methodPos = strpos($course, 'public function __teEdicionsReconegudes()');
expect($methodPos !== false, 'edition recognition method exists');
$method = substr($course, $methodPos);
expect(str_contains($method, 'ORDER BY ANY, MES LIMIT ?'), 'prepared LIMIT retained');
expect(str_contains($method, 'PublicCourseEditionLimit::parse($limitEd)'), 'legacy source validated');
expect(str_contains($method, '$stmtEdRec->bind_param("sdi", $codiCurs, $diesObets, $editionLimit)'),
    'LIMIT uses integer binding, not float');
expect(!str_contains($method, '$stmtEdRec->bind_param("sdd"'), 'old float binding removed');

echo "PublicCourseEditionLimit: OK\n";
