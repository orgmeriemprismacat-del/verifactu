<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Service/AcademicNoticePaymentRead.php';
use Prisma\Sif\Service\AcademicNoticePaymentRead as Reader;
$count=0;
function check(bool $valid):void {global $count;if(!$valid)throw new RuntimeException('FAIL '.($count+1));++$count;}
function denied(callable $run):void {try{$run();}catch(RuntimeException $e){check($e->getCode()===409);return;}check(false);}
$m=[['ID'=>9,'INSC CURS'=>'0','PAGAMENT'=>'40.00']];
$p=[['UUID_PAYMENT'=>'receipt-1','METODE'=>'REDSYS','TIPUS_MOVIMENT'=>'CHARGE','ESTAT'=>'CONFIRMED','IMPORT'=>'40.00']];
$a=[['UUID_PAYMENT'=>'receipt-1','UUID_FACTURA'=>'invoice-1','IMPORT_ASSIGNAT'=>'40.00']];
$f=[['UUID_MOVEMENT'=>'lot-1','UUID_PAYMENT'=>'receipt-1','UUID_FACTURA'=>'invoice-1',
    'ID_FACTURA_LINIA'=>1,'ID_INSC_DESTI'=>9,'ID_INSC_ORIGEN'=>null,'MOVEMENT_TYPE'=>'EXTERNAL_ALLOCATION',
    'CURRENCY'=>'EUR','REVERSES_UUID_MOVEMENT'=>null,'IMPORT'=>'40.00']];
$r=Reader::directReceipts($m,$f,$p,$a);
check($r['paid']===[9=>4000]);
check(array_keys($r['methods'][9])===['targeta de dèbit o crèdit']);
$zero=[['ID'=>9,'INSC CURS'=>'0','PAGAMENT'=>null]];
check(Reader::directReceipts($zero,[],[],[])['paid']===[9=>0]);
$group=[['ID'=>9,'INSC CURS'=>'0','PAGAMENT'=>'40.00'],['ID'=>10,'INSC CURS'=>'0','PAGAMENT'=>'60.00']];
$gp=[array_replace($p[0],['IMPORT'=>'100.00','METODE'=>'TRANSFERENCIA'])];
$ga=[array_replace($a[0],['IMPORT_ASSIGNAT'=>'100.00'])];
$gf=[$f[0],array_replace($f[0],['UUID_MOVEMENT'=>'lot-2','ID_INSC_DESTI'=>10,'ID_FACTURA_LINIA'=>2,'IMPORT'=>'60.00'])];
$r=Reader::directReceipts($group,$gf,$gp,$ga);
check($r['paid']===[9=>4000,10=>6000]);
check(array_keys($r['methods'][10])===['transferència bancària']);
denied(fn()=>Reader::directReceipts($m,[],[],[]));
denied(fn()=>Reader::directReceipts($m,[],$p,$a));
denied(fn()=>Reader::directReceipts($m,$f,$p,[]));
denied(fn()=>Reader::directReceipts($m,[array_replace($f[0],['MOVEMENT_TYPE'=>'INTERNAL_TRANSFER'])],$p,$a));
denied(fn()=>Reader::directReceipts($m,[array_replace($f[0],['ID_INSC_DESTI'=>99])],$p,$a));
denied(fn()=>Reader::directReceipts($m,[$f[0],$f[0]],$p,$a));
denied(fn()=>Reader::directReceipts($m,$f,[array_replace($p[0],['ESTAT'=>'PENDING'])],$a));
denied(fn()=>Reader::directReceipts($m,$f,[array_replace($p[0],['METODE'=>'MANUAL'])],$a));
denied(fn()=>Reader::directReceipts($group,[$f[0]],$gp,$ga));
denied(fn()=>Reader::directReceipts([array_replace($m[0],['INSC CURS'=>'X'])],$f,$p,$a));
denied(fn()=>Reader::directReceipts($m,[array_replace($f[0],['REVERSES_UUID_MOVEMENT'=>'old'])],$p,$a));
denied(fn()=>Reader::directReceipts($m,$f,$p,[array_replace($a[0],['IMPORT_ASSIGNAT'=>'50.00'])]));
echo "PASS $count assertions (pure commercial snapshot, no DB/HTTP/OTP)\n";
