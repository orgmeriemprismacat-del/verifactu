<?php
declare(strict_types=1);
// UC-018 / #2133: pure helper + source contract; no live DB, HTTP or SMTP.
require_once dirname(__DIR__) . '/app/inc/Uc087LegacyStudentAccount.php';
$root = dirname(__DIR__, 2);
$checks = 0;
$check = static function (bool $ok, string $label) use (&$checks): void {
    if (!$ok) throw new RuntimeException('FAIL ' . $label);
    ++$checks;
};
foreach ([['2147483647','2147483647'], ['ABC','0'], [str_repeat('0',30),'0'],
    ['AB000123','123'], [str_repeat('0',20).'2147483647','2147483647']] as [$doc,$expected]) {
    $check(Uc087LegacyStudentAccount::fromDocument($doc) === $expected, 'exact account');
}
foreach (['2147483648', str_repeat('9',30), 'AB9007199254740993'] as $doc) {
    try { Uc087LegacyStudentAccount::fromDocument($doc); throw new LogicException('overflow accepted'); }
    catch (InvalidArgumentException $e) {
        $check($e->getCode() === 422 && $e->getMessage() === 'UC087_LEGACY_STUDENT_ACCOUNT_OUT_OF_RANGE', 'overflow refused');
    }
}
$web = file_get_contents($root.'/web/public/ajax/enviarInscripcioBescanvia.php');
$pay = file_get_contents($root.'/sif/private/checkout-release/ajax/enviarInscripcioBescanvia.php');
$check($web === $pay, 'WEB/PAY endpoint parity');
$replay = strpos($web, '$usuariBD = (string) $storedUsuari;');
$typed = strpos($web, 'Uc087EnrollmentDocumentInput::requireTypedForNewEnrollment($giftDocument);');
$schema = strpos($web, 'Uc087LegacyStudentAccount::assertStorageReady($connexio->connexio);');
$derive = strpos($web, '$usuariBD = Uc087LegacyStudentAccount::fromDocument(');
$check($replay !== false && $typed !== false && $schema !== false && $derive !== false
    && $replay < $typed && $typed < $schema && $schema < $derive, 'proven replay uses stored account before fresh guard');
$check(str_contains($web, 'PAIS_EMISSOR_DOCUMENT, USUARI FROM inscripcions WHERE ID=? FOR UPDATE')
    && str_contains($web, '$storedDocumentIssuer, $storedUsuari);'), 'locked account read');
foreach (['->isDestinationAvailable(', '->reserveIdPag()', 'INSERT INTO inscripcions', '->redeemCommittedEnrollment(', 'new MailSMTPComvive(', 'INSERT INTO mailing'] as $effect) {
    $pos = strpos($web, $effect);
    $check($pos !== false && $derive < $pos, 'guard before '.$effect);
}
$check(str_contains($web, 'bind_param("dsssssssssssssdsssdddsssss",') && str_contains($web, 'bind_param("sss", $emailBD, $nomBD, $usuariBD)'), 'exact string binding');
$check(!str_contains($web, '$usuariBD = implode('), 'no late legacy conversion');
$check(str_contains($web, "header('X-Prisma-Error-Code: UC087_LEGACY_STUDENT_ACCOUNT_OUT_OF_RANGE');"), 'specific capacity response');
$js = file_get_contents($root.'/web/public/js1619773569/mostrarBescanvia.min.js');
$check($js === file_get_contents($root.'/sif/private/checkout-release/js1619773569/mostrarBescanvia.min.js'), 'WEB/PAY JS parity');
$check(str_contains($js, "xhr.getResponseHeader('X-Prisma-Error-Code') === 'UC087_LEGACY_STUDENT_ACCOUNT_OUT_OF_RANGE'"), 'capacity response displayed');
$manifest = json_decode(file_get_contents($root.'/sif/private/checkout-release/release-manifest.json'), true, 512, JSON_THROW_ON_ERROR);
$hashes = array_column($manifest['files'], 'sha256', 'path');
foreach (['ajax/enviarInscripcioBescanvia.php','js1619773569/mostrarBescanvia.min.js'] as $path) {
    $check(($hashes[$path] ?? '') === hash_file('sha256', $root.'/sif/private/checkout-release/'.$path), 'manifest '.$path);
}
echo 'UC018 legacy account: '.$checks." PASS; no live DB/HTTP/SMTP.\n";
