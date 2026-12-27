<?php
declare(strict_types=1);

require dirname(__DIR__).'/src/autoload.php';

use Prisma\Sif\Service\ManualWorkspaceExistingReceiptReadModel;

function check(bool $condition, string $message): void
{
    if (!$condition) throw new RuntimeException($message);
}
$sif = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$intra = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$intra->exec("CREATE TABLE entitats (ID INTEGER, CIF TEXT);
    INSERT INTO entitats VALUES (1,'G12345678'),(2,'G87654321')");
$sif->exec("CREATE TABLE payment_transaction (ID INTEGER, UUID_PAYMENT TEXT, ESTAT TEXT,
    TIPUS_MOVIMENT TEXT, IMPORT TEXT, METODE TEXT, DATA_MOVIMENT TEXT,
    DS_ORDER TEXT, PROVIDER_REF TEXT, REFERENCIA_BANCARIA TEXT);
    CREATE TABLE payment_external_receipt_claim (RECEIPT_KEY TEXT, UUID_PAYMENT TEXT);
    CREATE TABLE factura (UUID_FACTURA TEXT, NUM_VISIBLE TEXT, BILLING_NIF_CIF TEXT, BILLING_PAIS TEXT);
    CREATE TABLE payment_allocation (UUID_PAYMENT TEXT, UUID_FACTURA TEXT, IMPORT_ASSIGNAT TEXT);
    INSERT INTO factura VALUES ('f1','F-1','G12345678','ES'),('f2','F-2','G87654321','ES');
    INSERT INTO payment_transaction VALUES
      (1,'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa','CONFIRMED','CHARGE','95.00','TRANSFERENCIA','2026-12-21',NULL,NULL,'BANK1'),
      (2,'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb','CONFIRMED','CHARGE','95.00','TPV','2026-12-21','ORDER2',NULL,NULL),
      (3,'cccccccc-cccc-4ccc-8ccc-cccccccccccc','CONFIRMED','CHARGE','95.00','TRANSFERENCIA','2026-12-21',NULL,NULL,'BANK3'),
      (4,'dddddddd-dddd-4ddd-8ddd-dddddddddddd','CONFIRMED','CHARGE','95.00','TRANSFERENCIA','2026-12-21',NULL,NULL,'BANK4');
    INSERT INTO payment_allocation VALUES
      ('aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa','f1','95.00'),
      ('bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb','f1','55.00'),
      ('dddddddd-dddd-4ddd-8ddd-dddddddddddd','f1','55.00'),
      ('dddddddd-dddd-4ddd-8ddd-dddddddddddd','f2','40.00')");
$model = new ManualWorkspaceExistingReceiptReadModel();
$lookup = fn(string $term,int $entity=1): array => $model->lookup($sif,$intra,$entity,$term);
$all = $lookup('BANK1');
check($all['position']==='FULLY_ALLOCATED' && $all['assigned']==='95.00'
    && $all['available']==='0.00' && $all['eligible']===false
    && $all['invoices'][0]['number']==='F-1','Fully assigned receipt');
$partial = $lookup('ORDER2');
check($partial['position']==='REVIEW_REQUIRED' && $partial['unreconciled']==='40.00'
    && $partial['available']==='0.00' && $partial['eligible']===false,'Unreconciled is not available');
check($lookup('aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa')===$all,'UUID lookup');
$unknown = $lookup('missing');
check($lookup('BANK1',2)===$unknown,'Other entity must not see receipt');
check($lookup('BANK3')===$unknown,'No allocation cannot prove scope');
check($lookup('BANK4')===$unknown,'Mixed recipient must not disclose funds');
$sif->exec("ALTER TABLE payment_transaction ADD COLUMN IDPAG INTEGER;
    CREATE TABLE fact_rels (UUID_FACTURA TEXT, SOURCE_TYPE TEXT, IDPAG INTEGER);
    INSERT INTO fact_rels VALUES ('f1','INSCRIPCIO',15);
    UPDATE payment_transaction SET DS_ORDER='1234AB',METODE='REDSYS',IDPAG=15 WHERE ID=2");
$tpv=$lookup('1234AB');
check($tpv['linked_tpv']===['idpag'=>15,'order'=>'1234AB']
    &&$tpv['eligible']===false&&$tpv['available']==='0.00','Real original linked TPV hint only');
check($lookup('1234AB',2)===$unknown,'Other entity cannot see TPV hint');
$sif->exec("INSERT INTO fact_rels VALUES ('f1','INSCRIPCIO',16)");
check($lookup('1234AB')['linked_tpv']===null,'Mixed purchase has no single IDPAG hint');
$sif->exec("UPDATE payment_transaction SET DS_ORDER='BANK1' WHERE ID=2");
check($lookup('BANK1')===$unknown,'Conflicting identifier namespaces');
check((int)$sif->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn()===4,'No new charges');
check((int)$sif->query('SELECT COUNT(*) FROM payment_external_receipt_claim')->fetchColumn()===0,'No receipt claims');
echo "Manual receipt lookup read-only tests passed.\n";
