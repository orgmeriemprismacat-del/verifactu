<?php
declare(strict_types=1);

/**
 * UC-015 PACK payment/confirmation: source-only regression.
 * No DB, token consumption, Redsys, invoice, SMTP, AEAT or HTTP calls.
 */
$root = dirname(__DIR__, 2);
$checkCount = 0;
$check = static function (bool $ok, string $label) use (&$checkCount): void {
    if (!$ok) {
        throw new RuntimeException('PACK render regression failed: ' . $label);
    }
    ++$checkCount;
};
$read = static function (string $file): string {
    $value = file_get_contents($file);
    if (!is_string($value)) {
        throw new RuntimeException('PACK render source unavailable');
    }
    return $value;
};

$manifest = json_decode(
    $read($root . '/sif/private/checkout-release/release-manifest.json'),
    true,
    512,
    JSON_THROW_ON_ERROR
);
$checksums = [];
foreach (($manifest['files'] ?? []) as $row) {
    if (isset($row['path'], $row['sha256'])) {
        $checksums[$row['path']] = $row['sha256'];
    }
}

foreach ([
    'PagamentGrupAutomatic.php',
    'EdicioPack.php',
] as $file) {
    $web = $read($root . '/web/app/' . $file);
    $pay = $read($root . '/sif/private/checkout-release/' . $file);
    $check(hash_equals($web, $pay), $file . ' WEB/PAY byte parity');
    $check(isset($checksums[$file])
        && hash_equals($checksums[$file], hash('sha256', $pay)),
        $file . ' PAY release checksum matches actual bytes');
}

$grouped = $read($root . '/web/app/PagamentGrupAutomatic.php');
$edition = $read($root . '/web/app/EdicioPack.php');
$course = $read($root . '/web/app/Curs.php');

$check(!str_contains($grouped, 'new EdicioPack('),
    'PACK payment view no longer constructs legacy EdicioPack/Curs catalog objects');
$check(str_contains($grouped, 'renderPackEnrolledEdition($this->edicions[$i])'),
    'PACK renders enrolled edition from its immutable read-only snapshot');
$check(str_contains($grouped, '$stmtInfoCurs->num_rows !== 1'),
    'PACK refuses ambiguous or absent edition catalog rows');
$check(str_contains($grouped, '$stmtInfoCurs->free_result()'),
    'PACK result is freed before reusing its prepared statement');
$check(!str_contains($grouped, '$this->edicions[$cnt]->setInfo();'),
    'PACK checkout no longer calls the fragile legacy Info loader');
$check(str_contains($grouped, 'self::assertDisplayBalance($totalPag, $pagament)'),
    'PACK still validates its displayed balance');
$check(str_contains($grouped, 'PACK_VIEW_SCOPE_NOT_FOUND'),
    'PACK scope guard remains present');

$start = strpos($edition, 'public function mostrarEdicioPagamentPack()');
$end = strpos($edition, 'public function mostrarSessionsSincronesEdicioInfo()');
$check($start !== false && $end !== false && $end > $start,
    'PACK payment rendering method exists');
if ($start === false || $end === false || $end <= $start) {
    throw new RuntimeException('PACK payment rendering method cannot be inspected');
}
$paymentView = substr($edition, $start, $end - $start);
$check(str_contains($paymentView,
    '$nomCurs=$this->obtenirCurs()->obtenirTitol()->obtenirText();'),
    'PACK payment title comes from the already constructed Curs');
$check(!str_contains($paymentView,
    '$nomCurs=$this->obtenirTitol()->obtenirText();'),
    'PACK payment title never depends on EdicioPack::setInfo');
$check(str_contains($course, 'public function obtenirTitol()'),
    'Curs title accessor remains available');

echo 'PACK render regression: ' . $checkCount
    . ' PASS / 0 FAIL (source only; hosting and payment tests still pending)' . PHP_EOL;
