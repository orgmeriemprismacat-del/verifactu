<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/app/inc/Uc087StudentDocument.php';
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
    ['tipus_document'=>'DNI','pais_emissor_document'=>'ES','dni'=>'00000000T'],
    ['tipus_document'=>'DNI','pais_emissor_document'=>'ES','dni'=>'12 345.678 z'],
    ['tipus_document'=>'NIE','pais_emissor_document'=>'ES','dni'=>'X1234567L'],
    ['tipus_document'=>'NIE','pais_emissor_document'=>'ES','dni'=>'Y1234567X'],
    ['tipus_document'=>'NIE','pais_emissor_document'=>'ES','dni'=>'Z1234567R'],
    ['tipus_document'=>'PASSAPORT','pais_emissor_document'=>'FR','dni'=>'AA1234567'],
    ['tipus_document'=>'DOC_ID_ESTRANGER','pais_emissor_document'=>'DE','dni'=>'AB-1234/56'],
    ['tipus_document'=>'ALTRE_ACREDITATIU','pais_emissor_document'=>'MA','dni'=>'MAR-1234'],
    ['tipus_document'=>'PASSAPORT','pais_emissor_document'=>'fr','dni'=>'ab-1234'],
    ['tipus_document'=>'ALTRE_ACREDITATIU','pais_emissor_document'=>'MA','dni'=>str_repeat('A',30)],
    ['tipus_document'=>'DOC_ID_ESTRANGER','pais_emissor_document'=>'DE','dni'=>'A1B'],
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
$issuerCountries = Uc087StudentDocument::issuerCountries();
uc087Assert(in_array('ES', $issuerCountries, true) && in_array('FR', $issuerCountries, true), 'canonical issuers exposed to the forms');
uc087Assert(array_values($issuerCountries) === $issuerCountries, 'issuer list has sequential indexes');
uc087Assert(count($issuerCountries) === 249, 'academic issuer catalog covers all ISO-3166-1 countries and territories');
foreach (['AX','BL','EH','GF','GP','MF','MQ','SJ'] as $academicIssuer) {
    uc087Assert(in_array($academicIssuer, $issuerCountries, true), 'academic-only ISO issuer included: ' . $academicIssuer);
    foreach (['PASSAPORT','DOC_ID_ESTRANGER','ALTRE_ACREDITATIU'] as $foreignType) {
        $document = Uc087StudentDocument::fromRequest([
            'tipus_document'=>$foreignType,'pais_emissor_document'=>strtolower($academicIssuer),'dni'=>'AB-1234',
        ]);
        uc087Assert($document['country'] === $academicIssuer && $document['type'] === $foreignType,
            'academic-only ISO issuer accepted and normalized: ' . $academicIssuer . '/' . $foreignType);
    }
}
foreach (['QU','XB','XU','XN','XG','XX','ZZ',''] as $invalidIssuer) {
    uc087Assert(!in_array($invalidIssuer, $issuerCountries, true), 'invalid issuer excluded: ' . $invalidIssuer);
    uc087Reject(['tipus_document'=>'PASSAPORT','pais_emissor_document'=>$invalidIssuer,'dni'=>'AB1234'], 'invalid issuer rejected: ' . $invalidIssuer);
}
foreach ([
    ['tipus_document'=>'DNI','pais_emissor_document'=>'ES','dni'=>'12345678A'],
    ['tipus_document'=>'DNI','pais_emissor_document'=>'ES','dni'=>'00000015ſ'],
    ['tipus_document'=>'DNI','pais_emissor_document'=>'ES','dni'=>'００００００１５S'],
    ['tipus_document'=>'PASSAPORT','pais_emissor_document'=>'ſe','dni'=>'AB1234'],
    ['tipus_document'=>'PASSAPORT','pais_emissor_document'=>'ıe','dni'=>'AB1234'],
    ['tipus_document'=>'PASSAPORT','pais_emissor_document'=>'eſ','dni'=>'AB1234'],
    ['tipus_document'=>'NIE','pais_emissor_document'=>'FR','dni'=>'X1234567L'],
    ['tipus_document'=>'NIE','pais_emissor_document'=>'ES','dni'=>'X1234567A'],
    ['tipus_document'=>'NIE','pais_emissor_document'=>'ES','dni'=>'Y1234567A'],
    ['tipus_document'=>'NIE','pais_emissor_document'=>'ES','dni'=>'Z1234567A'],
    ['tipus_document'=>'NIE','pais_emissor_document'=>'ES','dni'=>'W1234567R'],
    ['tipus_document'=>'DNI','pais_emissor_document'=>'ES','dni'=>'X1234567L'],
    ['tipus_document'=>'NIE','pais_emissor_document'=>'ES','dni'=>'12345678Z'],
    ['tipus_document'=>'DNI','pais_emissor_document'=>'FR','dni'=>'12345678Z'],
    ['tipus_document'=>'PASSAPORT','pais_emissor_document'=>'XX','dni'=>'AA1234567'],
    ['tipus_document'=>'PASSAPORT','pais_emissor_document'=>'FR','dni'=>"ABC\x0BDEF"],
    ['tipus_document'=>'PASSAPORT','pais_emissor_document'=>'FR','dni'=>'ÉAB123456'],
    ['tipus_document'=>'ALTRE_ACREDITATIU','pais_emissor_document'=>'FR','dni'=>'ab'],
    ['tipus_document'=>'ALTRE_ACREDITATIU','pais_emissor_document'=>'FR','dni'=>str_repeat('x',31)],
    ['tipus_document'=>'Altres','pais_emissor_document'=>'FR','dni'=>'AA1234567'],
    ['tipus_document'=>'PASSAPORT','pais_emissor_document'=>'FR','dni'=>['x']],
    ['tipus_document'=>'PASSAPORT','pais_emissor_document'=>['FR'],'dni'=>'AB1234'],
    ['tipus_document'=>['PASSAPORT'],'pais_emissor_document'=>'FR','dni'=>'AB1234'],
    ['tipus_document'=>'PASSAPORT','dni'=>'AB1234'],
    ['pais_emissor_document'=>'FR','dni'=>'AB1234'],
] as $i => $row) uc087Reject($row, 'invalid student document ' . $i);
// These tests do not authenticate any real person and do not touch DB/AEAT.
