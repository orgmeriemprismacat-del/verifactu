<?php
declare(strict_types=1);
require __DIR__.'/../src/autoload.php';
use Prisma\Sif\Repository\ManualLinkedSettlementReader as Reader;
function check(bool $ok,string $label):void{if(!$ok)throw new RuntimeException($label);}
$scope=['kind'=>'PACK','idpag'=>27,'member_ids'=>[11,12]];
$root=['SOURCE_TYPE'=>'PACK','SOURCE_ID'=>'44','RELATION_TYPE'=>'ORIGIN','IDPAG'=>27];
$origin=static fn(int $id)=>['SOURCE_TYPE'=>'INSCRIPCIO','SOURCE_ID'=>(string)$id,'RELATION_TYPE'=>'ORIGIN','IDPAG'=>27];
$line=static fn(int $id)=>['SOURCE_TYPE'=>'INSCRIPCIO','SOURCE_ID'=>(string)$id,'TOTAL'=>'50.00','DESC_IMPORT'=>'0.00'];
$r=[$root,$origin(11),$origin(12)];$l=[$line(11),$line(12)];
check(Reader::invoiceGraphMatches($scope,44,$r,$l,'100.00'),'valid pack root');
check(!Reader::invoiceGraphMatches($scope,45,$r,$l,'100.00'),'foreign pack root');
check(!Reader::invoiceGraphMatches($scope,null,$r,$l,'100.00'),'unverified pack root');
check(!Reader::invoiceGraphMatches($scope,44,[$root,$root,$origin(11),$origin(12)],$l,'100.00'),'duplicate root');
check(!Reader::invoiceGraphMatches($scope,44,[$root,$origin(11)],$l,'100.00'),'foreign member line');
check(!Reader::invoiceGraphMatches($scope,44,[$root,$origin(11),array_replace($origin(12),['IDPAG'=>28])],$l,'100.00'),'foreign IDPAG');
$group=array_replace($scope,['kind'=>'GRUP']);
$r[0]=array_replace($root,['SOURCE_TYPE'=>'GRUP','SOURCE_ID'=>'27']);
check(Reader::invoiceGraphMatches($group,null,$r,$l,'100.00'),'valid group root');
check(!Reader::invoiceGraphMatches($scope,44,$r,$l,'100.00'),'wrong purchase kind');
$l[]=['SOURCE_TYPE'=>null,'SOURCE_ID'=>null,'TOTAL'=>'-10.00','DESC_IMPORT'=>'10.00'];
check(Reader::invoiceGraphMatches($group,null,$r,$l,'90.00'),'separate negative discount');
check(!Reader::invoiceGraphMatches($group,null,$r,$l,'100.00'),'total drift');
echo "PASS manual linked invoice graph\n";
check(Reader::receiptAttribution(10000,['a'=>10000],[],0,0)==='HISTORICAL_FISCAL_ONLY','historical paid invoice not duplicate');
check(Reader::receiptAttribution(10000,['a'=>5000],['a'=>5000],5000,10000)==='UNLINKED_ORIGINAL_LOTS','unallocated original remainder');
check(Reader::receiptAttribution(10000,['a'=>5000],['a'=>10000],0,10000)==='LOT_ASSIGNMENT_REVIEW','lot assignment differs');
check(Reader::receiptAttribution(10000,['a'=>10000],['a'=>5000],0,5000)==='HISTORICAL_PARTIAL_EVIDENCE','partial old attribution');
try{Reader::receiptAttribution(10000,[],[],0,0);throw new RuntimeException('unverified receipt accepted');}catch(DomainException){}
echo "PASS historical receipt attribution\n";
check(Reader::invoiceGraphMatches($group,null,$r,[$line(11)],'50.00'),'partial shared F1 retains full structural origin family');
$three=array_replace($group,['member_ids'=>[11,12,13]]);
check(!Reader::invoiceGraphMatches($three,null,$r,[$line(11)],'50.00'),'incomplete structural family cannot claim other members');
echo "PASS shared installment graph\n";

check(Reader::receiptAttribution(10000,['a'=>10000],['a'=>10000],0,10000)==='RECONCILED_ORIGINAL_LOTS','fully linked original receipt');
