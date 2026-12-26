<?php
declare(strict_types=1);
require __DIR__.'/../src/autoload.php';
use Prisma\Sif\Service\GiftFirstCardInstallment as Gift;
use Prisma\Sif\Service\HistoricalSharedInvoiceLinkEvidence as Evidence;
function check(bool $c):void{if(!$c)throw new RuntimeException('check failed');}
function reject(callable $fn):void{try{$fn();}catch(\Prisma\Sif\Exception\SifException $e){return;}throw new RuntimeException('Expected rejection');}
$old=['UUID_INTENT'=>'old','STATUS'=>'CANCELLED'];
$current=['UUID_INTENT'=>'current','STATUS'=>'PENDING'];
check(Gift::partitionHistory([],null)===['current'=>null,'retired'=>[]]);
check(Gift::partitionHistory([$old,$current],'current')===['current'=>$current,'retired'=>[$old]]);
reject(fn()=>Gift::partitionHistory([$old],null));
reject(fn()=>Gift::partitionHistory([$current,$current],'current'));
reject(fn()=>Gift::partitionHistory([array_replace($old,['STATUS'=>'PENDING']),$current],'current'));
reject(fn()=>Gift::partitionHistory([$old],'current'));
$f='00000000-1111-2222-3333-444444444444';
$p='10000000-1111-2222-3333-444444444444';
$family=['kind'=>'CURS','idpag'=>12,'member_ids'=>[23]];
$scope=['uuid_factura'=>$f,'pending_cents'=>5000,'members'=>[['id_insc'=>23,'idpag'=>12,'line_id'=>42,'pending_cents'=>5000]]];
$invoice=[$f=>[]];
check(Evidence::ordinaryScope($family,['invoice_collection'=>$scope],$invoice)===$scope);
reject(fn()=>Evidence::ordinaryScope($family,['invoice_collection'=>$scope+['kind'=>'USOC_ENTITY']],$invoice));
reject(fn()=>Evidence::ordinaryScope($family,['invoice_collection'=>$scope+['fiscal_document'=>$p]],$invoice));
reject(fn()=>Evidence::ordinaryScope(array_replace($family,['idpag'=>13]),['invoice_collection'=>$scope],$invoice));
$r=['UUID_PAYMENT'=>$p,'DS_ORDER'=>'1234A123','IDPAG'=>null,'SOURCE_CHANNEL'=>'REDSYS','IDEMPOTENCY_KEY'=>'PAYMENT|REDSYS|INVOICE:1234A123','IMPORT'=>'50.00'];
$l=['UUID_PAYMENT'=>$p,'UUID_FACTURA'=>$f,'ID_FACTURA_LINIA'=>42,'ID_INSC_DESTI'=>23,'FISCAL_SLICE_ID'=>null,'MOVEMENT_TYPE'=>'EXTERNAL_ALLOCATION','IMPORT'=>'50.00'];
$a=['UUID_FACTURA'=>$f,'IMPORT_ASSIGNAT'=>'50.00','TIPUS_ASSIGNACIO'=>'INVOICE_PAYMENT'];
Evidence::assertOrdinaryLots($scope,$r,[$l],[$a]);
reject(fn()=>Evidence::assertOrdinaryLots($scope,$r,[$l,$l],[$a]));
reject(fn()=>Evidence::assertOrdinaryLots($scope,$r,[array_replace($l,['ID_INSC_DESTI'=>24])],[$a]));
reject(fn()=>Evidence::assertOrdinaryLots($scope,$r,[array_replace($l,['FISCAL_SLICE_ID'=>'slice'])],[$a]));
reject(fn()=>Evidence::assertOrdinaryLots($scope,$r,[$l],[array_replace($a,['IMPORT_ASSIGNAT'=>'49.00'])]));
reject(fn()=>Evidence::assertOrdinaryLots($scope,array_replace($r,['IDPAG'=>12]),[$l],[$a]));
echo "Native original family boundaries: OK\n";
