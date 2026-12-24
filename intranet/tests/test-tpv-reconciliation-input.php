<?php
declare(strict_types=1);
require __DIR__.'/../app/IntranetTpvReconciliationInput.php';
function check(bool $ok): void { if (!$ok) throw new RuntimeException('Test failed'); }
$r=['record'=>2,'status'=>'PARSED','eur_cents'=>105,'type'=>'AUTHORIZATION','order'=>'00001234','date'=>'2026-12-24','holder'=>'private'];
$id=str_repeat('a',32);
$a=IntranetTpvReconciliationInput::build(['rows'=>[$r,['status'=>'IGNORED']]],$id);
check($a['payload']['rows'][0]['amount']==='1.05');
check($a['payload']['rows'][0]['ds_order']==='00001234');
check(!isset($a['payload']['rows'][0]['holder']));
check(count($a['excluded'])===1);
check($a===IntranetTpvReconciliationInput::build(['rows'=>[$r,['status'=>'IGNORED']]],$id));
check($a['payload']['idempotency_key']!==IntranetTpvReconciliationInput::build(['rows'=>[$r]],str_repeat('b',32))['payload']['idempotency_key']);
check(IntranetTpvReconciliationInput::build(['rows'=>[]],$id)['payload']===null);
$rows=[]; for($i=1;$i<=5001;$i++){ $r['record']=$i; $rows[]=$r; }
try { IntranetTpvReconciliationInput::build(['rows'=>$rows],$id); throw new RuntimeException('Expected limit'); } catch(InvalidArgumentException $e) {}
echo "OK\n";
