<?php
declare(strict_types=1);
require dirname(__DIR__,2).'/src/autoload.php';

use Prisma\Sif\Service\TransitionalInvoiceCompat as Compat;
use Prisma\Sif\Service\TransitionalInvoiceCompatGroup as Group;
use Prisma\Sif\Service\TransitionalInvoiceCompatCron as Cron;

$n = 0;
function check(bool $ok, string $msg): void {
    global $n;
    if (!$ok) throw new RuntimeException($msg);
    ++$n;
}
function rejects(callable $fn, string $code): void {
    try { $fn(); } catch (DomainException|RuntimeException $error) {
        check($error->getMessage()===$code, 'Unexpected error: '.$error->getMessage().' expected '.$code);
        return;
    }
    throw new RuntimeException('Expected '.$code);
}
$one = ['ID'=>11,'FACTURA_RELACIONADA'=>null,'ANY'=>2027,'ENTITAT'=>null,'IDPAG'=>22,'TIPUS_INSC'=>'I'];
$two = array_replace($one,['ID'=>12,'TIPUS_INSC'=>'P']);
$rel = ['source_type'=>'INSCRIPCIO','source_id'=>11,'factura_relacionada'=>null];
$rel2 = array_replace($rel,['source_id'=>12]);
check(Group::plan([$one],[$rel],'INVOICE')===['group'=>null,'missing'=>1], 'new group');
check(Group::plan([array_replace($one,['FACTURA_RELACIONADA'=>33])],[$rel],'INVOICE')['group']===33,'reuse group');
check(Group::plan([array_replace($one,['FACTURA_RELACIONADA'=>'0'])],[$rel],'INVOICE')['missing']===1,'zero is empty');
check(Group::plan([array_replace($one,['FACTURA_RELACIONADA'=>33,'TIPUS_INSC'=>'P']),$two],[$rel,$rel2],'INVOICE')['group']===33,'same shared receipt');
rejects(fn()=>Group::plan([array_replace($one,['FACTURA_RELACIONADA'=>33]),$two],[$rel,$rel2],'INVOICE'),'PARTIAL_GROUP_REQUIRES_REVIEW');
rejects(fn()=>Group::plan([array_replace($one,['FACTURA_RELACIONADA'=>33,'TIPUS_INSC'=>'P']),array_replace($two,['IDPAG'=>23])],[$rel,$rel2],'INVOICE'),'PARTIAL_GROUP_REQUIRES_REVIEW');
rejects(fn()=>Group::plan([array_replace($one,['FACTURA_RELACIONADA'=>33]),array_replace($two,['FACTURA_RELACIONADA'=>34])],[$rel,$rel2],'INVOICE'),'LEGACY_DOCUMENT_MULTIPLE_GROUPS_OR_SCOPES');
rejects(fn()=>Group::plan([$one,array_replace($two,['ANY'=>2026])],[$rel,$rel2],'INVOICE'),'LEGACY_DOCUMENT_MULTIPLE_GROUPS_OR_SCOPES');
rejects(fn()=>Group::plan([$one],[$rel],'RECTIFICATIVA'),'ORIGINAL_COMPAT_GROUP_PENDING');
rejects(fn()=>Group::plan([$one],[array_replace($rel,['factura_relacionada'=>33])],'INVOICE'),'FROZEN_GROUP_MISMATCH');
rejects(fn()=>Group::plan([$one,$one],[$rel],'INVOICE'),'GROUP_SCOPE_INVALID');
rejects(fn()=>Group::plan([$one,$two],[$rel],'INVOICE'),'GROUP_ORIGIN_MISSING');
rejects(fn()=>Group::group(-1),'INVALID_LEGACY_GROUP');
rejects(fn()=>Group::group('abc'),'INVALID_LEGACY_GROUP');
rejects(fn()=>Group::group('2147483648'),'INVALID_LEGACY_GROUP');
check(Compat::paymentFields([['METODE'=>'REDSYS','DS_ORDER'=>'123']],['REDSYS'=>'TPV'])===['forma_pagament'=>'TPV','num_comanda'=>123],'TPV proven');
check(Compat::paymentFields([['METODE'=>'REDSYS','DS_ORDER'=>'0012']],['REDSYS'=>'TPV'])['num_comanda']===null,'no lossy DS_ORDER');
check(Compat::paymentFields([['METODE'=>'REDSYS','DS_ORDER'=>'123'],['METODE'=>'TRANSFERENCIA','DS_ORDER'=>null]],['REDSYS'=>'TPV'])===['forma_pagament'=>'','num_comanda'=>null],'mixed cash not represented by one code');
check(Compat::paymentFields([],[])===['forma_pagament'=>'','num_comanda'=>null],'no payment invented');
$invoice = ['UUID_FACTURA'=>'aaaaaaaa-1111-4111-8111-000000000001','NUM_VISIBLE'=>'A2027/1','TIPUS_SERIE'=>'A','ANY_FACT'=>2027,
    'NUM_SEQ'=>1,'TIPUS_FACTURA'=>'F1','TOTAL'=>'120.00','DATA_EMISSIO'=>'2027-01-02 01:05:00','DATA_PAGAMENT'=>null,'E_FACT'=>1];
$payload = ['num_visible'=>'A2027/1','fiscal_snapshot'=>['issuer'=>['nif'=>'TESTNIF01'],'invoice'=>[
    'number'=>'A2027/1','type'=>'F1','issued_at'=>'2027-01-02T01:05:00+01:00',
    'billing'=>['name'=>'Prova','nif'=>'12345678X','address'=>'Prova','cp'=>'08001','city'=>'Barcelona'],
    'totals'=>['total'=>'120.00'],'lines'=>[['concept'=>'Curs','detail'=>'Convocatòria'],['concept'=>'Descompte']]
]]];
$compat = new Compat('TESTNIF01','Asso',['REDSYS'=>'TPV']);
$payment = ['forma_pagament'=>'TPV','num_comanda'=>123];
$row = $compat->project($invoice,$payload,33,'CURS',30,$payment);
check($row['factura_relacionada']===33 && $row['num']==='A2027/1' && $row['import']==='120.00','exact identity');
check($row['rao']==='Prova' && $row['cif']==='12345678X' && $row['E_FACT']===1,'sealed recipient and E_FACT');
check($row['data_pagament']===null && $row['num_comanda']===null && $row['forma_pagament']==='' && $row['generada']===null,'no inferred payment or historic PDF');
check($row['concepte1']==="Curs\nDescompte" && $row['curs']==='CURS' && $row['hores']===30,'ordered concepts');
check($row['observacions']==='SIF_PROJECTION_V1:'.$invoice['UUID_FACTURA'],'stable UUID marker');
$paid = $compat->project(array_replace($invoice,['DATA_PAGAMENT'=>'2027-01-02 01:05:01']),$payload,33,'CURS',30,$payment);
check($paid['data_pagament']==='2027-01-02 01:05:01' && $paid['forma_pagament']==='TPV' && $paid['num_comanda']===123,'actual full cash');
rejects(fn()=>$compat->project(array_replace($invoice,['TOTAL'=>'121.00']),$payload,33,'CURS',30,$payment),'COMPAT_SEALED_HEADER_MISMATCH');
rejects(fn()=>$compat->project($invoice,$payload,33,'TOOLONGCODE',30,$payment),'COMPAT_LEGACY_FIELD_UNREPRESENTABLE');
rejects(fn()=>$compat->project(array_replace($invoice,['DATA_EMISSIO'=>'2027-01-01 01:05:00']),$payload,33,'CURS',30,$payment),'COMPAT_ISSUE_DATE_MISMATCH');
check($compat->project($invoice,$payload,null,'',0,$payment)['factura_relacionada']===null,'no invented enrollment');
putenv('SIF_LEGACY_INVOICE_COMPAT_ENABLED=0');
check(!Cron::enabled(),'gate off');
$dummy = new class extends PDO { public function __construct() {} };
check(Cron::runSafely([], $dummy)===['status'=>'DISABLED'],'disabled no SQL');
echo "PASS $n compatibility assertions\n";
