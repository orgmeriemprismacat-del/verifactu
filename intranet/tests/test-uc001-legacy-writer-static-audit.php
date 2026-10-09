<?php
declare(strict_types=1);

require_once __DIR__ . '/Uc001LegacyWriterStaticAudit.php';

$ok = 0;
$errors = [];

function uc001Assert(bool $assertion, string $message): void
{
    global $ok, $errors;
    if ($assertion) {
        ++$ok;
    } else {
        $errors[] = $message;
    }
}

$unsafe = [
    'writer' => <<<'CODE'
<?php
class Intranet {
public function guardarDadesFactura_Factures($id) {
    $db = new ConnexioWeb();
    $stmt = $db->prepare($this->consultesBD_Web["updDadesFact"]);
    $stmt->execute();
}
public function anularFactura($id) {
    $db = new ConnexioWeb();
    $db2 = new ConnexioWeb();
    $db->prepare($this->consultesBD_Web["buscarLastOrdreFact"]);
    $nouOrdre = 1;
    $db->prepare($this->consultesBD_Web["insertFacturaAut"]);
    $db2->prepare($this->consultesBD_Web["updPayInscr2"]);
    $db->prepare($this->consultesBD_Web["updObsFact"]);
}
public function modalPrevisualitzaFactura_Factures() {}
}
CODE,
    'connection' => '<?php class ConnexioWeb {}',
    'edit_ajax' => '<?php $guard->assertLegacyMutationAllowed($user, $id);',
    'cancel_ajax' => '<?php $guard->assertLegacyMutationAllowed($user, $id);',
];

$a = Uc001LegacyWriterStaticAudit::analyze($unsafe);
uc001Assert($a['status'] === 'NO_GO_STATIC_BLOCKERS', 'No-go obligatori per legacy insegur');
uc001Assert(count($a['blockers']) === 7, 'Set riscos esperats: TXx2, connexio, sequence, replay, CSRFx2');
uc001Assert(in_array('G-003-SEQUENCE', $a['blockers'], true), 'Risc numeracio identificat');
uc001Assert(in_array('G-003-CANCEL-CONNECTIONS', $a['blockers'], true), 'Segona connexio identificada');
uc001Assert(in_array('G-003-REPLAY', $a['blockers'], true), 'Replay identificat');
uc001Assert(!in_array('G-004-EDIT-SIF-GUARD', $a['blockers'], true), 'Guard SIF present no es marca absent');
uc001Assert(!in_array('G-004-CANCEL-SIF-GUARD', $a['blockers'], true), 'Guard SIF cancel present');
uc001Assert($a['source_blobs']['connection'] === Uc001LegacyWriterStaticAudit::gitBlobSha($unsafe['connection']), 'SHA blob consistent');
uc001Assert(strlen($a['source_blobs']['writer']) === 40, 'SHA git 40 caracters');

$safeStatic = $unsafe;
$safeStatic['writer'] = str_replace(
    ['$stmt = $db->prepare', '$db2 = new ConnexioWeb();', 'buscarLastOrdreFact', '$nouOrdre = 1;', 'public function anularFactura($id) {'],
    ['$db->begin_transaction(); $stmt = $db->prepare', '', 'reserveFiscalSequence', '$nouOrdre = 1; // idempotency guard', 'public function anularFactura($id) { $db->begin_transaction();'],
    $safeStatic['writer']
);
$safeStatic['edit_ajax'] .= ' IntranetMutationCsrf::assertValid("legacy_invoice", $_SERVER);';
$safeStatic['cancel_ajax'] .= ' IntranetMutationCsrf::assertValid("legacy_invoice", $_SERVER);';
$b = Uc001LegacyWriterStaticAudit::analyze($safeStatic);
uc001Assert($b['status'] === 'NO_GO_PENDING_RUNTIME_VALIDATION', 'Ni un scan net autoritza produccio');
uc001Assert($b['blockers'] === [], 'Cap bloqueig estatic en fixture simulada');
uc001Assert($a['source_blobs']['writer'] !== $b['source_blobs']['writer'], 'SHA canvia amb el codi');
uc001Assert(count($b['checks']) === 9, 'Nou comprovacions mantenen contracte');

try {
    Uc001LegacyWriterStaticAudit::analyze(['writer' => '']);
    $errors[] = 'No acceptar sources absents';
} catch (InvalidArgumentException $expected) {
    ++$ok;
}

try {
    $missing = $unsafe;
    $missing['writer'] = '<?php class Intranet {}';
    Uc001LegacyWriterStaticAudit::analyze($missing);
    $errors[] = 'No acceptar methods absents';
} catch (RuntimeException $expected) {
    ++$ok;
}

foreach ($errors as $error) {
    fwrite(STDERR, $error . "\n");
}
echo 'UC-001 static writer audit: ' . $ok . ' passed, ' . count($errors) . " failed\n";
exit($errors === [] ? 0 : 1);
