<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/inc/Uc087StudentDocument.php';
function uc087Assert(bool $ok, string $label): void {
    if (!$ok) throw new RuntimeException('FAIL: ' . $label);
    echo 'PASS: ' . $label . PHP_EOL;
}
function uc087Reject(array $post, string $label): void {
    try { Uc087StudentDocument::fromRequest($post); }
    catch (InvalidArgumentException $e) { uc087Assert(true, $label); return; }
    throw new RuntimeException('FAIL accepted: ' . $label);
}
$valid = [
    ['tipus_document'=>'DNI','pais_emissor_document'=>'es','dni'=>'12345678Z'],
    ['tipus_document'=>'NIE','pais_emissor_document'=>'ES','dni'=>'X1234567L'],
    ['tipus_document'=>'PASSAPORT','pais_emissor_document'=>'FR','dni'=>'AA1234567'],
    ['tipus_document'=>'DOC_ID_ESTRANGER','pais_emissor_document'=>'DE','dni'=>'AB-1234/56'],
    ['tipus_document'=>'ALTRE_ACREDITATIU','pais_emissor_document'=>'MA','dni'=>'MAR-1234'],
    ['tipus_document'=>'PASSAPORT','pais_emissor_document'=>'fr','dni'=>'ab-1234'],
];
foreach ($valid as $i => $row) {
    $normalized = Uc087StudentDocument::fromRequest($row);
    uc087Assert($normalized['number'] !== '' && $normalized['country'] === strtoupper($row['pais_emissor_document']), 'valid student document ' . $i);
}
$foreign = Uc087StudentDocument::fromRequest([
    'tipus_document'=>'PASSAPORT',
    'pais_emissor_document'=>'fr',
    'dni'=>'ab-1234',
]);
uc087Assert(
    $foreign['number'] === 'AB-1234' && $foreign['country'] === 'FR',
    'canonical document number matches WEB text_maj and UC107'
);
foreach ([
    ['tipus_document'=>'DNI','pais_emissor_document'=>'ES','dni'=>'12345678A'],
    ['tipus_document'=>'NIE','pais_emissor_document'=>'FR','dni'=>'X1234567L'],
    ['tipus_document'=>'NIE','pais_emissor_document'=>'ES','dni'=>'X1234567A'],
    ['tipus_document'=>'PASSAPORT','pais_emissor_document'=>'XX','dni'=>'AA1234567'],
    ['tipus_document'=>'PASSAPORT','pais_emissor_document'=>'FR','dni'=>"ABC\x0BDEF"],
    ['tipus_document'=>'PASSAPORT','pais_emissor_document'=>'FR','dni'=>'ÉAB123456'],
    ['tipus_document'=>'ALTRE_ACREDITATIU','pais_emissor_document'=>'FR','dni'=>'ab'],
    ['tipus_document'=>'ALTRE_ACREDITATIU','pais_emissor_document'=>'FR','dni'=>str_repeat('x',31)],
    ['tipus_document'=>'Altres','pais_emissor_document'=>'FR','dni'=>'AA1234567'],
    ['tipus_document'=>'PASSAPORT','pais_emissor_document'=>'FR','dni'=>['x']],
] as $i => $row) uc087Reject($row, 'invalid student document ' . $i);
// These tests do not authenticate any real person and do not touch DB/AEAT.
