<?php
declare(strict_types=1);

/**
 * UC087 compatibility with a specific UC116 dossier (synthetic rows only).
 * PREPARED; native PHP execution remains expressly deferred.
 * Run later: php sif/tests/run-uc087-uc116-document-format-no-db.php
 */
require_once dirname(__DIR__) . '/src/Exception/SifException.php';
require_once dirname(__DIR__) . '/src/Service/DiscountEvidenceEnrollmentPolicy.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\DiscountEvidenceEnrollmentPolicy;

$passed = 0;
$check = static function (bool $ok, string $label) use (&$passed): void {
    if (!$ok) throw new RuntimeException($label);
    ++$passed;
};
$base = [
    'ID'=>'17', 'IDPAG'=>'91', 'TIPUS_DESC'=>'5', 'VALID_DESC'=>'0',
    'DNI'=>'12345678Z', 'CURS'=>'COURSE', 'ANY'=>'2026', 'MES'=>'10',
    'INSC CURS'=>'0', 'TIPUS_INSC'=>'I', 'PAGAMENT'=>'0.00',
    'GENERAT'=>'0', 'FACTURA_RELACIONADA'=>null,
];
foreach ([
    '12345678Z', 'X1234567L', 'ABC', 'A.B', 'AB/CD', 'AB CD-12.34',
    str_repeat('A', 30), str_repeat('B', 31), str_repeat('C', 32),
    '---1234---', // Preserve values accepted by the historical format gate.
] as $document) {
    $row = array_replace($base, ['DNI'=>$document]);
    $actual = DiscountEvidenceEnrollmentPolicy::validate($row, 17, 91);
    $historicalNormalization = strtoupper((string) preg_replace('/[\s.\-]+/u', '', trim($document)));
    $check($actual['subject'] === 'legacy-dni-sha256:' . hash('sha256', $historicalNormalization),
        'Accepted document retains exact historical subject hash');
    $check($actual['enrollment_id'] === 17 && $actual['idpag'] === 91
        && $actual['discount_type'] === '5', 'Dossier stays bound to original enrollment and discount');
}
foreach ([
    ['DNI'=>'AB'], ['DNI'=>'AB/CD'.str_repeat('A', 26)], // 31 chars, not legacy alphanumeric.
    ['DNI'=>str_repeat('A', 33)], ['DNI'=>'AB_CD'], ['DNI'=>'AB%CD'],
    ['DNI'=>'ÀBC'], ['DNI'=>"ABC\0DEF"], ['DNI'=>'AB\\CD'],
    ['VALID_DESC'=>'1'], ['TIPUS_DESC'=>'0'], ['PAGAMENT'=>'0.01'],
    ['GENERAT'=>'1'], ['FACTURA_RELACIONADA'=>'17'], ['INSC CURS'=>'D'],
    ['TIPUS_INSC'=>'T'], ['ID'=>'18'], ['IDPAG'=>'92'],
] as $changes) {
    try {
        DiscountEvidenceEnrollmentPolicy::validate(array_replace($base, $changes), 17, 91);
        throw new LogicException('Invalid or charged documentary enrollment accepted');
    } catch (SifException $error) {
        $check($error->getCode() === 409, 'Documentary/economic guards still reject with conflict');
    }
}
echo "UC087/UC116 academic document format: $passed PASS / 0 FAIL\n";
