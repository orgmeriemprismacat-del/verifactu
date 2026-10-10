<?php

declare(strict_types=1);

require_once __DIR__ . '/Uc001LegacyConsumerCutoverGate.php';

$passed = 0;
$failed = [];
$check = static function (string $name, bool $ok) use (&$passed, &$failed): void {
    if ($ok) {
        ++$passed;
    } else {
        $failed[] = $name;
    }
};

$fixture = [
    'original_js' => "url: 'guardarDadesFactura_Factures.php'; url: 'anularFactura_Factures.php';\n",
    'developed_js' => "function mostrarModalAnulaFactura( id ) {\n"
        . "url: path + 'alumnes/anularFactura_Factures.php'\n"
        . "afegirHeaderModalSuccess('Factura anul·lada!');\n"
        . "url: path + 'alumnes/sifRectificarFactura.php';\n",
    'student_js' => "function mostrarAlumne() { return true; }\n",
    'developed_page' => '<script src="/js/alumnes-factura.js?ver=1.5"></script>',
    'edit_tombstone' => "<?php http_response_code(410); echo 'LEGACY_INVOICE_MUTATION_RETIRED'; "
        . "'action' => 'EDIT_LEGACY_INVOICE'; 'mutation_performed' => false; ",
    'cancel_tombstone' => "<?php http_response_code(410); echo 'LEGACY_INVOICE_MUTATION_RETIRED'; "
        . "'action' => 'CANCEL_LEGACY_INVOICE'; 'mutation_performed' => false; ",
];
$inspect = static fn (array $sources): array => Uc001LegacyConsumerCutoverGate::analyze($sources);
$has = static fn (array $result, string $id): bool => in_array($id, $result['blockers'], true);
$baseline = $inspect($fixture);

$check('fixture residual status NO_GO', $baseline['status'] === 'NO_GO_RESIDUAL_UI_PATHS');
$check('never authorize deploy', $baseline['safe_to_deploy'] === false);
$check('legacy edit in ORIGINAL only', $baseline['locations']['original_js_edit'] === [1]);
$check('legacy cancel in ORIGINAL only', $baseline['locations']['original_js_cancel'] === [1]);
$check('developed cancellation line', $baseline['locations']['developed_js_cancel'] === [2]);
$check('developed cancellation blocks', $has($baseline, 'UI-CANCEL-LEGACY-JS'));
$check('dormant modal remains a blocker', $has($baseline, 'UI-RESIDUAL-LEGACY-MODAL'));
$check('false success text remains a blocker', $has($baseline, 'UI-LEGACY-SUCCESS-CALLBACK'));
$check('no invented editing dependency', !$has($baseline, 'UI-EDIT-LEGACY-JS'));
$check('SIF path not a runtime GO', !$has($baseline, 'UI-UC005-PATH-DOCUMENTED'));
$check('source git blob hash deterministic',
    $baseline['source_blobs']['developed_js'] === sha1('blob ' . strlen($fixture['developed_js']) . "\0" . $fixture['developed_js']));
$check('baseline 3 residual blockers', count($baseline['blockers']) === 3);

$noLegacy = $fixture;
$noLegacy['developed_js'] = "url: path + 'alumnes/sifRectificarFactura.php';\n";
$clean = $inspect($noLegacy);
$check('static-clean is still NO_GO', $clean['status'] === 'NO_GO_PENDING_E2E_DEPLOY_EVIDENCE');
$check('static-clean does not certify deployment', $clean['safe_to_deploy'] === false);
$check('static-clean has no observed blockers', $clean['blockers'] === []);

$edit = $noLegacy;
$edit['developed_js'] .= "url: path + 'alumnes/guardarDadesFactura_Factures.php';\n";
$check('editing endpoint reappearance blocks', $has($inspect($edit), 'UI-EDIT-LEGACY-JS'));

$student = $noLegacy;
$student['student_js'] = "fetch('/ajax/alumnes/anularFactura_Factures.php');";
$check('student javascript cancellation blocks', $has($inspect($student), 'UI-CANCEL-STUDENT-JS'));

$broken = $noLegacy;
$broken['cancel_tombstone'] = "<?php http_response_code(200);";
$check('missing cancellation tombstone blocks', $has($inspect($broken), 'UI-410-CANCEL'));

$broken = $noLegacy;
$broken['edit_tombstone'] = "<?php http_response_code(410); 'action' => 'OTHER';";
$check('unexpected edit tombstone action blocks', $has($inspect($broken), 'UI-410-EDIT'));

$broken = $noLegacy;
$broken['developed_page'] = '<script src="/js/other.js"></script>';
$check('wrong page script blocks', $has($inspect($broken), 'UI-PAGE-LOADS-EXPECTED-JS'));

$broken = $noLegacy;
$broken['developed_js'] = 'function other() {}';
$check('missing UC005 path blocks', $has($inspect($broken), 'UI-UC005-PATH-DOCUMENTED'));

$missing = $noLegacy;
unset($missing['student_js']);
try {
    $inspect($missing);
    $check('missing mandatory source rejected', false);
} catch (InvalidArgumentException $e) {
    $check('missing mandatory source rejected', true);
}

foreach ($failed as $name) {
    fwrite(STDERR, 'FAIL: ' . $name . "\n");
}
echo sprintf("UC-001 consumer cutover gate: %d passed, %d failed\n", $passed, count($failed));
exit($failed === [] ? 0 : 1);
