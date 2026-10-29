<?php

declare(strict_types=1);

require_once __DIR__ . '/Uc001StagedInvoiceJsAudit.php';

$passed = 0;
$failed = [];
$check = static function (string $name, bool $condition) use (&$passed, &$failed): void {
    if ($condition) {
        ++$passed;
    } else {
        $failed[] = $name;
    }
};
$blob = static fn (string $s): string => sha1('blob ' . strlen($s) . "\0" . $s);
$has = static fn (array $r, string $id): bool => in_array($id, $r['blockers'], true);

$source = "let uc007SifSearch = true;\n"
    . "let x = 'sifRectificarFactura.php';\n"
    . "let csrf = 'X-CSRF-Token';\n"
    . "let c = 'mostrarModalConsultaInformacio';\n"
    . "let users = 'mostrarTotesFacturesUsuari_Factures.php';\n"
    . "function mostrarModalAnulaFactura( id ) {\n"
    . "  let path = 'anularFactura_Factures.php';\n"
    . "  return 'Factura anul·lada!';\n"
    . "}\n"
    . "function mostrarModalPrevisualitzaFactura( id ) { return id; }\n";
$replacement = "// UC-001/UC-005: anul·lació llegada desactivada al candidat de cutover.\n"
    . "// El flux vàlid ha de passar per la rectificació SIF autoritzada i provada.\n\n";
$staged = substr($source, 0, strpos($source, 'function mostrarModalAnulaFactura( id ) {'))
    . $replacement
    . substr($source, strpos($source, 'function mostrarModalPrevisualitzaFactura( id ) {'));
$inspect = static fn (string $a, string $z, ?string $sha = null): array =>
    Uc001StagedInvoiceJsAudit::inspect($a, $z, $sha ?? $blob($a));

$good = $inspect($source, $staged);
$check('exact staged source no static blockers', $good['blockers'] === []);
$check('even clean state is NO_GO', $good['status'] === 'NO_GO_PENDING_UI_E2E');
$check('never safe to deploy', $good['safe_to_deploy'] === false);
$check('expected blob verified', $good['staged_blob'] === $blob($staged));
$check('expected transformed sha', $good['expected_staged_blob'] === $blob($staged));
$check('source git SHA matches fixture', $good['source_blob'] === $blob($source));
$check('source removal starts at correct line', $good['source_line_of_removal'] === 6);
$check('fixture removes four lines', $good['removed_lines'] === 4);
$check('all checks satisfied', count(array_filter($good['checks'],
    static fn (array $r): bool => $r['status'] === 'BLOCKER')) === 0);

$changed = $inspect($source, $staged . "\n");
$check('unreviewed suffix blocked', $has($changed, 'STAGE-EXACT-ONLY-LEGACY-BLOCK-REMOVED'));
$check('changed diff is NO_GO', $changed['status'] === 'NO_GO_STATIC_BLOCKERS');

$changed = $inspect($source, str_replace('uc007SifSearch', 'uc007Broken', $staged));
$check('lost UC007 blocked', $has($changed, 'STAGE-PRESERVE-UC007SIFSEARCH'));
$check('UC007 edit also fails exact diff', $has($changed, 'STAGE-EXACT-ONLY-LEGACY-BLOCK-REMOVED'));

$changed = $inspect($source, str_replace('sifRectificarFactura.php', 'other.php', $staged));
$check('lost UC005 blocked', $has($changed, 'STAGE-PRESERVE-SIFRECTIFICARFACTURA-PHP'));

$changed = $inspect($source, str_replace('X-CSRF-Token', 'none', $staged));
$check('lost CSRF header blocked', $has($changed, 'STAGE-PRESERVE-X-CSRF-TOKEN'));

$changed = $inspect($source, $staged . "anularFactura_Factures.php");
$check('legacy cancel reintroduced blocked', $has($changed, 'STAGE-ABSENT-ANULARFACTURA-FACTURES-PHP'));

$changed = $inspect($source, $staged . "guardarDadesFactura_Factures.php");
$check('legacy edit reintroduced blocked', $has($changed, 'STAGE-ABSENT-GUARDARDADESFACTURA-FACTURES-PHP'));

$changed = $inspect($source, $staged . "mostrarModalAnulaFactura");
$check('legacy modal reintroduced blocked', $has($changed, 'STAGE-ABSENT-MOSTRARMODALANULAFACTURA'));

$changed = $inspect($source, $staged . "Factura anul·lada!");
$check('legacy success reintroduced blocked', $has($changed, 'STAGE-ABSENT-FACTURA-ANUL-LADA-'));

$changed = $inspect($source, $staged, str_repeat('0', 40));
$check('base source mismatch blocked', $has($changed, 'STAGE-SOURCE-PINNED'));

$missing = str_replace('function mostrarModalAnulaFactura( id ) {',
    'function anotherMethod( id ) {', $source);
$changed = $inspect($missing, $staged);
$check('missing start marker blocked', $has($changed, 'STAGE-SINGLE-START'));
$check('missing start cannot validate exact diff', $has($changed, 'STAGE-EXACT-ONLY-LEGACY-BLOCK-REMOVED'));

$duplicate = $source . "\nfunction mostrarModalAnulaFactura( id ) {}";
$changed = $inspect($duplicate, $staged);
$check('duplicate start marker blocked', $has($changed, 'STAGE-SINGLE-START'));

$missing = str_replace('function mostrarModalPrevisualitzaFactura( id ) {',
    'function anotherPreview( id ) {', $source);
$changed = $inspect($missing, $staged);
$check('missing endpoint marker blocked', $has($changed, 'STAGE-SINGLE-END'));

$changed = $inspect($source, '');
$check('empty staging fails closed', $changed['status'] === 'NO_GO_STATIC_BLOCKERS');

// Reviewed UI follow-up: the two modal HTTP-200 predicates may change
// from the old "error" substring heuristic to the exact historic HTML root.
// Reject both the old heuristic and unrelated additions to the staged file.
$withModalCallbacks = str_replace(
    'function mostrarModalPrevisualitzaFactura( id ) { return id; }',
    "function mostrarModalPrevisualitzaFactura( id ) {\n"
    . "  request.done(function( res ) {\n"
    . "    if ( !res.toLowerCase().includes(\"error\") ) { return res; }\n"
    . "  });\n}\n"
    . "function mostrarModalConsultaInformacio( id ) {\n"
    . "  request.done(function( res ) {\n"
    . "    if ( !res.toLowerCase().includes(\"error\") ) { return res; }\n"
    . "  });\n}\n",
    $source
);
$reviewedBaseline = substr($withModalCallbacks, 0,
    strpos($withModalCallbacks, 'function mostrarModalAnulaFactura( id ) {'))
    . $replacement
    . substr($withModalCallbacks,
        strpos($withModalCallbacks, 'function mostrarModalPrevisualitzaFactura( id ) {'));
$approvedPredicate = 'if (typeof res === \'string\' && res.includes(\'class="uc001-historical-readonly"\')) {';
$reviewedStaged = str_replace(
    'if ( !res.toLowerCase().includes("error") ) {',
    $approvedPredicate,
    $reviewedBaseline
);
$reviewedReport = $inspect($withModalCallbacks, $reviewedStaged, $blob($withModalCallbacks));
$check('two explicitly reviewed historic guards are accepted',
    $reviewedReport['blockers'] === []);
$unsafeOld = $inspect($withModalCallbacks, $reviewedBaseline, $blob($withModalCallbacks));
$check('unfixed historic guards fail exact JS audit',
    $has($unsafeOld, 'STAGE-EXACT-ONLY-LEGACY-BLOCK-REMOVED'));
$unsafeExtra = $inspect($withModalCallbacks, $reviewedStaged . "\n// unknown additional behavior", $blob($withModalCallbacks));
$check('unknown third UI change fails exact JS audit',
    $has($unsafeExtra, 'STAGE-EXACT-ONLY-LEGACY-BLOCK-REMOVED'));

// The real historic list/search has three further reviewed guards: response
// split type-check, exact error prefix and an explicit invoice-list HTML root.
$withList = $source
    . "function cercarFacturesLlegat(dni) {\n"
    . "  let vectDnies = dnies.split('#');\n"
    . "  if (dnies.toLowerCase().includes(\"error\")) { return; }\n"
    . "}\n"
    . "function cercarUSuari(dniUser) {\n"
    . "  request.done(function( res ) {\n"
    . "    if ( !res.toLowerCase().includes(\"error\") ) { return res; }\n"
    . "  });\n}\n";
$listBase = substr($withList, 0, strpos($withList, 'function mostrarModalAnulaFactura( id ) {'))
    . $replacement
    . substr($withList, strpos($withList, 'function mostrarModalPrevisualitzaFactura( id ) {'));
$listReviewed = str_replace(
    [
        "let vectDnies = dnies.split('#');",
        'if (dnies.toLowerCase().includes("error")) {',
        'if ( !res.toLowerCase().includes("error") ) {',
    ],
    [
        "let vectDnies = typeof dnies === 'string' ? dnies.split('#') : [];",
        'if (typeof dnies !== \'string\' || dnies.startsWith("Error:")) {',
        'if (typeof res === \'string\' && res.includes(\'id="totes-factures" class="regCursos"\')) {',
    ],
    $listBase
);
$listReport = $inspect($withList, $listReviewed, $blob($withList));
$check('historic list/search finite delta accepted',
    $listReport['blockers'] === []);
$listUnsafe = $inspect($withList, $listBase, $blob($withList));
$check('unsafe list/error/split heuristic blocked',
    $has($listUnsafe, 'STAGE-EXACT-ONLY-LEGACY-BLOCK-REMOVED'));

foreach ($failed as $name) {
    fwrite(STDERR, 'FAIL: ' . $name . "\n");
}
echo sprintf("UC-001 staged JS diff: %d passed, %d failed\n", $passed, count($failed));
exit($failed === [] ? 0 : 1);
