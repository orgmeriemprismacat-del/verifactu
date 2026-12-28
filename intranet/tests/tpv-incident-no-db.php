<?php
declare(strict_types=1);
require __DIR__.'/../app/IntranetTpvIncident.php';
function check(bool $ok,string $name): void { if (!$ok) throw new RuntimeException($name); }
function denied(callable $f,int $code): void {
    try { $f(); } catch (Throwable $e) { check($e->getCode()===$code,'wrong error'); return; }
    throw new RuntimeException('expected rejection');
}
$session=['dev_csrf'=>'fixture-login'];$rows=[];
foreach (['HISTORICAL','MATCHED','IGNORED','REVIEW','MISSING_SOURCE','SIF_UNAVAILABLE','DUPLICATE','CONFLICT','INCOMPLETE','POSSIBLE_MATCH'] as $i=>$status)
    $rows[]=['record'=>$i+2,'status'=>$status,'holder'=>'TEST','order'=>'000000000001','concept'=>'<script>test</script>',
        'type'=>'AUTHORIZATION','eur_cents'=>8000,'legacy_status'=>'ORDER_CANDIDATE','sif_status'=>'MISSING_SOURCE','reasons'=>['NO_SIF_MOVEMENT']];
$result=['rows'=>$rows,'sif_available'=>false,'history_available'=>true,'sif_diagnostic'=>['code'=>'TPV_PAY_QUERY','reference'=>'0123456789abcdef','http_status'=>503]];
IntranetTpvIncident::remember($session,'secretaria',$result,1000);
$tokens=array_column($result['rows'],'incident_token');
check(count(array_unique($tokens))===count($rows),'all rows eligible');
$calls=0;$deliver=function(array $mail)use(&$calls):string{
    $calls++;
    check($mail['recipient']==='suport.informatic@prisma.cat','fixed recipient');
    check(str_contains($mail['html'],'HISTORICAL')&&str_contains($mail['html'],'ORDER_CANDIDATE')&&str_contains($mail['html'],'MISSING_SOURCE'),'source facts');
    check(str_contains($mail['html'],'TPV_PAY_QUERY')&&str_contains($mail['html'],'80,00 €'),'diagnostics and amount');
    check(str_contains($mail['html'],'&lt;script&gt;')&&!str_contains($mail['html'],'<script>'),'escape CSV');
    check(str_contains($mail['html'],'&lt;b&gt;revisar&lt;/b&gt;'),'escape observations');
    check(preg_match('/^Incidència Analitzador TPV · Només a GESTIÓ · [a-f0-9]{16}$/D',$mail['subject'])===1,'triage subject');
    check(str_contains($mail['html'],'No hi ha moviment corresponent al SIF'),'readable reason');
    check(strpos($mail['html'],'Observacions de Secretaria')<strpos($mail['html'],'Operació comunicada'),'observations first');
    check(strpos($mail['html'],'Comprovacions')<strpos($mail['html'],'Informació tècnica per a suport'),'technical section last');
    return 'sent';
};
denied(fn()=>IntranetTpvIncident::report($session,'other',$tokens[0],'',$deliver,1001),409);
denied(fn()=>IntranetTpvIncident::report($session,'secretaria',str_repeat('a',32),'',$deliver,1001),409);
denied(fn()=>IntranetTpvIncident::report($session,'secretaria',$tokens[0],str_repeat('a',2001),$deliver,1001),422);
$x=IntranetTpvIncident::report($session,'secretaria',$tokens[0],'<b>revisar</b>',$deliver,1001);
check($x['status']==='sent','sent');
check(IntranetTpvIncident::report($session,'secretaria',$tokens[0],'changed',$deliver,1002)===$x&&$calls===1,'dedup');
check(IntranetTpvIncident::report($session,'secretaria',$tokens[1],'',fn()=> 'blocked',1002)['status']==='blocked','blocked');
$uncertain=IntranetTpvIncident::report($session,'secretaria',$tokens[1],'',fn()=> 'review',1003);
check($uncertain['status']==='review','uncertain');
check(IntranetTpvIncident::report($session,'secretaria',$tokens[1],'',fn()=>throw new Exception('must not send'),1004)===$uncertain,'uncertain dedup');
foreach (array_slice($tokens,2) as $token) check(IntranetTpvIncident::report($session,'secretaria',$token,'',fn()=> 'sent',1901)['status']==='sent','any row');
check(IntranetTpvIncident::report($session,'secretaria',$tokens[0],'',$deliver,2000)===$x&&$calls===1,'same session after old TTL');
$session['dev_csrf']='new-login';
denied(fn()=>IntranetTpvIncident::report($session,'secretaria',$tokens[0],'',$deliver,2001),409);
$session['dev_csrf']='fixture-login';
IntranetTpvIncident::remember($session,'secretaria',$result,2002);
denied(fn()=>IntranetTpvIncident::report($session,'secretaria',$tokens[0],'',$deliver,2003),409);
$tokens=array_column($result['rows'],'incident_token');
IntranetTpvIncident::clear($session);
denied(fn()=>IntranetTpvIncident::report($session,'secretaria',$tokens[0],'',$deliver,1001),409);
echo "PASS incidence all statuses, actor/session binding/reanalysis, fixed destination, escaping, dedup and SMTP states\n";
