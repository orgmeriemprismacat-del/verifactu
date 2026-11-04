<?php
declare(strict_types=1);
// Group CONTACT identity, not payer or fiscal recipient. No DB/HTTP/SMTP.
require_once __DIR__ . '/../app/inc/Uc118GroupContactDocument.php';

$cases = [
    ['person-dni','grup','12345678Z','DNI','ES',['number'=>'12345678Z','type'=>'DNI','country'=>'ES']],
    ['person-nie','grup','x0000000t','NIE','es',['number'=>'X0000000T','type'=>'NIE','country'=>'ES']],
    ['person-passport','grup','AB-1234','PASSAPORT','FR',['number'=>'AB-1234','type'=>'PASSAPORT','country'=>'FR']],
    ['person-foreign','grup',' ab-23/45 ','DOC_ID_ESTRANGER','DE',['number'=>'AB-23/45','type'=>'DOC_ID_ESTRANGER','country'=>'DE']],
    ['person-other','grup','AC12','ALTRE_ACREDITATIU','GB',['number'=>'AC12','type'=>'ALTRE_ACREDITATIU','country'=>'GB']],
    ['school-cif','centre-escolar','b12345678','CIF','ES',['number'=>'B12345678','type'=>'CIF','country'=>'ES']]
];
foreach ($cases as [$name,$kind,$number,$type,$issuer,$expected]) {
    $result = Uc118GroupContactDocument::fromRequest($kind,$number,$type,$issuer);
    if ($result !== $expected) throw new RuntimeException('Failed accepted case: '.$name);
}
$invalid = [
    ['grup','12345678Z','DNI','FR'],
    ['grup','12345678Z','PASSAPORT','XX'],
    ['grup','12345678Z','CIF','ES'],
    ['centre-escolar','B12345678','DNI','ES'],
    ['centre-escolar','B12345678','CIF','FR'],
    ['centre-escolar','short','CIF','ES'],
    ['grup','not a dni','DNI','ES'],
    ['grup',[],'DNI','ES'],
    ['grup','AB123','PASSAPORT',[]],
    ['unknown','12345678Z','DNI','ES'],
];
foreach ($invalid as $index=>$values) {
    try {
        Uc118GroupContactDocument::fromRequest(...$values);
        throw new RuntimeException('Accepted malformed document at '.$index);
    } catch (InvalidArgumentException $expected) {}
}
echo 'UC118 group contact identity: 6 valid + 10 rejected (pure, no DB)' . PHP_EOL;
