<?php
declare(strict_types=1);
use Prisma\Sif\Service\CoursePayerV2;
require dirname(__DIR__).'/src/autoload.php';
function check(bool $ok):void { if (!$ok) throw new LogicException('Fiscal coverage'); }
$db=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$db->exec("CREATE TABLE invoice_before_payment_coverage(SOURCE_TYPE TEXT,SOURCE_ID INTEGER,UUID_FACTURA TEXT,IDEMPOTENCY_KEY TEXT);
 CREATE TABLE fact_rels(UUID_FACTURA TEXT,SOURCE_TYPE TEXT,SOURCE_ID INTEGER);
 CREATE TABLE factura_linia(UUID_FACTURA TEXT,SOURCE_TYPE TEXT,SOURCE_ID INTEGER)");
check(CoursePayerV2::fiscalCoverage($db,8,2)==='PRIOR'); // legacy pointer
check(CoursePayerV2::fiscalCoverage($db,8,0)==='NO_LINK_FOUND');
$db->exec("INSERT INTO fact_rels VALUES('f','ENROLLMENT',9)");
check(CoursePayerV2::fiscalCoverage($db,8,0)==='NO_LINK_FOUND');
$db->exec("INSERT INTO factura_linia VALUES('f','INSCRIPCIO',8)");
check(CoursePayerV2::fiscalCoverage($db,8,0)==='PRIOR'); // SIF-only line
$db->exec("DELETE FROM factura_linia; INSERT INTO fact_rels VALUES('r','enrollment',8)");
check(CoursePayerV2::fiscalCoverage($db,8,0)==='PRIOR'); // relation alias
$db->exec("DELETE FROM fact_rels; INSERT INTO invoice_before_payment_coverage VALUES('INSCRIPCIO',8,'f','key')");
check(CoursePayerV2::fiscalCoverage($db,8,0)==='PRIOR');
$db->exec("DELETE FROM invoice_before_payment_coverage; DROP TABLE factura_linia");
try { CoursePayerV2::fiscalCoverage($db,8,0); throw new LogicException('Read error must not grant negative evidence'); }
catch (PDOException $expected) {}
echo "PASS WEB and SIF-only prior invoice coverage; missing schema fails closed\n";
