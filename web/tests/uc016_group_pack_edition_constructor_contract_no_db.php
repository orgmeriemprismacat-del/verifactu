<?php

declare(strict_types=1);

/**
 * Source-accurate constructor wiring for the legacy GRUP/PACK WEB preview.
 * This is a code contract, not an E2E checkout and does not access MySQL.
 *
 * php web/tests/uc016_group_pack_edition_constructor_contract_no_db.php
 */
$web = dirname(__DIR__);
$view = file_get_contents($web . '/PagamentGrupAutomatic.php');
$edicio = file_get_contents($web . '/Edicio.php');
$pack = file_get_contents($web . '/EdicioPack.php');
if (!is_string($view) || !is_string($edicio) || !is_string($pack)) {
    throw new RuntimeException('UC016_EDITION_SOURCE_UNAVAILABLE');
}
$pass = 0;
$check = static function (bool $value, string $label) use (&$pass): void {
    if (!$value) throw new RuntimeException('UC016_EDITION_CONTRACT_FAIL: ' . $label);
    ++$pass;
};
$argsFor = static function (string $source, string $class) use ($check): array {
    $match = [];
    $ok = preg_match('/\bnew\s+' . preg_quote($class, '/') . '\s*\((.*?)\)\s*;/s', $source, $match) === 1;
    $check($ok, 'source constructs ' . $class);
    $args = array_map('trim', explode(',', $match[1]));
    $check(!in_array('', $args, true), $class . ' has no empty argument');
    return $args;
};
$signatureFor = static function (string $source, string $name) use ($check): array {
    $match = [];
    $ok = preg_match('/function\s+__construct\s*\(([^)]*)\)/s', $source, $match) === 1;
    $check($ok, 'source declares ' . $name . ' constructor');
    return array_map('trim', explode(',', $match[1]));
};
$edicioArgs = $argsFor($view, 'Edicio');
$edicioSignature = $signatureFor($edicio, 'Edicio');
$packArgs = $argsFor($view, 'EdicioPack');
$packSignature = $signatureFor($pack, 'EdicioPack');

$check(count($edicioArgs) === count($edicioSignature), 'GRUP edition has exact constructor arity');
$check(count($edicioArgs) === 14, 'GRUP edition has 14 arguments');
$check(array_slice($edicioArgs, -4) === ['$dataRes', '$fiss', '$estatEd', '"0"'],
    'GRUP maps data resolution, FISS, state and CDD in declared order');
$check(str_contains($view, "require_once __DIR__ . '/Edicio.php';"),
    'GRUP loads its actual Edicio class by a stable WEB path');

$check(count($packArgs) === count($packSignature), 'PACK edition has exact constructor arity');
$check(count($packArgs) === 13, 'PACK edition has 13 arguments');
$check($packArgs[2] === "'ordinador'",
    'PACK has explicit desktop device matching the GRUP WEB preview');
$check($packSignature[2] === '$dispositiu',
    'PACK device argument is at the expected constructor position');

$undefinedLegacyVariables = [];
foreach (token_get_all($view) as $token) {
    if (is_array($token) && $token[0] === T_VARIABLE
        && in_array($token[1], ['$dniTutor', '$dispositiu'], true)) {
        $undefinedLegacyVariables[] = $token[1];
    }
}
$check($undefinedLegacyVariables === [],
    'no undefined legacy tutor/device variables remain in executable WEB view');
$check(substr_count($view, 'new Edicio(') === 1
    && substr_count($view, 'new EdicioPack(') === 1,
    'exactly one GRUP and PACK edition constructor path');

echo "PASS UC016 GROUP/PACK edition wiring: {$pass} assertions, no DB/network\n";
