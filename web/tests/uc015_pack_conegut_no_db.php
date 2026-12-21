<?php
declare(strict_types=1);
require_once __DIR__ . '/../app/inc/PackEnrollmentConegut.php';

$valid = [
    "Me l'han recomanat",
    "L'he trobat en un cercador (Google, Bing...)",
    "L'he vist a les xarxes socials (Facebook, Instagram, Twitter...)",
    "L'he vist al web de PrisMa",
    "He rebut el butlletí electronic (Newsletter)",
    "He rebut el butlletí electrònic (Newsletter)",
    "Altres: Una companya",
    "Altres: Formació d'estiu",
];
foreach ($valid as $value) {
    if (PackEnrollmentConegut::validate($value) !== $value) {
        throw new RuntimeException('Valid label changed');
    }
}
$invalid = [
    null, [], 42, '', 'Tria una opció',
    'Com has conegut aquest curs? Tria una opció<span class="req ml-1">*</span>',
    'Tria una opció<span class="req ml-1">*</span>',
    "Altres (indica'ns com)", 'Altres: ', 'Altres: <b>HTML</b>',
    'invented option', '<script>alert(1)</script>',
];
foreach ($invalid as $value) {
    try {
        PackEnrollmentConegut::validate($value);
        throw new RuntimeException('Invalid value accepted');
    } catch (InvalidArgumentException $error) {
        if ($error->getCode() !== 422) throw $error;
    }
}
echo 'PACK CONEGUT: ' . (count($valid) + count($invalid)) . " PASS / 0 FAIL\n";
