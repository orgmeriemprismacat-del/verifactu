<?php
declare(strict_types=1);
require __DIR__.'/../app/FiscalProvinceProposal.php';
$check=static function(bool $ok):void{if(!$ok)throw new RuntimeException('Fiscal province proposal contract');};
for($n=1;$n<=52;$n++)$check(FiscalProvinceProposal::suggest('ES',sprintf('%02d001',$n))!=='');
foreach(['99999','00000','1700',"17486\n",'１７４８６','17A86',17486,null] as $cp)$check(FiscalProvinceProposal::suggest('ES',$cp)==='');
$check(FiscalProvinceProposal::suggest('FR','17486')==='');
$check(FiscalProvinceProposal::suggest(' es ',' 17486 ')==='Girona');
$draft=['country'=>'ES','cp'=>'17486','province'=>''];
$check(FiscalProvinceProposal::editableDraft($draft)['province']==='Girona' && $draft['province']==='');
foreach(['Barcelona','\x00',17,[]] as $province){$stored=array_replace($draft,['province'=>$province]);$check(FiscalProvinceProposal::editableDraft($stored)===$stored);}
$check(FiscalProvinceProposal::editableDraft(array_replace($draft,['country'=>'FR']))['province']==='');
echo "Fiscal province proposal: PHP PASS\n";
