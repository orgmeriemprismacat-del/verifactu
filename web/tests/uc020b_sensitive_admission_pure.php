<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(1);
}
require_once __DIR__ . '/../app/inc/UC020bSensitiveDiscountAdmission.php';

$cases = [
    'empty'=>['',422], 'missing'=>[null,422], 'array'=>[[5],422],
    'malformed'=>['5xyz',422], 'zero-padded'=>['05',422],
    'decimal'=>['5.0',422], 'scientific'=>['5e0',422], 'negative'=>[-5,422],
    'zero-int'=>[0,null], 'zero-string'=>['0',null],
    'AP'=>['1',null], 'CJ'=>['2',null], 'type3'=>['3',null],
    'USOC'=>['4',null], 'type5'=>['5',503], 'type6'=>['6',503],
    'type7'=>['7',503], 'type8'=>['8',503],
    'type15'=>['15',null], 'type99'=>['99',null],
];
$failed = 0;
foreach ($cases as $label => [$input,$expected]) {
    $result = UC020bSensitiveDiscountAdmission::rejectionStatus($input);
    if ($result !== $expected) {
        ++$failed;
        fwrite(STDERR, '[FAIL] ' . $label . PHP_EOL);
    } else {
        echo '[PASS] ', $label, PHP_EOL;
    }
}
// Full checkout only: prove both guards are located before side effects.
$writer = @file_get_contents(__DIR__ . '/../public/ajax/enviarInscripcio.php');
if ($writer === false) {
    echo '[SKIP] HTTP writer unavailable in isolated sandbox', PHP_EOL;
} else {
    $first = strpos($writer, 'UC020bSensitiveDiscountAdmission::rejectionStatus($submittedDiscountType)');
    $parser = strpos($writer, 'CourseRegistrationDevActivation::parseSubmittedDiscountType(');
    $connect = strpos($writer, '$connexio = new ConnexioBBDDSTMT()');
    $second = strpos($writer, 'UC020bSensitiveDiscountAdmission::rejectionStatus($tipusDescompte)');
    $idpag = strpos($writer, '$connexio->reserveIdPag()');
    $smtp = strpos($writer, '$mailCopiaInsc = new MailSMTPComvive');
    $secondClose = strpos($writer, "\n\t\t}", $second);
    $secondBlock = $second !== false && $secondClose !== false
        ? substr($writer, $second, $secondClose - $second) : '';
    $mutexReleased = str_contains($secondBlock, '$uc107Scope->release();');

    if ($first === false || $second === false || $connect === false || $parser === false
        || $idpag === false || $smtp === false || !$mutexReleased
        || !($parser < $first && $first < $connect && $second < $idpag && $second < $smtp)) {
        ++$failed;
        fwrite(STDERR, '[FAIL] writer guards not before DB/IDPAG reserve/SMTP' . PHP_EOL);
    } else {
        echo '[PASS] normalized type guarded before DB; postprice mutex released before IDPAG/SMTP', PHP_EOL;
    }
}
echo 'UC-020b admission: ', count($cases), ' cases, ', $failed, ' failures', PHP_EOL;
exit($failed === 0 ? 0 : 1);
