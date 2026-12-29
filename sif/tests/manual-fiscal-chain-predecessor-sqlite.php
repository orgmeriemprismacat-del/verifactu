<?php
declare(strict_types=1);
require __DIR__.'/../src/autoload.php';
use Prisma\Sif\Aeat\RegistrationSnapshot;
use Prisma\Sif\Exception\SifException;

$db=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$db->exec('CREATE TABLE factura_registres (FISCAL_ORDER INTEGER PRIMARY KEY,PAYLOAD_JSON TEXT)');
$db->prepare('INSERT INTO factura_registres VALUES (?,?)')->execute([29,'{"aeat":{"Huella":"test"}}']);
$reader=new RegistrationSnapshot();
if($reader->previous($db,['LAST_FISCAL_ORDER'=>0])!==null)throw new RuntimeException('unexpected genesis');
if($reader->previous($db,['LAST_FISCAL_ORDER'=>29])!==['Huella'=>'test'])throw new RuntimeException('valid predecessor');
function expectConflict(callable $fn,string $message):void{
    try{$fn();}catch(SifException $e){if($e->getCode()===409&&$e->getMessage()===$message)return;throw $e;}
    throw new RuntimeException('Missing chain conflict');
}
expectConflict(fn()=>$reader->previous($db,['LAST_FISCAL_ORDER'=>36]),'Fiscal chain predecessor missing; reconciliation required.');
$db->prepare('INSERT INTO factura_registres VALUES (?,?)')->execute([36,'invalid']);
expectConflict(fn()=>$reader->previous($db,['LAST_FISCAL_ORDER'=>36]),'Fiscal chain predecessor JSON invalid; reconciliation required.');
if((int)$db->query('SELECT COUNT(*) FROM factura_registres')->fetchColumn()!==2)throw new RuntimeException('reader mutated records');
echo "PASS chain genesis, valid predecessor, missing and malformed predecessor (read-only)\n";
