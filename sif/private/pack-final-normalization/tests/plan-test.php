<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/plan.php';
$n=0;
function ok(bool $v,string $why):void{global $n;if(!$v)throw new RuntimeException($why);++$n;}
function rejected(callable $f,string $code):void{try{$f();}catch(DomainException $e){ok($e->getMessage()===$code,$code);return;}throw new RuntimeException('Expected '.$code);}
function row(int $id,string $a,string $p='0.00',string $state='0',string $obs='PACK|10'):array{
    return ['ID'=>(string)$id,'IDPAG'=>'1000','ANY'=>'2026','MES'=>'10','CURS'=>'C'.$id,'DATA_INSC'=>'2026-10-10 12:00:00',
      'DNI'=>'TEST','TIPUS_INSC'=>'P','STATE'=>$state,'A_PAGAR'=>$a,'PAGAMENT'=>$p,'FACTURA_RELACIONADA'=>null,
      'DATA_PAG'=>null,'FRACCIONAT'=>'0','OBSERVACIONS'=>$obs,'FORMA_PAGAMENT_PRESENT'=>'0'];
}
ok(PackFinalPlan::allocate(12000,[1=>9000,2=>7000])===[1=>6750,2=>5250],'agreed example');
ok(PackFinalPlan::allocate(100,[3=>100,1=>100,2=>100])===[1=>34,2=>33,3=>33],'tie order');
ok(PackFinalPlan::allocate(199,[1=>100,2=>100])===[1=>100,2=>99],'remainder');
rejected(fn()=>PackFinalPlan::cents('10.005'),'MONEY_INVALID');
rejected(fn()=>PackFinalPlan::cents('1e2'),'MONEY_INVALID');
rejected(fn()=>PackFinalPlan::cents(10.0),'MONEY_INVALID');
rejected(fn()=>PackFinalPlan::allocate(101,[1=>50,2=>50]),'PACK_PRICE_INVALID');
rejected(fn()=>PackFinalPlan::allocate(100,[1=>100]),'SCOPE_INVALID');
rejected(fn()=>PackFinalPlan::allocate(100,[1=>0,2=>100]),'BASE_INVALID');
ok(PackFinalPlan::allocate(999999999999,[1=>999999999999,2=>999999999999])===[1=>500000000000,2=>499999999999],'overflow-safe exact allocation');

$g=[row(1,'90.00'),row(2,'30.00'),row(3,'1.00','1.00','d')];$w=$g;$w[2]['A_PAGAR']='123.00';
$scope=PackFinalPlan::scope($g,$w);ok($scope['status']==='ACTIVE'&&count($scope['rows'])===2&&$scope['source_d']===1,'D ignored');
$r=PackFinalPlan::propose($scope['rows'],[1=>9000,2=>7000],12000,[],[]);
ok($r['status']==='CANDIDATE_COMMERCIAL_ONLY'&&$r['lines'][0]['after_a_pagar_cents']===6750&&$r['totals']['after_a_pagar_cents']===12000&&!$r['apply_authorized'],'commercial preview');
$w[0]['A_PAGAR']='91.00';rejected(fn()=>PackFinalPlan::scope($g,$w),'SOURCE_TARGET_DRIFT');
$h=[row(1,'90.00','0.00','C'),row(2,'30.00','0.00','X')];ok(PackFinalPlan::scope($h,$h)['status']==='PRESERVE_HISTORY','historical');
$h[] = row(3,'10.00');ok(PackFinalPlan::scope($h,$h)['status']==='REVIEW_HISTORICAL_MEMBERS','changed composition');
$d=[row(1,'5.00','0.00','D')];ok(PackFinalPlan::scope($d,$d)['status']==='EXCLUDED_DUPLICATES','duplicate only');
$mix=[row(1,'90.00'),row(2,'30.00')];$mix[1]['TIPUS_INSC']='G';$mix[1]['OBSERVACIONS']='';rejected(fn()=>PackFinalPlan::scope($mix,$mix),'MIXED_OR_DUPLICATED_COHORT');
$members=[1=>row(1,'90.00','90.00'),2=>row(2,'30.00','10.00')];
$r=PackFinalPlan::propose($members,[1=>9000,2=>7000],12000,[],['sif_relations'=>2]);
ok($r['status']==='REVIEW_FISCAL_OR_PAYMENT'&&$r['lines'][0]['proposed_pagament_cents']===6750&&$r['lines'][1]['proposed_pagament_cents']===3250,'ID ordered payment only proposal');
ok($r['totals']['before_pending_cents']===$r['totals']['after_pending_cents']&&$r['totals']['before_pagament_cents']===$r['totals']['proposed_pagament_cents'],'pending and payments conserved');
$members=[1=>row(1,'90.00','90.00'),2=>row(2,'30.00','70.00')];
$r=PackFinalPlan::propose($members,[1=>9000,2=>7000],12000,[],[]);
ok($r['lines'][1]['preserved_excess_cents']===4000&&$r['lines'][1]['proposed_pagament_cents']===9250&&$r['totals']['proposed_pagament_cents']===16000,'excess retained at original ID');
$members=[1=>row(1,'110.00','0.00','0','PACK|10 DESPESES GESTIÓ'),2=>row(2,'30.00')];
rejected(fn()=>PackFinalPlan::propose($members,[1=>9000,2=>7000],12000,[],[]),'FEE_EVIDENCE_REQUIRED');
$r=PackFinalPlan::propose($members,[1=>9000,2=>7000],12000,[1=>2000],[]);
ok($r['lines'][0]['after_a_pagar_cents']===8750&&$r['totals']['fees_cents']===2000&&$r['totals']['after_a_pagar_cents']===14000,'fee preserved outside allocation');
rejected(fn()=>PackFinalPlan::propose($members,[1=>9000,2=>7000],13000,[1=>2000],[]),'CONTRACT_TOTAL_NOT_PROVEN');
$members=[1=>row(1,'90.00','0.00','0','PACK|10 PACK_BASE|90.00'),2=>row(2,'30.00')];
ok(PackFinalPlan::propose($members,[1=>9000,2=>7000],12000,[],[])['status']==='REVIEW_CHECKOUT_SNAPSHOT','immutable checkout snapshot');
$members=[1=>row(1,'67.50'),2=>row(2,'52.50')];
ok(PackFinalPlan::propose($members,[1=>9000,2=>7000],12000,[],[])['status']==='ALREADY_NORMALIZED','idempotent no-change');
$members=[1=>row(1,'90.00','95.00'),2=>row(2,'30.00','0.00')];
rejected(fn()=>PackFinalPlan::propose($members,[1=>9000,2=>7000],12000,[],[]),'EXCESS_ATTRIBUTION_REVIEW');
$report=['format'=>'PROD_SIF_FINAL_RECONCILIATION_V1','status'=>'FINISHED','plan_chain_complete'=>true,'stable_two_passes'=>true,'expected_plans'=>7,
 'plans'=>array_map(static fn($n)=>['hash'=>hash('sha256',(string)$n)],range(1,7)),'assessment'=>'REVIEW_REQUIRED','go'=>'NO_GO','apply_authorized'=>false,'database_writes'=>0];
PackFinalPlan::audit($report,7);ok(true,'stable seven-plan report');
$short=$report;$short['expected_plans']=6;array_pop($short['plans']);rejected(fn()=>PackFinalPlan::audit($short,7),'FINAL_AUDIT_NOT_STABLE_COMPLETE');
$bad=$report;$bad['plans'][6]=$bad['plans'][5];rejected(fn()=>PackFinalPlan::audit($bad,7),'FINAL_AUDIT_NOT_STABLE_COMPLETE');
$bad=$report;$bad['plans'][6]=['hash'=>'wrong'];rejected(fn()=>PackFinalPlan::audit($bad,7),'FINAL_AUDIT_NOT_STABLE_COMPLETE');
$report['plan_chain_complete']=false;rejected(fn()=>PackFinalPlan::audit($report,7),'FINAL_AUDIT_NOT_STABLE_COMPLETE');
$members=[1=>row(1,'90.00','0.00','0','PACK|10 PACK_TOTAL|90 PACK_TOTAL|80'),2=>row(2,'30.00')];
rejected(fn()=>PackFinalPlan::propose($members,[1=>9000,2=>7000],12000,[],[]),'AMBIGUOUS_CHECKOUT_SNAPSHOT');
echo "PASS $n assertions\n";
