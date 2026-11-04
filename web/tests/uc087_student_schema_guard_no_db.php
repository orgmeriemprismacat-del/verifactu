<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/app/inc/Uc087EnrollmentSchemaGuard.php';
function uc087SchemaCheck(bool $ok, string $label): void {
    if (!$ok) throw new RuntimeException('FAIL ' . $label);
    echo 'PASS ' . $label . PHP_EOL;
}
$valid = [
    'DNI' => ['type'=>'varchar','length'=>30,'nullable'=>'NO','extra'=>''],
    'TIPUS_DOCUMENT' => ['type'=>'varchar','length'=>24,'nullable'=>'YES','extra'=>''],
    'PAIS_EMISSOR_DOCUMENT' => ['type'=>'char','length'=>2,'nullable'=>'YES','extra'=>''],
];
Uc087EnrollmentSchemaGuard::assertColumns($valid);
uc087SchemaCheck(true, 'web typed academic schema compatible');
Uc087EnrollmentSchemaGuard::assertColumns(array_replace($valid, [
    'DNI' => ['type'=>'varchar','length'=>60,'nullable'=>'NO','extra'=>''],
    'PAIS_EMISSOR_DOCUMENT' => ['type'=>'varchar','length'=>2,'nullable'=>'YES','extra'=>''],
]));
uc087SchemaCheck(true, 'schema with larger fields compatible');
$bad = [
    ['DNI' => ['type'=>'varchar','length'=>10,'nullable'=>'NO','extra'=>'']],
    ['TIPUS_DOCUMENT' => null],
    ['PAIS_EMISSOR_DOCUMENT' => null],
    ['DNI' => ['type'=>'varchar','length'=>30,'nullable'=>'YES','extra'=>'']],
    ['TIPUS_DOCUMENT' => ['type'=>'varchar','length'=>24,'nullable'=>'NO','extra'=>'']],
    ['PAIS_EMISSOR_DOCUMENT' => ['type'=>'char','length'=>1,'nullable'=>'YES','extra'=>'']],
    ['PAIS_EMISSOR_DOCUMENT' => ['type'=>'char','length'=>2,'nullable'=>'NO','extra'=>'']],
    ['DNI' => ['type'=>'varchar','length'=>30,'nullable'=>'NO','extra'=>'STORED GENERATED']],
    ['TIPUS_DOCUMENT' => ['type'=>'varchar','length'=>24,'nullable'=>'YES','extra'=>'VIRTUAL GENERATED']],
    ['PAIS_EMISSOR_DOCUMENT' => ['type'=>'char','length'=>2,'nullable'=>'YES','extra'=>'STORED GENERATED']],
    ['TIPUS_DOCUMENT' => ['type'=>'varchar','length'=>24,'nullable'=>'YES']],
];
foreach ($bad as $i => $change) {
    try {
        Uc087EnrollmentSchemaGuard::assertColumns(array_replace($valid, $change));
        throw new RuntimeException('FAIL missing schema guard ' . $i);
    } catch (RuntimeException $e) {
        uc087SchemaCheck($e->getMessage() === 'UC087_WEB_SCHEMA_MIGRATION_REQUIRED', 'schema mismatch ' . $i);
    }
}
echo 'UC087 schema pure contract complete; MySQL/DDL not executed.'.PHP_EOL;
