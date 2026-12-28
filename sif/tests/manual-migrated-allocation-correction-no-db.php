<?php
declare(strict_types=1);
require dirname(__DIR__).'/src/autoload.php';
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\ManualMigratedAllocationCorrection as Correction;
use Prisma\Sif\Service\ManualExternalTpvWorkspace as Workspace;
function expect(bool $ok,string $label):void{if(!$ok)throw new RuntimeException($label);}
function rejects(callable $fn,string $label):void{try{$fn();}catch(SifException){return;}throw new RuntimeException('Unexpected acceptance: '.$label);}
$p=['UUID_PAYMENT'=>'original','SOURCE_CHANNEL'=>'MIGRACIO','TIPUS_MOVIMENT'=>'CHARGE','ESTAT'=>'CONFIRMED','METODE'=>'REDSYS','IMPORT'=>'60.00'];
$a=['ID'=>'17','UUID_PAYMENT'=>'original','UUID_FACTURA'=>'wrong','TIPUS_ASSIGNACIO'=>'INVOICE_PAYMENT','IMPORT_ASSIGNAT'=>'60.00'];
$l=['UUID_PAYMENT'=>'original','UUID_FACTURA'=>'right','ID_FACTURA_LINIA'=>'4','ID_INSC_DESTI'=>'9','ID_INSC_ORIGEN'=>null,
    'UUID_CREDIT'=>null,'REVERSES_UUID_MOVEMENT'=>null,'MOVEMENT_TYPE'=>'EXTERNAL_ALLOCATION','CURRENCY'=>'EUR','IMPORT'=>'60.00'];
$plan=Correction::correction($p,$a,$l,9);
expect($plan===['from'=>'wrong','to'=>'right','amount_cents'=>6000,'uuid_payment'=>'original','row_id'=>17],'exact original amount and derived target');
foreach(['SOURCE_CHANNEL'=>'WEB','ESTAT'=>'PENDING','TIPUS_MOVIMENT'=>'REFUND','METODE'=>'TRANSFERENCIA','IMPORT'=>'59.99'] as $k=>$v)
    rejects(fn()=>Correction::correction(array_replace($p,[$k=>$v]),$a,$l,9),$k);
foreach(['UUID_FACTURA'=>'wrong','UUID_CREDIT'=>'credit','ID_INSC_ORIGEN'=>'8','REVERSES_UUID_MOVEMENT'=>'exit','ID_FACTURA_LINIA'=>'0','IMPORT'=>'59.99','ID_INSC_DESTI'=>'8'] as $k=>$v)
    rejects(fn()=>Correction::correction($p,$a,array_replace($l,[$k=>$v]),9),$k);
rejects(fn()=>Correction::correction($p,array_replace($a,['TIPUS_ASSIGNACIO'=>'CREDIT_COMPENSATION']),$l,9),'compensation');
expect(Workspace::proof('CORRECT',['order'=>'1234ABCD','anchor'=>9])===['order'=>'1234ABCD','anchor'=>9],'exact correction proof');
rejects(fn()=>Workspace::proof('CORRECT',['order'=>'1234ABCD','anchor'=>9,'target'=>'invented']),'no editable target');
rejects(fn()=>Workspace::proof('CORRECT',['order'=>'1234ABCD','anchor'=>0]),'invalid anchor');
echo "PASS migrated assignment correction exact source/amount, no editable destination, and rejection cases\n";
