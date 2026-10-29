<?php

declare(strict_types=1);

require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Aeat\AeatRecipientCountryCatalog;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\FiscalRecipientIdentificationBoundary as Recipient;

$schema = dirname(__DIR__) . '/resources/aeat/SuministroInformacion.xsd';
$xml = file_get_contents($schema);
if (!is_string($xml) || !preg_match(
    '/<simpleType name="CountryType2">([\s\S]*?)<\/simpleType>/',
    $xml,
    $match
)) {
    throw new RuntimeException('AEAT CountryType2 enumeration not found');
}
preg_match_all('/<enumeration value="([A-Z]{2})"\s*\/>/', $match[1], $values);
$official = $values[1];
$listed = AeatRecipientCountryCatalog::codes();
if ($official === [] || count($official) !== count(array_unique($official))) {
    throw new RuntimeException('Invalid or duplicate AEAT CountryType2 enumeration');
}
sort($official);
sort($listed);
if ($official !== $listed) {
    throw new RuntimeException('UC087 country catalog drift: regenerate from pinned AEAT XSD');
}

$accepted = Recipient::toAeatIdentifier([
    'country' => 'FR',
    'nif' => '12345678Z',
    'id_type' => 'NIF',
]);
if ($accepted !== ['NIF' => '12345678Z']) {
    throw new RuntimeException('Foreign residence + declared Spanish NIF regressed');
}

$passes = 2;
foreach ([
    ['country' => 'ZZ', 'nif' => '12345678Z', 'id_type' => 'NIF'],
    ['country' => 'UK', 'nif' => '12345678Z', 'id_type' => 'NIF'],
    ['country' => 'FR', 'nif' => 'ABC-123', 'id_type' => '03', 'id_country' => 'ZZ'],
] as $case) {
    try {
        Recipient::toAeatIdentifier($case);
    } catch (SifException $error) {
        if ($error->getCode() === 422) {
            ++$passes;
            continue;
        }
        throw new RuntimeException('UC087 rejected country with wrong code');
    }
    throw new RuntimeException('UC087 accepted country absent from bundled AEAT XSD');
}

foreach (['FR', 'ES', 'GB', 'QU'] as $code) {
    if (!AeatRecipientCountryCatalog::allows($code)) {
        throw new RuntimeException('UC087 rejected a valid AEAT country code');
    }
    ++$passes;
}

echo "UC087 country/XSD parity: {$passes}/9 PASS\n";
