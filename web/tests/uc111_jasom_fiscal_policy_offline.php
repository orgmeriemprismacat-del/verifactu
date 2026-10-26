<?php

declare(strict_types=1);
if (class_exists('mysqli',false)) {fwrite(STDERR,"Requires php -n\n");exit(2);}
if (!class_exists('mysqli',false)) {class mysqli {public int $reads=0;}}
require dirname(__DIR__).'/inc/Uc111JasomApprovedSourceFactory.php';
$pass=0;
function policyCheck(bool $ok,string $name):void {global $pass;if(!$ok)throw new RuntimeException('FAIL '.$name);++$pass;}
function policyDenied(callable $fn):void {
    try {$fn();}catch(RuntimeException $error){policyCheck($error->getMessage()==='UC111_STAGE_FISCAL_POLICY_UNAVAILABLE','explicit fiscal refusal');return;}
    throw new RuntimeException('Unapproved policy accepted');
}
$current=Uc111JasomFiscalPolicy::currentOrNull();
policyCheck(Uc111JasomApprovedSourceFactory::isAvailable()===($current!==null),'readiness reflects real approved data');
$db=new mysqli();
if ($current===null) {
    policyDenied(static fn()=>Uc111JasomApprovedSourceFactory::create($db));
    policyCheck($db->reads===0,'missing policy fails before DB use');
} else {
    policyCheck(Uc111JasomApprovedSourceFactory::create($db) instanceof Uc111JasomStageTrustedContextSource,'configured factory composes source');
    policyCheck(Uc111JasomFiscalPolicy::validate($current)===$current,'configured policy verifies');
}
$forged=['course'=>'JASOM','regime'=>'EXEMPT','rate'=>'0.00','exemption_reason'=>'E1',
    'decision_ref'=>'NO_APPROVAL_TEST','rule_version'=>'synthetic'];
policyDenied(static fn()=>Uc111JasomFiscalPolicy::validate($forged));
policyDenied(static fn()=>Uc111JasomFiscalPolicy::taxSnapshot($forged));
policyDenied(static fn()=>Uc111JasomFiscalPolicy::verificationHash($forged));
foreach([[],['approved'=>true],['decision_ref'=>'VERIFIED']] as $row)policyDenied(static fn()=>Uc111JasomFiscalPolicy::validate($row));
echo "UC111 actual fiscal policy/factory availability: {$pass} PASS / 0 FAIL; no invented tax policy or DB.\n";
