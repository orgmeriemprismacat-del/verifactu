<?php
declare(strict_types=1);
require __DIR__.'/../src/autoload.php';
use Prisma\Sif\Service\ManualWorkspaceHistoricalReceiptCommand as H;
use Prisma\Sif\Exception\SifException;
function check(bool $x):void{if(!$x)throw new RuntimeException('check failed');}
function reject(callable $f):void{try{$f();}catch(SifException|DomainException){return;}throw new RuntimeException('expected rejection');}
$a='64eb744f-1c35-4c33-8272-34ee67b66321';$b='64eb744f-1c35-4c33-8272-34ee67b66322';
$lot=fn($invoice,$line,$id,$amount)=>['UUID_FACTURA'=>$invoice,'ID_FACTURA_LINIA'=>$line,'ID_INSC_DESTI'=>$id,'ID_INSC_ORIGEN'=>null,
    'UUID_CREDIT'=>null,'REVERSES_UUID_MOVEMENT'=>null,'MOVEMENT_TYPE'=>'EXTERNAL_ALLOCATION','CURRENCY'=>'EUR','IMPORT'=>$amount];
$lots=[$lot($a,11,101,'50.00'),$lot($b,12,102,'45.00')];
$old=[['UUID_FACTURA'=>$a,'IMPORT_ASSIGNAT'=>'50.00','TIPUS_ASSIGNACIO'=>'INVOICE_PAYMENT']];
$p=H::plan('95.00',$old,$lots);
check(count($p['append'])===1&&$p['append'][0]['uuid_factura']===$b&&$p['append'][0]['amount_cents']===4500);
check(count(H::plan('95.00',[],$lots)['append'])===2);
$bad=$old;$bad[0]['IMPORT_ASSIGNAT']='49.00';reject(fn()=>H::plan('95.00',$bad,$lots));
$bad=$lots;$bad[1]['UUID_FACTURA']=null;reject(fn()=>H::plan('95.00',$old,$bad));
$bad=$lots;$bad[1]['UUID_CREDIT']='credit';reject(fn()=>H::plan('95.00',$old,$bad));
$bad=$lots;$bad[1]['IMPORT']='44.00';reject(fn()=>H::plan('95.00',$old,$bad));
$bad=$lots;$bad[1]['MOVEMENT_TYPE']='INTERNAL_TRANSFER';reject(fn()=>H::plan('95.00',$old,$bad));
check(H::sameAllocations($p['after'],array_map(fn($r)=>array_reverse($r,true),$p['after'])));
check(!H::sameAllocations($p['after'],$p['before']));
check(!H::enabled(['env'=>'development']));
echo "PASS historical missing assignment plan, immutable original and fail closed policy\n";
$complete=[...$old,['UUID_FACTURA'=>$b,'IMPORT_ASSIGNAT'=>'45.00','TIPUS_ASSIGNACIO'=>'INVOICE_PAYMENT']];
$sibling=H::fullyAssignedSibling('95.00',$complete,$lots);
check($sibling['append']===[]&&$sibling['before']===$p['after']);
reject(fn()=>H::fullyAssignedSibling('95.00',$old,$lots));
reject(fn()=>H::fullyAssignedSibling('95.00',array_replace($complete,[1=>array_replace($complete[1],['IMPORT_ASSIGNAT'=>'44.99'])]),$lots));
echo "PASS multiple historical receipts: complete sibling unchanged, incomplete sibling rejected\n";
$incompleteSibling=H::siblingEvidence('95.00',$old,$lots);
check($incompleteSibling===$p);
check(H::siblingEvidence('95.00',$complete,$lots)['append']===[]);
reject(fn()=>H::siblingEvidence('95.00',array_replace($old,[0=>array_replace($old[0],['IMPORT_ASSIGNAT'=>'49.99'])]),$lots));
echo "PASS multiple independently incomplete original receipts can be reconciled separately\n";
$complete[1]['TIPUS_ASSIGNACIO']='INSTALLMENT_PAYMENT';
reject(fn()=>H::plan('95.00',$complete,$lots));
$scopeOnly=H::plan('95.00',$complete,$lots,false,true);
check($scopeOnly['append']===[]&&$scopeOnly['before']===$scopeOnly['after']);
check($scopeOnly['after'][1]['allocation_type']==='INSTALLMENT_PAYMENT');
$bad=$complete;$bad[1]['IMPORT_ASSIGNAT']='45.01';reject(fn()=>H::plan('95.00',$bad,$lots,false,true));
echo "PASS scope-only historical receipt keeps complete existing allocation types and amounts\n";
