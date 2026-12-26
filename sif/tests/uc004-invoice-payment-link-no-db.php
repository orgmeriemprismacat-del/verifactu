<?php
declare(strict_types=1);
require __DIR__.'/../src/autoload.php';
use Prisma\Sif\Service\InvoicePaymentLinkToken as Token;
use Prisma\Sif\Service\RedsysInvoiceCollectionHandler as Handler;
use Prisma\Sif\Exception\SifException;
function check(bool $ok):void{if(!$ok)throw new RuntimeException('check failed');}
function reject(callable $fn):void{try{$fn();}catch(SifException $e){return;}throw new RuntimeException('Expected rejection');}
$key=str_repeat('x',32);$id=str_repeat('a',32);
$t=Token::sign($id,1,$key);
check(Token::verify($t,$key)===['public_id'=>$id,'version'=>1]);
reject(fn()=>Token::verify($t,str_repeat('y',32)));
reject(fn()=>Token::verify(str_replace('.1.','.2.',$t),$key));
reject(fn()=>Token::sign($id,0,$key));
$invoice='aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee';
$scope=['uuid_factura'=>$invoice,'pending_cents'=>13000,'members'=>[
['id_insc'=>11,'idpag'=>701,'line_id'=>15,'pending_cents'=>3000],
['id_insc'=>12,'idpag'=>702,'line_id'=>15,'pending_cents'=>10000]]];
check(Handler::plan($scope)===[['uuid_factura'=>$invoice,'id_insc'=>11,'amount'=>'30.00'],['uuid_factura'=>$invoice,'id_insc'=>12,'amount'=>'100.00']]);
reject(fn()=>Handler::plan(array_replace($scope,['pending_cents'=>13001])));
$bad=$scope;$bad['members'][1]['idpag']=701;reject(fn()=>Handler::plan($bad));
$bad=$scope;$bad['members']=array_reverse($bad['members']);reject(fn()=>Handler::plan($bad));
echo "UC004 token and frozen plan: PASS\n";
