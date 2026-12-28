<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli') exit(2);
require dirname(__DIR__).'/src/autoload.php';
use Prisma\Sif\Service\StudentEnrollmentBalanceRead as Reader;

$web=new PDO('sqlite::memory:');
$sif=new PDO('sqlite::memory:');
$web->exec("CREATE TABLE regal(USAT);
    CREATE TABLE inscripcions(ID INTEGER,DNI,IDPAG INTEGER,TIPUS_INSC,TIPUS_DESC,VALID_DESC,
        `INSC CURS`,A_PAGAR,PAGAMENT,OBSERVACIONS,pag_observacions,FACTURA_RELACIONADA);
    INSERT INTO inscripcions VALUES(7,'test',8,'I',0,1,'1','80.00','0.00','','',NULL)");
$sif->sqliteCreateFunction('DATABASE',static fn()=>'sif_dev');
$sif->exec("ATTACH DATABASE ':memory:' AS information_schema;
    CREATE TABLE information_schema.VIEWS(TABLE_SCHEMA,TABLE_NAME);
    CREATE TABLE information_schema.TABLES(TABLE_SCHEMA,TABLE_NAME);
    CREATE TABLE fact_rels(ID,UUID_FACTURA,FACTURA_RELACIONADA,SOURCE_TYPE,SOURCE_ID INTEGER,RELATION_TYPE,
        ID_FACTURA_LINIA,IDPAG,DS_ORDER,VISIBLE_ALUMNE,CREATED_AT);
    CREATE TABLE factura_linia(ID INTEGER,UUID_FACTURA,SOURCE_TYPE,SOURCE_ID INTEGER);
    CREATE TABLE factura_rectificacio(UUID_FACTURA_RECTIFICATIVA,UUID_FACTURA_RECTIFICADA);
    CREATE TABLE enrollment_fund_movement(ID,UUID_MOVEMENT,MOVEMENT_TYPE,ORDRE,UUID_PAYMENT,UUID_CREDIT,
        UUID_FACTURA,ID_FACTURA_LINIA,ID_INSC_ORIGEN INTEGER,ID_INSC_DESTI INTEGER,IMPORT,CURRENCY,UUID_OPERATION,
        CORRELATION_ID,REVERSES_UUID_MOVEMENT,NOTES,CREATED_AT);
    CREATE TABLE payment_transaction(UUID_PAYMENT,TIPUS_MOVIMENT,METODE,SOURCE_CHANNEL,IMPORT,DATA_MOVIMENT,
        PROVIDER_REF,DS_ORDER,IDPAG INTEGER,REFERENCIA_BANCARIA,ESTAT,NOTES,CREATED_AT);
    CREATE TABLE payment_allocation(ID,UUID_PAYMENT,UUID_FACTURA,IMPORT_ASSIGNAT);
    CREATE TABLE payment_action_event(ID,UUID_EVENT,UUID_PAYMENT,REQUEST_ID,CORRELATION_ID,ACTION,RESULT,
        IS_TERMINAL,REASON_CODE,ERROR_CODE,OCCURRED_AT,RECORDED_AT);
    CREATE TABLE reconciliation_item(UUID_ITEM,UUID_RUN,ITEM_TYPE,SOURCE_REFERENCE,UUID_FACTURA,UUID_PAYMENT,RESULT,
        DIFFERENCE_CODE,RESOLUTION_STATUS,RESOLUTION_ACTION,RESOLVED_BY,RESOLVED_AT,CREATED_AT)");
$expect=static function(?array $expected)use($web,$sif):void {
    if (Reader::withdrawalMethods($sif,$web,7)!==$expected) throw new LogicException('Unexpected receipt evidence');
};
require_once dirname(__DIR__,2).'/intranet/app/SifInternalApiClient.php';
$stage='';
$history=new PDO('sqlite::memory:');
$history->exec('CREATE TABLE factures(factura_relacionada INTEGER,tipus,import,data_pagament)');
$opens=0;
$batch=static function()use($sif,$web,$history,&$stage,&$opens):array {
    return \Prisma\Sif\Service\WithdrawalPaymentMethods::read($sif,$web,7,
        static function()use($history,&$opens):PDO { ++$opens;return $history; },$stage)+['_http_status'=>200];
};
$expect([]);
if (SifInternalApiClient::withdrawalMethodProjection($batch(),7)['matched']!==[] || $opens!==0)
    throw new LogicException('Unexpected unpaid method or history dependency');
$web->exec("UPDATE inscripcions SET PAGAMENT='80.00'");
$expect(null);
$sif->exec("INSERT INTO factura_linia VALUES(10,'invoice','INSCRIPCIO',7);
    INSERT INTO payment_transaction(UUID_PAYMENT,TIPUS_MOVIMENT,METODE,IMPORT,IDPAG,ESTAT)
        VALUES('receipt','CHARGE','REDSYS','80.00',8,'CONFIRMED');
    INSERT INTO payment_allocation VALUES(1,'receipt','invoice','80.00');
    INSERT INTO enrollment_fund_movement(UUID_MOVEMENT,MOVEMENT_TYPE,UUID_PAYMENT,UUID_FACTURA,ID_FACTURA_LINIA,ID_INSC_DESTI,IMPORT,CURRENCY)
        VALUES('lot','EXTERNAL_ALLOCATION','receipt','invoice',10,7,'80.00','EUR')");
$expect(['REDSYS']);
$reply=$batch();
if (SifInternalApiClient::withdrawalMethodProjection($reply,7)['matched']!==['TPV'] || $opens!==0)
    throw new LogicException('Incomplete direct receipt projection');
foreach ([['id_insc'=>9],['coverage'=>'ATTRIBUTED_AND_VERIFIED_LEGACY'],['methods'=>['TPV'=>true]],
    ['methods'=>['Manual'=>null]+$reply['methods']],['_http_status'=>503],['ok'=>false]] as $bad) {
    try { SifInternalApiClient::withdrawalMethodProjection($bad+$reply,7);throw new LogicException('Invalid batch accepted'); }
    catch (RuntimeException $error) { if ($error->getCode()!==503) throw $error; }
}
$web->exec("UPDATE inscripcions SET FACTURA_RELACIONADA=3");
if ($batch()!==$reply || $opens!==1) throw new LogicException('SIF-only reference not reconciled');
$history->exec("INSERT INTO factures VALUES(3,'A',80,'2025-01-01')");
if (Reader::withdrawalMethods($sif,$web,7,static fn()=>$history)!==null)
    throw new LogicException('Original receipt excluded');
$expect(null);
$web->exec("UPDATE inscripcions SET FACTURA_RELACIONADA=NULL");
$sif->exec("UPDATE payment_allocation SET IMPORT_ASSIGNAT='79.99'");
$expect(null);
$sif->exec("UPDATE payment_allocation SET IMPORT_ASSIGNAT='80.00';
    INSERT INTO fact_rels(UUID_FACTURA,SOURCE_TYPE,SOURCE_ID) VALUES('invoice','INSCRIPCIO',9)");
try { $expect(['REDSYS']);
$reply=$batch();
if (SifInternalApiClient::withdrawalMethodProjection($reply,7)['matched']!==['TPV'] || $opens!==0)
    throw new LogicException('Incomplete direct receipt projection');
foreach ([['id_insc'=>9],['coverage'=>'ATTRIBUTED_AND_VERIFIED_LEGACY'],['methods'=>['TPV'=>true]],
    ['methods'=>['Manual'=>null]+$reply['methods']],['_http_status'=>503],['ok'=>false]] as $bad) {
    try { SifInternalApiClient::withdrawalMethodProjection($bad+$reply,7);throw new LogicException('Invalid batch accepted'); }
    catch (RuntimeException $error) { if ($error->getCode()!==503) throw $error; }
} throw new LogicException('Conflicting owner accepted'); }
catch (DomainException $e) { if ($e->getMessage()!=='Conflicting receipt owner') throw $e; }
echo "PASS withdrawal direct receipt scope, allocations and conflict\n";
