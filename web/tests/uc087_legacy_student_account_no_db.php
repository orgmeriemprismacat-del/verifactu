<?php
declare(strict_types=1);

/**
 * PREPARED, NOT EXECUTED. Pure real-helper metadata/range tests and source
 * replay/effect ordering. No live DB/HTTP/SMTP, DDL or account creation.
 */
require_once dirname(__DIR__) . '/app/inc/Uc087LegacyStudentAccount.php';

$checks = 0;
$check = static function (bool $condition, string $label) use (&$checks): void {
    if (!$condition) throw new RuntimeException('FAIL ' . $label);
    ++$checks;
};
$cases = [
    ['12345678Z', '12345678'], ['X1234567L', '1234567'],
    ['Y1234567X', '1234567'], ['Z1234567R', '1234567'],
    ['00012345A', '12345'], ['AB-00.123/45', '12345'],
    ['ABC', '0'], ['00000000T', '0'], ['AA000', '0'],
    [str_repeat('0', 30), '0'], ['0' . str_repeat('0', 19) . '2147483647', '2147483647'],
    ['2147483647', '2147483647'], ['2.147/483-647', '2147483647'],
];
foreach ($cases as [$document, $account]) {
    $actual = Uc087LegacyStudentAccount::fromDocument($document);
    $check(is_string($actual) && $actual === $account, 'exact existing numeric mapping');
}
foreach (['2147483648', 'AB9999999999', str_repeat('9', 30),
          'AB9007199254740993', '0' . str_repeat('0', 19) . '2147483648'] as $document) {
    try {
        Uc087LegacyStudentAccount::fromDocument($document);
        throw new LogicException('Out-of-range account accepted');
    } catch (InvalidArgumentException $error) {
        $check($error->getMessage() === 'UC087_LEGACY_STUDENT_ACCOUNT_OUT_OF_RANGE'
            && $error->getCode() === 422, 'overflow is not clamped or mapped to zero');
    }
}
$column = ['type'=>'int', 'column_type'=>'int', 'nullable'=>'NO', 'extra'=>''];
Uc087LegacyStudentAccount::assertColumn($column);
$check(true, 'current MySQL8 signed INT column');
Uc087LegacyStudentAccount::assertColumn(array_replace($column, ['column_type'=>'int(11)']));
$check(true, 'legacy signed INT display width preserves storage range');
foreach ([
    ['type'=>'smallint','column_type'=>'smallint'],
    ['type'=>'bigint','column_type'=>'bigint'],
    ['type'=>'varchar','column_type'=>'varchar(30)'],
    ['column_type'=>'int unsigned'], ['column_type'=>'int(10) unsigned'],
    ['column_type'=>'int(11) zerofill'], ['column_type'=>null],
    ['nullable'=>'YES'], ['extra'=>'VIRTUAL GENERATED'],
    ['extra'=>'auto_increment'], ['extra'=>null],
] as $change) {
    try {
        Uc087LegacyStudentAccount::assertColumn(array_replace($column, $change));
        throw new LogicException('Incompatible account column accepted');
    } catch (Uc087LegacyStudentAccountStorageException $error) {
        $check($error->getCode() === 503, 'unsupported metadata cannot authorize an INSERT');
    }
}
// An unconnected mysqli object cannot issue SQL; its error is wrapped without
// exposing text. The fallback type stub supports runners lacking mysqli too.
if (!class_exists('mysqli', false)) { class mysqli {} }
final class Uc087UnconnectedAccountMysqli extends mysqli { public function __construct() {} }
try {
    Uc087LegacyStudentAccount::assertStorageReady(new Uc087UnconnectedAccountMysqli());
    throw new LogicException('Unavailable metadata accepted');
} catch (Uc087LegacyStudentAccountStorageException $error) {
    $check($error->getMessage() === 'UC087_LEGACY_STUDENT_ACCOUNT_STORAGE_UNAVAILABLE'
        && $error->getCode() === 503 && $error->getPrevious() instanceof Throwable,
        'connection/metadata errors are wrapped without SQL/network/SMTP');
}

$root = dirname(__DIR__, 2);
foreach ([
    'web/public/ajax/enviarInscripcio.php', 'web/public/ajax/enviarInscripcioAfiliat.php',
    'web/public/ajax/enviarInscripcioTaller.php', 'web/public/ajax/enviarInscripcioPack.php',
] as $file) {
    $source = file_get_contents($root . '/' . $file);
    $proof = str_ends_with($file, 'Pack.php')
        ? 'echo uc015PackConfirmationHash($existingId, $keyEncr);'
        : 'echo $uc107Replay;';
    $replay = strpos($source, $proof);
    $typed = strpos($source, 'Uc087EnrollmentDocumentInput::requireTypedForNewEnrollment($uc087Student);');
    $schema = strpos($source, 'Uc087LegacyStudentAccount::assertStorageReady($connexio->connexio);');
    $derive = strpos($source, '$usuariBD = Uc087LegacyStudentAccount::fromDocument($uc087Student[\'number\']);');
    $reserve = strpos($source, '$idPag = $connexio->reserveIdPag();');
    $check($replay !== false && $replay < $typed && $typed < $schema
        && $schema < $derive && $derive < $reserve, $file . ' original replay precedes fresh account validation');
    $check(!str_contains($source, '$clean = preg_replace(\'~[^0-9]+~\', \'\', $documentacioBD);'),
        $file . ' does not recalculate a late floating account');
    $check(str_contains($source, 'UC087_LEGACY_STUDENT_ACCOUNT_OUT_OF_RANGE'),
        $file . ' safe validation response exists');
}
$source = file_get_contents($root . '/web/app/DescompteGrup.php');
$replay = strpos($source, 'return $completedGroupToken;');
$schema = strpos($source, 'Uc087LegacyStudentAccount::assertStorageReady($connexio->connexio);');
$derive = strpos($source, '$uc087GroupAccounts[$uc087Index] = Uc087LegacyStudentAccount::fromDocument(');
$claim = strpos($source, '$uc107GroupBatch->startReceipts(');
$check($replay !== false && $replay < $schema && $schema < $derive && $derive < $claim,
    'all GRUP participants validated before first claim and original replay preserved');
$check(str_contains($source, '$usuariAlumne = $uc087GroupAccounts[$i];'),
    'GRUP persistence reuses the exact prevalidated value');
echo 'UC087 legacy numeric account: ' . $checks . " PASS; no live DB/HTTP/SMTP.\n";

