<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli') {http_response_code(404);exit(2);}
require __DIR__.'/../app/IntranetConsultaInformacioEdit.php';
require __DIR__.'/../app/IntranetConsultaInformacioFields.php';
function check(bool $ok,string $why): void { if (!$ok) throw new RuntimeException($why); }
function rejects(callable $fn,int $code):void {
    try { $fn(); } catch(RuntimeException $e) {check($e->getCode()===$code,'incorrect status');return;}
    throw new RuntimeException('unexpected acceptance');
}
$id=17;$dni='TEST-ID';$row=[$id,2026,'12','AB','A','1',0,123,'',null,0,null];
$p=IntranetConsultaInformacioEdit::plan($id,$dni,['observacions_humanes'=>['old'=>null,'value'=>'Seguiment humà'] ],$row);
check(str_contains($p['sql'],'BINARY i.DNI=BINARY ?'),'exact ID/DNI');
check(str_contains($p['sql'],'i.`INSC CURS`') && str_contains($p['sql'],'i.`GENERAT`'),'lifecycle CAS');
check(substr_count($p['sql'],'?')===count($p['params']),'bind count');
check(strlen($p['types'])===count($p['params']),'type count');
$p=IntranetConsultaInformacioEdit::plan($id,$dni,['nom'=>['old'=>'Nom','value'=>'Nou'],'observacions_humanes'=>['old'=>null,'value'=>'Nota'] ],$row);
check(str_contains($p['sql'],'i.`NOM` = ?'),'combined edit');
check($p['params'][0]==='Nou' && $p['params'][1]==='Nota','write ordering');
foreach(['observacions','GENERAT','certificat','idpag','pagament','dni','correu'] as $field)
    rejects(fn()=>IntranetConsultaInformacioEdit::plan($id,$dni,[$field=>['old'=>'a','value'=>'b']],$row),422);
rejects(fn()=>IntranetConsultaInformacioEdit::plan($id,$dni,['observacions_humanes'=>['old'=>null,'value'=>'PACK|100']],$row),422);
rejects(fn()=>IntranetConsultaInformacioEdit::plan($id,$dni,['observacions_humanes'=>['old'=>'stale','value'=>'new']],$row),409);
rejects(fn()=>IntranetConsultaInformacioEdit::plan($id+1,$dni,['observacions_humanes'=>['old'=>null,'value'=>'new']],$row),422);
rejects(fn()=>IntranetConsultaInformacioEdit::plan($id,$dni,['comentaris'=>['old'=>'RID|1','value'=>'new']],$row),422);
check(IntranetConsultaInformacioFields::followup([['seguiment'=>'A'],['seguiment'=>'B']])==="A\nB",'ordered follow-up');
check(str_contains(IntranetConsultaInformacioFields::followup([]),'No consta'),'no evidence');
check(str_contains(IntranetConsultaInformacioFields::followup(array_fill(0,101,['seguiment'=>'x'])),'no disponible'),'bounded history');
if (function_exists('sodium_crypto_aead_xchacha20poly1305_ietf_encrypt')) {
    [$fields,$nonce,$cipher]=IntranetConsultaInformacioEdit::envelope(str_repeat('a',32),str_repeat('b',32),'actor',$id,$dni,$p);
    check(strlen($nonce)===48 && !str_contains($cipher,'Nota'),'encrypted audit');
}
echo "OK Consulta informació edit planner\n";
$cert=IntranetConsultaInformacioCertificate::class;
check($cert::eligible($row),'active unissued record eligible for review');
check($cert::result($row,'failed')==='no aprovat','existing failed outcome rule');
check($cert::result($row,'passed')===null,'no unneeded write for passed');
$failed=$row;$failed[8]='no aprovat';
check($cert::result($failed,'passed')==='','existing passed outcome rule');
check($cert::result($failed,'unknown')===null,'no inferred grade');
foreach ([5=>['X','C','0','D','M'],6=>[1,2,null],9=>['12/12/2026 (D)','Nota: anterior'],10=>[1,null],8=>['no aprovat (històric)','Convalidat']] as $column=>$values) {
    foreach ($values as $value) {
        $blocked=$row;$blocked[$column]=$value;
        check(!$cert::eligible($blocked),'historical/ambiguous state may not change result');
        check($cert::result($blocked,'failed')===null,'blocked transition');
    }
}
check(!$cert::eligible(array_replace($row,[7=>''])),'missing user');
echo "OK Consulta informació certificate transition policy\n";
