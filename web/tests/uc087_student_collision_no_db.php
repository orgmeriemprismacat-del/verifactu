<?php
declare(strict_types=1);
// UC-087 typed academic ID collisions; pure checks, never database calls.
require_once dirname(__DIR__) . '/app/inc/Uc107MysqliEnrollmentMutexStore.php';
$student = ['type'=>'PASSAPORT','country'=>'FR','number'=>'AA1234567'];
$checks=0;
$pass = static function (bool $condition, string $label) use (&$checks): void {
    if (!$condition) throw new RuntimeException('FAIL ' . $label);
    ++$checks; echo 'PASS ' . $label . PHP_EOL;
};
Uc107MysqliEnrollmentMutexStore::assertDocumentCompatible($student,'PASSAPORT','FR');
$pass(true,'same classified academic document uses ordinary UC107 duplicate rule');
Uc107MysqliEnrollmentMutexStore::assertDocumentCompatible($student,null,null);
$pass(true,'legacy NULL fields remain an ordinary duplicate; no manual review');
foreach ([['PASSAPORT','DE'],['DOC_ID_ESTRANGER','FR'],
          ['DNI','ES'],['PASSAPORT',null],[null,'FR'],[false,'FR']] as $i=>$parts) {
    try {
        Uc107MysqliEnrollmentMutexStore::assertDocumentCompatible(
            $student,$parts[0],$parts[1]
        );
        throw new RuntimeException('FAIL UC087 collision not detected');
    } catch (RuntimeException $e) {
        $pass($e->getMessage() === 'UC087_ACADEMIC_DOCUMENT_IDENTITY_COLLISION',
            'different or malformed classification rejected '.$i);
    }
}
echo "UC087 academic collision pure contract: {$checks} PASS; PHP/DB integration not executed.\n";
