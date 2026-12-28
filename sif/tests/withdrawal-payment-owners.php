<?php
declare(strict_types=1);
if (PHP_SAPI !== "cli") exit(2);
use Prisma\Sif\Repository\EnrollmentPaymentMethodSearch;
require_once __DIR__.'/../src/Repository/EnrollmentPaymentMethodSearch.php';

// Isolated SQL regression. Cross-owner joins fail because each schema is separate.
$sif = new PDO('sqlite::memory:');
$web = new PDO('sqlite::memory:');
$history = new PDO('sqlite::memory:');
$sif->exec("CREATE TABLE payment_transaction(UUID_PAYMENT, METODE, ESTAT, IMPORT, TIPUS_MOVIMENT, IDPAG);
    CREATE TABLE enrollment_fund_movement(UUID_PAYMENT,UUID_FACTURA,ID_FACTURA_LINIA,ID_INSC_DESTI,ID_INSC_ORIGEN,IMPORT,MOVEMENT_TYPE);
    CREATE TABLE payment_allocation(UUID_PAYMENT,UUID_FACTURA,IMPORT_ASSIGNAT);
    CREATE TABLE factura_linia(ID,UUID_FACTURA,SOURCE_TYPE,SOURCE_ID);
    CREATE TABLE fact_rels(UUID_FACTURA,ID_FACTURA_LINIA,SOURCE_TYPE,SOURCE_ID);
    CREATE TABLE factura(UUID_FACTURA,ANY_FACT,NUM_SEQ,TIPUS_SERIE,ESTAT_FACTURA,ESTAT_AEAT);
    CREATE TABLE historical_invoice_legacy_coverage(SOURCE_ID,SOURCE_TYPE,UUID_FACTURA)");
$web->exec('CREATE TABLE inscripcions(ID INTEGER, IDPAG INTEGER, FACTURA_RELACIONADA INTEGER);
    INSERT INTO inscripcions VALUES(7,8,NULL)');
$history->exec('CREATE TABLE factures(id,tipus,any,ordre,num,entitat,factura_relacionada INTEGER,import,data_pagament,forma_pagament)');
$read = static fn(callable $open) => (new EnrollmentPaymentMethodSearch())->read($sif,$web,'TPV',0,[7],$open)['matches'];
$open = static fn() => $history;
$check = static function(bool $ok): void { if (!$ok) throw new RuntimeException('Unexpected withdrawal evidence'); };
$check($read(static fn()=>throw new LogicException('Unneeded GESTIO')) === []);
$web->exec('UPDATE inscripcions SET FACTURA_RELACIONADA=9');
$check($read($open) === []);
$history->exec("INSERT INTO factures VALUES(1,'A',2025,2,'A2025/2','Asso',9,20,'2025-01-01','TPV')");
try { $read($open); throw new LogicException('Missing history accepted'); }
catch (PDOException $e) { $check(str_contains($e->getMessage(),'legacy_facts_rels_snapshot')); }
$history->exec("CREATE TABLE legacy_facts_rels_snapshot(FACTURA_RELACIONADA INTEGER,TIPUS,ANY INTEGER,ORDRE INTEGER,ENTITAT,ESTAT);
    INSERT INTO legacy_facts_rels_snapshot VALUES(9,'A',2025,2,'Asso','generada')");
$check($read($open) === [7]);
$web->exec('INSERT INTO inscripcions VALUES(11,8,9)');
try { $read($open); throw new LogicException('Ambiguous receipt accepted'); }
catch (DomainException $e) { $check(str_contains($e->getMessage(),'Unresolved original')); }
echo "PASS withdrawal SQL owner separation and reconciliation\n";
