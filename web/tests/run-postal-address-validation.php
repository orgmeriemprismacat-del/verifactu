<?php
declare(strict_types=1);
require __DIR__.'/../app/inc/PostalAddressValidation.php';
$cases = json_decode(file_get_contents(__DIR__.'/postal-address-cases.json'), true, 512, JSON_THROW_ON_ERROR);
foreach ($cases as [$country, $postal, $city, $expected]) {
    try { $actual = array_values(PostalAddressValidation::validate($country, $postal, $city)); }
    catch (InvalidArgumentException $e) { $actual = $e->getMessage(); }
    if ($actual !== $expected) { throw new RuntimeException('Postal fixture mismatch'); }
}
if (!PostalAddressValidation::usesSpanishCatalog('ES', '08001') || PostalAddressValidation::usesSpanishCatalog('FR', '75001')) {
    throw new RuntimeException('Catalog routing mismatch');
}
echo count($cases)." cases passed\n";
