<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404);exit; }
require_once dirname(__DIR__).'/app/inc/Uc091GroupTierQuotePolicy.php';
require_once dirname(__DIR__).'/app/inc/Uc091GroupTierQuoteSeal.php';
$rows=[['ID_PREU'=>33,'NUM_ALUMN_MIN'=>3,'NUM_ALUMN_MAX'=>4,
 'PREU'=>'100.00','DATAI'=>'2026-01-01','DATAF'=>null]];
$quote=static fn(int $count=3,array $r=null):array => array_merge(
 Uc091GroupTierQuotePolicy::resolve(33,$count,'120.00','2026-01-01',null,
   $r??$rows,'2026-10-24 12:00:00'),
 ['edition'=>['course_code'=>'G01','year'=>2026,'month'=>'10','id_preu'=>33]]
);
$pass=0;$errors=[];
$test=static function(string $s,callable $fn)use(&$pass,&$errors):void {
 try{$fn();$pass++;}catch(Throwable $e){$errors[]=$s.': '.$e::class.' '.$e->getMessage();}
};
$assert=static function(bool $v,string $s):void {if(!$v)throw new RuntimeException($s);};
$reject=static function(callable $fn):void {
 try{$fn();}catch(InvalidArgumentException|DomainException $e){return;}
 throw new RuntimeException('Expected mismatch denial');
};
$ids=[101,102,103];
$sealed=Uc091GroupTierQuoteSeal::seal($quote(),$ids);
$test('accepted-consistent',static function()use($sealed,$quote,$ids){
 Uc091GroupTierQuoteSeal::assertCurrentMatches($sealed,$quote(),$ids);
});
$test('permutation-normalized',static function()use($sealed,$quote){
 Uc091GroupTierQuoteSeal::assertCurrentMatches($sealed,$quote(),[103,101,102]);
});
$test('same-hash-for-replay',static function()use($sealed,$quote,$ids,$assert){
 $assert($sealed===Uc091GroupTierQuoteSeal::seal($quote(),$ids),'Replay drift');
});
foreach (['A','B2','00'] as $edition) {
    $test('accepted-alphanumeric-edition-'.$edition,static function()use($quote,$ids,$edition,$assert){
        $q=$quote();$q['edition']['month']=$edition;
        $sealed=Uc091GroupTierQuoteSeal::seal($q,$ids);
        $assert($sealed['edition']['month']===$edition,'Original edition code was coerced');
    });
}
$rejectCases=[
 'member-replaced'=>static fn()=>Uc091GroupTierQuoteSeal::assertCurrentMatches($sealed,$quote(),[101,102,104]),
 'duplicate-members'=>static fn()=>Uc091GroupTierQuoteSeal::seal($quote(),[101,102,102]),
 'member-type-string'=>static fn()=>Uc091GroupTierQuoteSeal::seal($quote(),['101',102,103]),
 'member-zero'=>static fn()=>Uc091GroupTierQuoteSeal::seal($quote(),[0,102,103]),
 'member-count-too-low'=>static fn()=>Uc091GroupTierQuoteSeal::seal($quote(),[101,102]),
 'tamper-member'=>static function()use($sealed,$quote,$ids){$s=$sealed;$s['inscription_ids'][0]=100;Uc091GroupTierQuoteSeal::assertCurrentMatches($s,$quote(),$ids);},
 'tamper-original-quote-time'=>static function()use($sealed,$quote,$ids){$s=$sealed;$s['quoted_at']='2026-10-23 12:00:00';Uc091GroupTierQuoteSeal::assertCurrentMatches($s,$quote(),$ids);},
 'tamper-hash'=>static function()use($sealed,$quote,$ids){$s=$sealed;$s['snapshot_sha256']=str_repeat('0',64);Uc091GroupTierQuoteSeal::assertCurrentMatches($s,$quote(),$ids);},
 'tamper-total'=>static function()use($sealed,$quote,$ids){$q=$quote();$q['group_total']='301.00';Uc091GroupTierQuoteSeal::assertCurrentMatches($sealed,$q,$ids);},
 'tamper-base'=>static function()use($sealed,$quote,$ids){$q=$quote();$q['participant']['IMPORT_BASE']='130.00';Uc091GroupTierQuoteSeal::assertCurrentMatches($sealed,$q,$ids);},
 'tamper-pricing-hash'=>static function()use($sealed,$quote,$ids){$q=$quote();$q['pricing']['rule_hash']=str_repeat('a',64);Uc091GroupTierQuoteSeal::assertCurrentMatches($sealed,$q,$ids);},
 'invalid-long-edition'=>static function()use($quote,$ids){$q=$quote();$q['edition']['month']='AAA';Uc091GroupTierQuoteSeal::seal($q,$ids);},
 'invalid-non-ascii-edition'=>static function()use($quote,$ids){$q=$quote();$q['edition']['month']='é';Uc091GroupTierQuoteSeal::seal($q,$ids);},
 'invalid-old-academic-year'=>static function()use($quote,$ids){$q=$quote();$q['edition']['year']=1999;Uc091GroupTierQuoteSeal::seal($q,$ids);},
 'invalid-next-century-year'=>static function()use($quote,$ids){$q=$quote();$q['edition']['year']=2200;Uc091GroupTierQuoteSeal::seal($q,$ids);},
 'tamper-edition'=>static function()use($sealed,$quote,$ids){$q=$quote();$q['edition']['month']='11';Uc091GroupTierQuoteSeal::assertCurrentMatches($sealed,$q,$ids);},
 'false-discount'=>static function()use($sealed,$quote,$ids){$q=$quote();$q['participant']['DESC_IMPORT']='19.00';Uc091GroupTierQuoteSeal::assertCurrentMatches($sealed,$q,$ids);},
 'wrong-pricing-id'=>static function()use($sealed,$quote,$ids){$q=$quote();$q['edition']['id_preu']=34;Uc091GroupTierQuoteSeal::assertCurrentMatches($sealed,$q,$ids);},
 'added-member-after-quote'=>static fn()=>Uc091GroupTierQuoteSeal::seal($quote(),[101,102,103,104]),
 'changed-rate'=>static function()use($sealed,$quote,$ids,$rows){$r=$rows;$r[0]['PREU']='95.00';Uc091GroupTierQuoteSeal::assertCurrentMatches($sealed,$quote(3,$r),$ids);},
];
foreach($rejectCases as $name=>$fn)$test('reject-'.$name,static fn()=>$reject($fn));
echo json_encode(['scope'=>'UC091_QUOTE_FROZEN_MEMBERSHIP_PURE','passed'=>$pass,
 'failed'=>count($errors),'errors'=>$errors,'sql'=>'NOT_EXECUTED','redsys'=>'NOT_EXECUTED'],
 JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR),PHP_EOL;
exit($errors===[]?0:1);
