<?php
declare(strict_types=1);
// No database, environment flags confined to this standalone test process.
require dirname(__DIR__).'/src/Database/TransitionalWebGrantBoundary.php';
require dirname(__DIR__,2).'/web/app/inc/TransitionalLegacyWriterGuard.php';
use Prisma\Sif\Database\TransitionalWebGrantBoundary as Grants;
function verify(bool $v,string $why):void{if(!$v)throw new RuntimeException($why);}
function reject(callable $fn):void{$blocked=false;try{$fn();}catch(Throwable){$blocked=true;}verify($blocked,'Expected rejection');}
verify(hash_file('sha256',dirname(__DIR__,2).'/web/app/inc/TransitionalLegacyWriterGuard.php')===
    hash_file('sha256',dirname(__DIR__,2).'/intranet/app/TransitionalLegacyWriterGuard.php'),'guard mirror');
foreach(['preproduction'=>'PRE','production'=>'PROD'] as $env=>$suffix){
    putenv('SIF_ENV='.$env);foreach(['PRE','PROD'] as $s){
        putenv('SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_'.$s.'_ENABLED=0');
        putenv('SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_QUALIFIED_'.$s.'_ENABLED=0');
    }
    TransitionalLegacyWriterGuard::assertSql('UPDATE factures SET IMPORT=99 WHERE ID=1');
    putenv('SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_QUALIFIED_'.$suffix.'_ENABLED=1');
    verify(TransitionalLegacyWriterGuard::requested(),'partial bit must close legacy');
    $db=$env==='preproduction'?'web_pre':'gestio';
    putenv('WEB_DB_NAME='.$db);
    TransitionalLegacyWriterGuard::assertWebConfig($db,'localhost','legacy_test');
    reject(fn()=>TransitionalLegacyWriterGuard::assertWebConfig($db,'p:localhost','legacy_test'));
    reject(fn()=>TransitionalLegacyWriterGuard::assertWebConfig('sif_pre','localhost','legacy_test'));
    putenv('SIF_REDSYS_WEB_WRITER_USER=legacy_test');
    reject(fn()=>TransitionalLegacyWriterGuard::assertWebConfig($db,'localhost','legacy_test'));
    putenv('SIF_REDSYS_WEB_WRITER_USER');
    foreach(['UPDATE factures SET IMPORT=99 WHERE ID=1','INSERT INTO factures (ID) VALUES (?)',
        'update inscripcions set PAGAMENT=? where ID=?','UPDATE inscripcions SET NOM=?, PAGAMENT=? WHERE ID=?',
        'UPDATE inscripcions SET `INSC CURS`=? WHERE ID=?','DELETE FROM inscripcions WHERE ID=?',
        'INSERT INTO inscripcions (ID,PAGAMENT) VALUES (?,?)','UPDATE gestio.factures SET IMPORT=1',
        'UPDATE regal SET FACT_REL=? WHERE ID=?','REPLACE INTO factures (ID) VALUES (?)',
        'WITH x AS (SELECT 1) UPDATE factures SET IMPORT=1','SELECT * FROM factures; UPDATE factures SET IMPORT=1',
        'SELECT 1 INTO OUTFILE "/tmp/test"','CALL legacy_mutator()','UPDATE other JOIN factures SET IMPORT=1'] as $sql)
        reject(fn()=>TransitionalLegacyWriterGuard::assertSql($sql));
    foreach(['SELECT * FROM factures WHERE ID=?','UPDATE inscripcions SET NOM=?, COGNOMS=? WHERE ID=?',
        'UPDATE inscripcions SET CERTIFICAT=1, `OBS CERT`=? WHERE ID=?','INSERT INTO aobservacions (dni,observacio) VALUES (?,?)',
        "UPDATE inscripcions SET OBSERVACIONS='text, PAGAMENT; no mutation' WHERE ID=?"] as $sql)
        TransitionalLegacyWriterGuard::assertSql($sql);
}
putenv('SIF_ENV=development');verify(!TransitionalLegacyWriterGuard::requested(),'DEV OFF isolation');
putenv('SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_DEV=1');
verify(TransitionalLegacyWriterGuard::requested(),'DEV closes legacy independently of manual');
TransitionalLegacyWriterGuard::assertWebConfig('web_dev','localhost','legacy_test');
reject(fn()=>TransitionalLegacyWriterGuard::assertWebConfig('web_pre','localhost','legacy_test'));
reject(fn()=>TransitionalLegacyWriterGuard::assertSql('UPDATE inscripcions SET PAGAMENT=? WHERE ID=?'));
TransitionalLegacyWriterGuard::assertSql('SELECT ID FROM inscripcions');
foreach (['respGrups','idpag_sequence','usoc_enrollment_contract_quote','course_enrollment_pricing_snapshot',
    'promocions','pending_refund_lot','intra_course_cancellation_2008','edition_lifecycle_event'] as $table) {
    reject(fn()=>TransitionalLegacyWriterGuard::assertSql("UPDATE $table SET ID=? WHERE ID=?"));
    reject(fn()=>TransitionalLegacyWriterGuard::assertSql("INSERT INTO $table (ID) VALUES (?)"));
    reject(fn()=>TransitionalLegacyWriterGuard::assertSql("DELETE FROM $table WHERE ID=?"));
    TransitionalLegacyWriterGuard::assertSql("SELECT * FROM $table WHERE ID=?");
}
verify(hash_file('sha256',dirname(__DIR__,2).'/web/app/inc/TransitionalLegacyWriterGuard.php')===
    hash_file('sha256',dirname(__DIR__).'/private/checkout-release/inc/TransitionalLegacyWriterGuard.php'),'PAY guard mirror');
$usage='GRANT USAGE ON *.* TO `x`@`localhost`';
$pre='GRANT SELECT ON `web\\_pre`.* TO `x`@`localhost`';
$prod='GRANT SELECT ON `gestio`.* TO `x`@`localhost`';
$update='GRANT UPDATE (`PAGAMENT`, `DATA PAG`, `INSC CURS`) ON `web_pre`.`inscripcions` TO `x`@`localhost`';
Grants::assertGrants([$usage,$pre],'web_pre','reader');
Grants::assertGrants([$usage,$prod],'gestio','reader');
Grants::assertGrants([$usage,$pre,$update],'web_pre','payment_projection');
foreach([
 [$usage,$pre,$update],[$usage,'GRANT SELECT, INSERT ON `web_pre`.* TO `x`@`localhost`'],
 [$usage,$pre,'GRANT `admin`@`%` TO `x`@`localhost`'],
 [$usage,$pre,$prod],[$usage,$pre.' WITH GRANT OPTION'],
 [$usage,'GRANT SELECT ON `web_pre`.* TO `x`@`localhost`'],
 [$usage,$pre,'GRANT UPDATE ON `web_pre`.`inscripcions` TO `x`@`localhost`']
] as $set)reject(fn()=>Grants::assertGrants($set,'web_pre','reader'));
reject(fn()=>Grants::assertGrants([$usage,$pre],'web_pre','payment_projection'));
reject(fn()=>Grants::assertGrants([$usage,$pre,$update],'web_pre','claim_projection'));
echo "PASS legacy SQL tripwire, PRE/PROD isolation, exact grant profiles and forbidden privileges\n";
