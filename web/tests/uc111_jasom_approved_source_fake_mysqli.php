<?php

declare(strict_types=1);

/** Real factory/person/price/context, with explicit synthetic tax authority ONLY. */
// The actual fiscal registry is tested separately. This substitute is never
// installed in production; it permits testing composition before VAT is known.
final class Uc111JasomFiscalPolicy {
    public static function currentOrNull():?array {return self::record();}
    public static function record():array {return ['course'=>'JASOM','regime'=>'EXEMPT','rate'=>'0.00',
        'exemption_reason'=>'E1','decision_ref'=>'SYNTHETIC_NOT_APPROVED','rule_version'=>'OFFLINE_ONLY'];}
    public static function validate(array $row):array {
        if($row!==self::record()) {
            $left=$row;$right=self::record();ksort($left);ksort($right);
            if($left!==$right)throw new RuntimeException('UC111_STAGE_FISCAL_POLICY_UNAVAILABLE',503);
        }
        return $row;
    }
    public static function taxSnapshot(array $row):array {self::validate($row);return ['regime'=>'EXEMPT','rate'=>'0.00','tax_amount'=>'0.00','exemption_reason'=>'E1'];}
    public static function verificationHash(array $row):string {self::validate($row);return hash('sha256','synthetic-not-fiscal-approval');}
}
require __DIR__.'/support/Uc111JasomPriceFixtures.php';
require dirname(__DIR__).'/inc/Uc111JasomApprovedSourceFactory.php';
$pass=0;
function sourceCheck(bool $ok,string $name):void {global $pass;if(!$ok)throw new RuntimeException('FAIL '.$name);++$pass;}
function sourceDenied(callable $fn,string $name):void {
    try {$fn();}catch(RuntimeException $error){sourceCheck(str_starts_with($error->getMessage(),'UC111_'),$name);return;}
    throw new RuntimeException('Unsafe approval '.$name);
}
$db=new mysqli([['rows'=>[['100.00','2026-01-01',null]]],['rows'=>[['80.00']]]]);
$approved=CourseRegistrationPriceGuard::validate($db,12,'JASOM','30','10','12345678Z','N',[
    'tipusDescompte'=>'5','checkDiscapacitat'=>'1','preuCar'=>'100.00','preuDescompte'=>'80.00',
]);
$json=Uc111JasomCommercialPriceSnapshot::freeze($approved,77,90,2026,'10',Uc111JasomFiscalPolicy::record());
$fp=hash('sha256','uc111:stage-intent:v1|77|90');
$person=[77,90,'12345678Z','JASOM',0,0,'CURS','COMMITTED',90,'DNI','ES'];
$price=['77',$fp,$json,90,'JASOM','80.00',5,2026,'10'];
$db=new mysqli([['rows'=>[$person]],['rows'=>[$price]],['rows'=>[$person]],['rows'=>[$price]]]);
$source=Uc111JasomApprovedSourceFactory::create($db);
$context=$source->resolve($db,77,90,$fp);
$checked=Uc111JasomStageTrustedContext::validate($context,77,90,$fp);
sourceCheck($checked['party_key']==='legacy-dni-sha256:'.hash('sha256','12345678Z'),'real persisted person composes');
sourceCheck($checked['price']['gross_amount']==='100.00'&&$checked['price']['discount_amount']==='20.00'
    &&$checked['price']['net_amount']==='80.00','full original commercial quote');
sourceCheck($checked['price']['tax_snapshot']===Uc111JasomFiscalPolicy::taxSnapshot(Uc111JasomFiscalPolicy::record()),'only independently supplied tax authority');
sourceCheck($checked['price']['price_source_ref']==='WEB:JASOM:77:'.hash('sha256',$json),'exact stored bytes source');
$again=$source->resolve($db,77,90,$fp);
sourceCheck($context===$again,'independent reread stable');
sourceCheck(array_reduce($db->statements,static fn($ok,$st)=>$ok&&$st->closed,true),'all actual SQL readers close');
sourceDenied(static fn()=>$source->resolve(new mysqli(),77,90,$fp),'dedicated connection cannot be replaced');
$noPolicy=Uc111JasomCommercialPriceSnapshot::freeze($approved,77,90,2026,'10');
$partial=$price;$partial[2]=$noPolicy;
$db=new mysqli([['rows'=>[$person]],['rows'=>[$partial]]]);$source=Uc111JasomApprovedSourceFactory::create($db);
sourceDenied(static fn()=>$source->resolve($db,77,90,$fp),'today policy never backfills old unconfirmed quote');
foreach([[5=>'79.00'],[2=>null],[8=>'11']] as $change) {
    $db=new mysqli([['rows'=>[$person]],['rows'=>[array_replace($price,$change)]]]);
    $source=Uc111JasomApprovedSourceFactory::create($db);
    sourceDenied(static fn()=>$source->resolve($db,77,90,$fp),'changed or absent price');
}
$zeroDb=new mysqli([['rows'=>[['100.00','2026-01-01',null]]]]);
$zero=CourseRegistrationPriceGuard::validate($zeroDb,12,'JASOM','30','10','12345678Z','S',[
    'tipusDescompte'=>'0','preuCar'=>'100.00','preuDescompte'=>'0.00',
]);
$zeroJson=Uc111JasomCommercialPriceSnapshot::freeze($zero,77,90,2026,'10',Uc111JasomFiscalPolicy::record());
$zeroRow=$price;$zeroRow[2]=$zeroJson;$zeroRow[5]='0.00';$zeroRow[6]=0;
$db=new mysqli([['rows'=>[$person]],['rows'=>[$zeroRow]]]);$source=Uc111JasomApprovedSourceFactory::create($db);
sourceDenied(static fn()=>$source->resolve($db,77,90,$fp),'capturing a zero quote cannot bypass the existing payable-context gate');
echo "UC111 real source factory composition: {$pass} PASS / 0 FAIL; synthetic tax authority, no DB/PAY.\n";
