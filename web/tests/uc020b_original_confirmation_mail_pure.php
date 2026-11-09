<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(1);
}
require dirname(__DIR__).'/app/inc/Uc020bDocumentReadyNotifier.php';
require dirname(__DIR__).'/app/inc/Uc020bPendingConfirmationSession.php';

$checks = 0;
$check = static function(bool $condition, string $label) use (&$checks): void {
    if (!$condition) throw new RuntimeException('UC020b notification regression: '.$label);
    ++$checks;
};
$row = ['ID'=>125316,'CURS'=>'NEURO','NOM'=>'Fictici','COGNOMS'=>'Prova',
    'CORREU'=>'no-real@example.test','TIPUS_DESC'=>8];
$student = Uc020bDocumentReadyNotifier::message($row, 'STUDENT');
$secretaria = Uc020bDocumentReadyNotifier::message($row, 'SECRETARIA');
$inscripcions = Uc020bDocumentReadyNotifier::message($row, 'INSCRIPCIONS');
$check(str_contains($student,'hem rebut') || str_contains($student,'Hem rebut'), 'student receipt');
$check(str_contains($student,'Secretaria'), 'student pending approval');
$check(str_contains($student,'No hi ha plaça reservada ni factura'), 'student no payment');
$check(!str_contains($student,'125316'), 'student no internal ID');
$check(str_contains($secretaria,'125316'), 'secretaria private reference');
$check(str_contains($inscripcions,'125316'), 'inscripcions private reference');
foreach ([$student,$secretaria,$inscripcions] as $body) {
    foreach (['discapacitat','família nombrosa','monoparental',
              'violència de gènere','PASSAPORT','DNI','content_base64',
              'https://pay-dev.prisma.cat/','efectPagAuto',
              'no-real@example.test','Fictici'] as $secret) {
        $check(!str_contains($body,$secret), 'no sensitive detail '.$secret);
    }
}
$check(Uc020bPendingConfirmationSession::PATH==='/inscripcions/confirmacio-pendent/',
    'WEB-only pending path');
try {
    Uc020bDocumentReadyNotifier::message($row, 'INVALID');
    throw new RuntimeException('Invalid notice role was accepted');
} catch (InvalidArgumentException) {
    ++$checks;
}
echo 'UC020b original mail privacy: '.$checks.' PASS / 0 FAIL (pure, no SMTP/DB)'.PHP_EOL;
