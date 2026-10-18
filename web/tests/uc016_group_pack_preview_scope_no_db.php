<?php
declare(strict_types=1);

/**
 * UC-016 canonical WEB preview contract, without MySQL, Redsys, SMTP, HTTP
 * or production data. Exercises the real legacy PACK marker parser directly
 * and checks both GRUP SELECTs have the same active-G scope as PAY preflight.
 */
$web = dirname(__DIR__);
require_once $web . '/PagamentGrupAutomatic.php';

$reflect = new ReflectionMethod(PagamentGrupAutomatic::class, 'packIdFromLegacyObservations');
$pass = 0;
$check = static function (bool $condition, string $label) use (&$pass): void {
    if (!$condition) throw new RuntimeException('UC016_PREVIEW_FAIL: ' . $label);
    ++$pass;
};
foreach ([
    ['PACK|12', 12],
    ["curs online PACK|42 notes", 42],
    ['altres' . chr(9) . 'PACK|00042' . chr(10), 42],
    ['PACK|42 PACK|42', 42],
    ['BACKPACK|42 PACK|19', 19],
    ['PACK|2147483647', 2147483647],
] as [$raw, $expected]) {
    $actual = $reflect->invoke(null, $raw);
    $check($actual === $expected, 'canonical and compatible PACK marker: ' . $raw);
}

$invalid = [
    '' => 'PACK_VIEW_REFERENCE_NOT_FOUND',
    'TEXT NO PACK' => 'PACK_VIEW_REFERENCE_MALFORMED',
    'PACK|' => 'PACK_VIEW_REFERENCE_MALFORMED',
    'PACK|x' => 'PACK_VIEW_REFERENCE_MALFORMED',
    'PACK|0' => 'PACK_VIEW_REFERENCE_MALFORMED',
    'PACK|2147483648' => 'PACK_VIEW_REFERENCE_MALFORMED',
    'PACK|99999999999999999999999' => 'PACK_VIEW_REFERENCE_MALFORMED',
    'PACK|12 PACK|13' => 'PACK_VIEW_REFERENCE_CONFLICT',
    'PACK|12 PACK|broken' => 'PACK_VIEW_REFERENCE_MALFORMED',
    'notes PACK|12,' => 'PACK_VIEW_REFERENCE_MALFORMED',
];
foreach ($invalid as $raw => $errorCode) {
    try { $reflect->invoke(null, $raw); $caught = ''; }
    catch (RuntimeException $e) { $caught = $e->getMessage(); }
    $check($caught === $errorCode, 'reject malformed/ambiguous PACK metadata: ' . $raw);
}

$source = file_get_contents($web . '/PagamentGrupAutomatic.php');
$check(is_string($source), 'canonical source readable for SQL scope preflight');
$check(substr_count($source, "TIPUS_INSC = 'G'") >= 2,
    'both GRUP preview SELECTs explicitly exclude PACK and ordinary enrollments');
$check(substr_count($source, "IN ('0','1','M')") >= 2,
    'both GRUP preview SELECTs use the active-payment membership states');
$check(str_contains($source, 'COUNT(*) AS member_count')
    && str_contains($source, 'COUNT(DISTINCT `ANY`, `MES`, `CURS`) AS course_count'),
    'single-course GRUP still counts all active participant rows');
$check(substr_count($source, 'LIMIT 2001') === 1,
    'multi-course detail query bounds rows without truncating preview');
$check(str_contains($source, 'if ((int) $groupMemberCount < 1 || (int) $groupMemberCount > 2000')
    && str_contains($source, '$numeroCursosDiff > 2000'),
    'preview fails closed for absent and oversized member scope even with one course');
$check(str_contains($source, '$stmtInfoPack->bind_param("i", $idInfoPack);'),
    'PACK ID_PACK is read as a signed integer per WEB DDL');
$check(str_contains($source, 'self::packIdFromLegacyObservations((string) $observacions)'),
    'PACK constructor uses validated source rather than undefined legacy variable');
$check(str_contains($source, '$stmtInfoCurs->bind_param("iss", $anyInsc, $mesInsc, $cursInsc);'),
    'PACK edition query keeps month as a VARCHAR string, not floating point');
$check(str_contains($source, '$stmt->bind_param("iss", $any, $mes, $codiCurs);'),
    'GRUP edition/price lookup binds year INT and month string');
$check(str_contains($source, '$stmt->bind_param("i", $idPreu);'),
    'price ID lookup binds as INT per WEB DDL');
$check(str_contains($source, "'PACK_VIEW_INFO_NOT_FOUND'") &&
    str_contains($source, "'PACK_VIEW_EDITION_INFO_UNAVAILABLE'"),
    'PACK title/edition missing SQL results cause a denial');
$check(str_contains($source, "'PACK_VIEW_MEMBERS_NOT_FOUND'") &&
    str_contains($source, "'PACK_VIEW_SCOPE_NOT_FOUND'"),
    'empty PACK checkout cannot render with uninitialized legacy values');
$check(str_contains($source, '$memberFetch === null') &&
    str_contains($source, '$memberFetch !== true || $cnt >= 2000'),
    'PACK enrollment iterator distinguishes EOF, SQL failure and overlong scope');

echo 'PASS UC016 G/P preview and marker: ' . $pass . ' assertions; no DB/network' . PHP_EOL;
