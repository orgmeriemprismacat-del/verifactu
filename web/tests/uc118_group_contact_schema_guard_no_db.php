<?php
declare(strict_types=1);
// Pure metadata policy, not an ALTER or connection to MySQL.
require_once __DIR__ . '/../app/inc/Uc118GroupContactSchemaGuard.php';

$valid = [
    'DNI'=>['type'=>'varchar','length'=>30,'nullable'=>'NO','extra'=>''],
    'TIPUS_DOCUMENT'=>['type'=>'varchar','length'=>24,'nullable'=>'YES','extra'=>''],
    'PAIS_EMISSOR_DOCUMENT'=>['type'=>'char','length'=>2,'nullable'=>'YES','extra'=>''],
];
Uc118GroupContactSchemaGuard::assertColumns($valid);
$invalid = [
    [],
    array_replace($valid,['DNI'=>['type'=>'varchar','length'=>10,'nullable'=>'NO','extra'=>'']]),
    array_replace($valid,['TIPUS_DOCUMENT'=>['type'=>'varchar','length'=>23,'nullable'=>'YES','extra'=>'']]),
    array_replace($valid,['PAIS_EMISSOR_DOCUMENT'=>['type'=>'char','length'=>2,'nullable'=>'NO','extra'=>'']]),
    array_replace($valid,['PAIS_EMISSOR_DOCUMENT'=>['type'=>'char','length'=>2,'nullable'=>'YES','extra'=>'STORED GENERATED']]),
];
foreach ($invalid as $i=>$columns) {
    try {
        Uc118GroupContactSchemaGuard::assertColumns($columns);
        throw new RuntimeException('Schema guard incorrectly accepted case '.$i);
    } catch (RuntimeException $error) {
        if ($error->getMessage() !== 'UC118_CONTACT_SCHEMA_MIGRATION_REQUIRED') throw $error;
    }
}
echo 'UC118 group contact schema preflight: 1 valid + 5 rejected (pure, no MySQL)' . PHP_EOL;
