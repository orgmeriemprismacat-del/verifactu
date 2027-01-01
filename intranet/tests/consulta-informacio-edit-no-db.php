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
$postal=['pais_domicili'=>'CA','cp'=>'K1A 0B1','poblacio'=>'Ottawa'];
$address=IntranetConsultaInformacioPostal::plan($postal,['poblacio'=>['old'=>'Ottawa','value'=>'Montréal']]);
check($address['new']===['Montréal'] && count($address['old'])===3,'full postal CAS and Unicode');
$legacyPostal=['pais_domicili'=>null,'cp'=>'08001','poblacio'=>'Barcelona'];
rejects(fn()=>IntranetConsultaInformacioPostal::plan($legacyPostal,['cp'=>['old'=>'08001','value'=>'08002']]),422);
$p=IntranetConsultaInformacioEdit::plan($id,$dni,['pais_domicili'=>['old'=>null,'value'=>'ES'],'nom'=>['old'=>'Nom','value'=>'Nou']],$row,$legacyPostal);
check(count($p['params'])===substr_count($p['sql'],'?'),'postal + personal CAS bind count');
check($p['effects']['pais_domicili']['after']==='ES'&&$p['effects']['nom']['after']==='Nou','actual normalized effect');
if(function_exists('sodium_crypto_aead_xchacha20poly1305_ietf_encrypt')) {
    $secret=str_repeat('a',32);$request=str_repeat('b',32);
    [$fields,$nonce,$cipher]=IntranetConsultaInformacioEdit::envelope($secret,$request,'actor',$id,$dni,$p);
    $opened=IntranetConsultaInformacioEdit::openEnvelope($secret,$request,'actor',$id,'[ "nom", "pais_domicili" ]',$nonce,$cipher);
    check($opened['effects']===$p['effects'],'canonical JSON audit decrypt');
    rejects(fn()=>IntranetConsultaInformacioEdit::openEnvelope($secret,$request,'other',$id,$fields,$nonce,$cipher),503);
}
echo "OK Consulta informació postal and audit review policy\n";

$verified=['nom'=>'Nom','cognoms'=>null];
$editable=['fields'=>[['key'=>'nom','editable'=>true,'value'=>'Nom'],['key'=>'cognoms','editable'=>true,'value'=>null]]];
check(IntranetConsultaInformacioEdit::matchesPersonalSnapshot($editable,$verified),'exact editor snapshot');
$wrong=$editable;$wrong['fields'][0]['value']='Altres';
check(!IntranetConsultaInformacioEdit::matchesPersonalSnapshot($wrong,$verified),'reject different identity fields');
$duplicate=$editable;$duplicate['fields'][1]=$duplicate['fields'][0];
check(!IntranetConsultaInformacioEdit::matchesPersonalSnapshot($duplicate,$verified),'reject duplicate/missing source fields');
$readonly=$editable;$readonly['fields'][0]=['key'=>'nom','editable'=>false,'value'=>null];
check(IntranetConsultaInformacioEdit::matchesPersonalSnapshot($readonly,$verified),'read-only historical values never become editable');
echo "OK Consulta informació exact snapshot policy\n";

$unchangedName=['nom'=>['old'=>'Nom','value'=>'Nom ']];
$changedNote=['observacions_humanes'=>['old'=>null,'value'=>'Nota nova']];
$unchangedAddress=['poblacio'=>['old'=>'Ottawa','value'=>'Ottawa']];
$combined=IntranetConsultaInformacioEdit::plan($id,$dni,$unchangedName+$unchangedAddress+$changedNote,$row,$postal);
check($combined['fields']===['observacions_humanes'] && $combined['changes']===$changedNote,'only effective changes audited');
check(array_keys($combined['effects'])===['observacions_humanes'],'only changed note recorded');
check(substr_count($combined['sql'],'?')===count($combined['params']) && strlen($combined['types'])===count($combined['params']),'mixed no-op bindings');
rejects(fn()=>IntranetConsultaInformacioEdit::plan($id,$dni,$unchangedName+$unchangedAddress,$row,$postal),422);
rejects(fn()=>IntranetConsultaInformacioEdit::plan($id,$dni,['nom'=>['old'=>'Nom','value'=>'']]+$changedNote,$row,$postal),422);
rejects(fn()=>IntranetConsultaInformacioEdit::plan($id,$dni,['poblacio'=>['old'=>'Altra','value'=>'Ottawa']]+$changedNote,$row,$postal),409);
echo "OK Consulta informació mixed normalized changes\n";

// A pre-migration WEB schema does not expose a writable human-note field.
check(str_contains(IntranetConsultaInformacioEdit::exactSql(false),'NULL AS OBSERVACIONS_HUMANES'),'optional field has a stable positional read');
check(!str_contains(IntranetConsultaInformacioEdit::exactSql(true),'NULL AS OBSERVACIONS_HUMANES'),'present field read exactly');
$legacyPlan=IntranetConsultaInformacioEdit::plan($id,$dni,['nom'=>['old'=>'Nom','value'=>'Nou']],$row,null,false);
check(!str_contains($legacyPlan['sql'],'OBSERVACIONS_HUMANES'),'no absent column in CAS');
check(str_contains($legacyPlan['sql'],'i.`INSC CURS`') && str_contains($legacyPlan['sql'],'i.`GENERAT`'),'mandatory lifecycle CAS retained');
check(substr_count($legacyPlan['sql'],'?')===count($legacyPlan['params']),'schema-specific bind count');
rejects(fn()=>IntranetConsultaInformacioEdit::plan($id,$dni,$changedNote,$row,null,false),422);
echo "OK Consulta informació optional schema
";

check(str_contains(IntranetConsultaInformacioEdit::exactSql(false,false),'NULL AS correu_curs_superat'),'missing certificate marker has explicit alias');
$ordinary=IntranetConsultaInformacioEdit::plan($id,$dni,['nom'=>['old'=>'Nom','value'=>'Nou']],$row,null,false,false);
check(!str_contains($ordinary['sql'],'correu_curs_superat') && !str_contains($ordinary['sql'],'OBSERVACIONS_HUMANES'),'absent fields excluded only');
check(str_contains($ordinary['sql'],'i.`INSC CURS`') && str_contains($ordinary['sql'],'i.`GENERAT`'),'lifecycle CAS retained');
check(substr_count($ordinary['sql'],'?')===count($ordinary['params']),'optional certificate bind count');
rejects(fn()=>IntranetConsultaInformacioEdit::plan($id,$dni,['obs_cert'=>['old'=>null,'value'=>'Nota']],$row,null,false,false),422);
rejects(fn()=>IntranetConsultaInformacioEdit::plan($id,$dni,[$cert::FIELD=>['old'=>'','value'=>'no aprovat']],$row,null,false,false),422);
echo "OK Consulta informació optional certificate evidence\n";

$keys=array_keys(IntranetStudentPersonalEditor::fields('enrollment'));
$values=array_fill_keys($keys,null);
$projection=IntranetStudentPersonalEditor::snapshotFromExactValues('enrollment',42,$values);
check($projection['id']==='42' && IntranetConsultaInformacioEdit::matchesPersonalSnapshot($projection,$values),'exact pure field projection without unrelated connection');
check(!in_array('discount',array_column($projection['fields'],'key'),true),'no monetary/discount writer in shared editor');
try { IntranetStudentPersonalEditor::snapshotFromExactValues('enrollment',42,$values+['A_PAGAR'=>'100']);throw new LogicException('scope accepted'); }
catch(RuntimeException $e){ check($e->getCode()===503,'unexpected monetary column rejected'); }
$sentinel=new RuntimeException('private internal example',503);
$wrapped=IntranetConsultaInfoEditUnavailable::wrap('AUDIT_JOURNAL',$sentinel);
check($wrapped instanceof IntranetConsultaInfoEditUnavailable&&$wrapped->stage==='AUDIT_JOURNAL'&&$wrapped->getCode()===503&&!str_contains($wrapped->getMessage(),'private internal example'),'private stage safe');
check(IntranetConsultaInfoEditUnavailable::wrap('EXACT_ROW',new RuntimeException('conflict',409))->getCode()===409,'conflict remains conflict');
$unknown=IntranetConsultaInfoEditUnavailable::wrap('untrusted raw stage',$sentinel);
check($unknown instanceof IntranetConsultaInfoEditUnavailable&&$unknown->stage==='UNKNOWN','unknown stage redacted');
echo "OK exact editor projection and stage diagnostics\n";

foreach (['CONFIG_MISSING','ENVIRONMENT','CONNECTION','SESSION','TABLE_ENGINE','SCHEMA_SELECT','SCHEMA_INSERT','SCHEMA_UPDATE'] as $stage) {
    $error=new IntranetStudentAuditJournalUnavailable($stage,new RuntimeException('private example'));
    $wrapped=IntranetConsultaInfoEditUnavailable::wrap('AUDIT_JOURNAL',$error);
    check($wrapped instanceof IntranetConsultaInfoEditUnavailable && $wrapped->stage==='AUDIT_JOURNAL_'.$stage && $wrapped->getCode()===503 && !str_contains($wrapped->getMessage(),'private example'),'safe journal readiness stage');
}
echo "OK journal readiness stages\n";

$guardDenial=new RuntimeException('Legacy economic or unqualified SQL blocked; use the authorized SIF operation',409);
foreach (['WRITER_CONFIG','WRITER_CONNECTION','WRITER_SESSION'] as $stage) {
    $failure=IntranetConsultaInfoEditUnavailable::wrap($stage,$guardDenial);
    check($failure instanceof IntranetConsultaInfoEditUnavailable && $failure->stage==='WRITER_SCOPE' && $failure->getCode()===503,'writer denial is technical, never retry as a stale row');
}
$realConflict=new RuntimeException('La matrícula ha canviat',409);
check(IntranetConsultaInfoEditUnavailable::wrap('WRITER_CONNECTION',$realConflict)===$realConflict,'unrelated conflict unchanged');
check(IntranetConsultaInfoEditUnavailable::wrap('EXACT_ROW',$guardDenial)===$guardDenial,'no blanket legacy guard change');
require_once __DIR__.'/../app/IntranetPaymentNoteAudit.php';
$read=static fn(array $env):callable=>static fn(string $k)=>$env[$k]??false;
$paymentChanges=['pag_observacions'=>['old'=>null,'value'=>'Note']];
$paymentPlan=IntranetStudentPersonalEditor::plan('payment',42,'TEST',$paymentChanges);
$req=str_repeat('b',32);$actor='test_actor';$root=str_repeat('r',32);$legacy=str_repeat('p',32);
$env=['SIF_ENV'=>'development','INTRA_CONSULTA_INFO_EDIT_AUDIT_SECRET'=>$root];
$v1=IntranetPaymentNoteAudit::evidence($req,$actor,42,$paymentChanges,$paymentPlan,$read(['INTRA_PAYMENT_AUDIT_SECRET'=>$legacy]+$env));
check($v1===[json_encode(array_keys($paymentChanges),JSON_THROW_ON_ERROR),hash_hmac('sha256',json_encode([$req,$actor,42,$paymentPlan],JSON_THROW_ON_ERROR),$legacy)],'V1 byte-for-byte unchanged and explicit key preferred');
$v2=IntranetPaymentNoteAudit::evidence($req,$actor,42,$paymentChanges,$paymentPlan,$read($env));
check(json_decode($v2[0],true)===['digest_version'=>2,'fields'=>array_keys($paymentChanges)],'V2 carries version inside existing journal JSON without DDL');
check($v2[1]===hash_hmac('sha256',json_encode(['PAYMENT_NOTE_V2',$req,$actor,42,array_keys($paymentChanges),$paymentPlan],JSON_THROW_ON_ERROR),hash_hmac('sha256','intranet-payment-note-audit/v2',$root,true)),'domain-separated V2 MAC');
check($v2[1]!==$v1[1],'derived key is separate from original payment secret and V1 payload');
check(IntranetPaymentNoteAudit::evidence($req,$actor,42,$paymentChanges,$paymentPlan,$read(['INTRA_PAYMENT_AUDIT_SECRET'=>'']+$env))===$v2,'blank setting is absent, same deterministic V2 evidence');
check(IntranetPaymentNoteAudit::evidence($req,$actor,43,$paymentChanges,$paymentPlan,$read($env))[1]!==$v2[1],'V2 binds enrollment');
check(IntranetPaymentNoteAudit::evidence($req,'another_actor',42,$paymentChanges,$paymentPlan,$read($env))[1]!==$v2[1],'V2 binds actor');
foreach ([['INTRA_PAYMENT_AUDIT_SECRET'=>'short']+$env,['SIF_ENV'=>'production','INTRA_CONSULTA_INFO_EDIT_AUDIT_SECRET'=>$root],['SIF_ENV'=>'development','SIF_LEGACY_INTRANET_DB_PASSWORD'=>$root],['SIF_ENV'=>'development','INTRA_CONSULTA_INFO_EDIT_AUDIT_SECRET'=>'short'],[]] as $invalid) {
    try {IntranetPaymentNoteAudit::evidence($req,$actor,42,$paymentChanges,$paymentPlan,$read($invalid));throw new LogicException('invalid key accepted');}
    catch(IntranetConsultaInfoEditUnavailable $failure){check($failure->stage==='PAYMENT_AUDIT_SECRET'&&$failure->getCode()===503,'invalid explicit key, environment or root fail closed');}
}
$oldEnv=[];foreach(['SIF_ENV','INTRA_PAYMENT_AUDIT_SECRET','INTRA_CONSULTA_INFO_EDIT_AUDIT_SECRET'] as $name)$oldEnv[$name]=getenv($name);
try {
    putenv('SIF_ENV=development');putenv('INTRA_PAYMENT_AUDIT_SECRET');putenv('INTRA_CONSULTA_INFO_EDIT_AUDIT_SECRET='.$root);
    IntranetPaymentNoteAudit::assertConfigured();
    putenv('INTRA_PAYMENT_AUDIT_SECRET=short');
    rejects(fn()=>IntranetPaymentNoteAudit::assertConfigured(),503);
    putenv('INTRA_PAYMENT_AUDIT_SECRET='.$legacy);IntranetPaymentNoteAudit::assertConfigured();
} finally {foreach($oldEnv as $name=>$value)putenv($value===false?$name:$name.'='.$value);}
echo "OK versioned payment evidence and actual readiness key selection\n";

check(class_exists(IntranetStudentAdminWebWriter::class,false),'stable consultation module loads writer before compatibility include');
require_once __DIR__.'/../app/IntranetStudentAdminWebWriter.php';
IntranetStudentAdminWebWriter::assertDeployment();
IntranetStudentAdminWebWriter::assertDeployment('payment');
check(!class_exists(TransitionalDedicatedWebWriter::class,false),'modal must not load the general profile');
rejects(fn()=>IntranetStudentAdminWebWriter::assertDeployment('other'),503);
IntranetStudentAdminWebWriter::assertDeployment('general');
check(method_exists(TransitionalDedicatedWebWriter::class,'studentAdminDevSettings'),'general profile unchanged');
$admin=IntranetStudentAdminWebWriter::class;
foreach (['general'=>['nom'=>['old'=>'Old','value'=>'New'],'telefon'=>['old'=>'123','value'=>'456']],
          'payment'=>['pag_observacions'=>['old'=>null,'value'=>'Note'],'reclamat'=>['old'=>'Old','value'=>'New'],'data_reclamacio'=>['old'=>null,'value'=>'2026-12-30']]] as $scope=>$changes) {
    $plan=IntranetStudentPersonalEditor::plan($scope,$id,$dni,$changes);
    $admin::assertPlan($scope,$id,$dni,$plan);
    foreach (['NOM','pag_observacions','A_PAGAR','IDPAG','CERTIFICAT','DNI','INSC CURS','PAGAMENT'] as $column) {
        if (in_array($column,$admin::columns($scope),true)) continue;
        $wrong=$plan;$wrong['sql']=preg_replace('/SET i\.`[^`]+`/','SET i.`'.$column.'`',$plan['sql'],1);
        rejects(fn()=>$admin::assertPlan($scope,$id,$dni,$wrong),503);
    }
    $wrong=$plan;$wrong['sql'].=' OR 1=1';rejects(fn()=>$admin::assertPlan($scope,$id,$dni,$wrong),503);
    rejects(fn()=>$admin::assertPlan($scope,$id+1,$dni,$plan),503);
    rejects(fn()=>$admin::assertPlan($scope,$id,'OTHER',$plan),503);
}
require_once __DIR__.'/../app/IntranetStudentConsultationAccess.php';
$settings=['SIF_ENV','SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_DEV','INTRA_CONSULTA_INFO_EDIT_DEV','INTRA_PAYMENT_AUDIT_DEV','INTRA_COURSE_TERMS_DEV'];
$restore=array_map('getenv',$settings);
try {
    putenv('SIF_ENV=development');
    foreach (array_slice($settings,1) as $name) putenv($name.'=0');
    $access=IntranetStudentConsultationAccess::class;
    check($access::editorAvailable('enrollment'),'unfenced legacy configuration');
    putenv('SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_DEV=1');
    foreach (['enrollment','general','payment'] as $scope) rejects(fn()=>$access::requireEditor($scope),403);
    putenv('INTRA_CONSULTA_INFO_EDIT_DEV=1');
    $access::requireEditor('enrollment');$access::requireEditor('general');
    rejects(fn()=>$access::requireEditor('payment'),403);
    putenv('INTRA_PAYMENT_AUDIT_DEV=1');$access::requireEditor('payment');
    putenv('INTRA_PAYMENT_AUDIT_DEV=0');putenv('INTRA_COURSE_TERMS_DEV=1');$access::requireEditor('payment');
    putenv('SIF_ENV=production');rejects(fn()=>$access::requireEditor('payment'),403);
} finally {
    foreach ($settings as $i=>$name) putenv($restore[$i]===false?$name:$name.'='.$restore[$i]);
}
foreach (['observacions','comentaris','observacions_humanes'] as $key) {
    $change=[$key=>['old'=>null,'value'=>'REGAL SIF PENDENT']];
    rejects(fn()=>IntranetConsultaInformacioEdit::plan($id,$dni,$change,$row),422);
    if ($key!=='observacions_humanes') rejects(fn()=>IntranetStudentPersonalEditor::plan('enrollment',$id,$dni,$change),422);
}
rejects(fn()=>IntranetStudentPersonalEditor::plan('enrollment',$id,$dni,
    ['observacions'=>['old'=>'REGAL SIF PENDENT','value'=>'Nova']]),422);
$storage=IntranetConsultaInformacioEdit::checkNoteStorage(...);
$storage('À€','latin1',2,2);
$storage('À🙂','utf8mb4',2,6);
$storage('À','utf8mb3',1,2);
foreach (['latin1','utf8mb3','utf8','ascii'] as $charset)
    rejects(fn()=>$storage('🙂',$charset,10,40),422);
rejects(fn()=>$storage('À🙂','utf8mb4',2,5),422);
rejects(fn()=>$storage('À🙂','utf8mb4',1,8),422);
rejects(fn()=>$storage('Nota','unknown',10,40),503);
$accentRow=$row;$accentRow[11]='Inscripció';
$accentPlan=IntranetConsultaInformacioEdit::plan($id,$dni,
    ['observacions_humanes'=>['old'=>'Inscripció','value'=>'Revisió']],$accentRow);
$noteGuard='(BINARY CONVERT(i.`OBSERVACIONS_HUMANES` USING utf8mb4) <=> BINARY ?)';
check(substr_count($accentPlan['sql'],'OBSERVACIONS_HUMANES')===2 && str_contains($accentPlan['sql'],$noteGuard),
    'one UTF-8 comparison for notes stored in legacy Latin1 tables');
check(end($accentPlan['params'])==='Inscripció','original accent preserved in comparison');
$admin::assertPlan('enrollment',$id,$dni,$accentPlan);
$rawPlan=$accentPlan;
$rawPlan['sql']=str_replace($noteGuard,'(BINARY i.OBSERVACIONS_HUMANES <=> BINARY ?)',$rawPlan['sql']);
rejects(fn()=>$admin::assertPlan('enrollment',$id,$dni,$rawPlan),503);
rejects(fn()=>IntranetConsultaInformacioEdit::plan($id,$dni,
    ['observacions_humanes'=>['old'=>'Inscripcio','value'=>'Revisió']],$accentRow),409);
foreach ([[['nom'=>['old'=>'Nom','value'=>'Nou'],'observacions_humanes'=>['old'=>null,'value'=>'Nota']],null,true,true],
    [['cp'=>['old'=>'K1A 0B1','value'=>'K1A 0B2']],$postal,true,true],
    [['obs_cert'=>['old'=>null,'value'=>'Nota']],null,true,true],
    [['nom'=>['old'=>'Nom','value'=>'Nou']],null,false,false]] as [$changes,$currentPostal,$human,$mail]) {
    $plan=IntranetConsultaInformacioEdit::plan($id,$dni,$changes,$row,$currentPostal,$human,$mail);
    $admin::assertPlan('enrollment',$id,$dni,$plan);
    $wrong=$plan;$wrong['sql']=preg_replace('/SET i\.(?:`[^`]+`|[A-Z_]+)/','SET i.`A_PAGAR`',$plan['sql'],1);
    rejects(fn()=>$admin::assertPlan('enrollment',$id,$dni,$wrong),503);
}
check(!in_array('CERTIFICAT',$admin::columns('enrollment'),true),'academic result stays with its dedicated owner');
check(!in_array('OBSERVACIONS',$admin::columns('enrollment'),true),'legacy technical observations protected');
echo "OK exact administrative SQL scope and CAS rejection policy\n";

// Readiness EXPLAIN uses the actual verified old bytes, including true NULL,
// and the same closed CAS shape, rather than fabricated NULL assignments.
$fields=[['key'=>'nom','editable'=>true,'value'=>'Nom'],['key'=>'telefon','editable'=>true,'value'=>'689000000'],
    ['key'=>'idpag','editable'=>true,'value'=>'999'],['key'=>'cognoms','editable'=>false,'value'=>null]];
$probe=$admin::probePlan('general',$id,$dni,$fields);
check($probe['params']===['Nom','689000000',$id,$dni,'Nom','689000000'],'general probe preserves verified old bytes');
check(str_contains($probe['sql'],'newer.ID IS NULL')&&!str_contains($probe['sql'],'IDPAG'),'latest CAS and strict allowlist');
$admin::assertPlan('general',$id,$dni,$probe);
$paymentProbe=$admin::probePlan('payment',$id,$dni,[['key'=>'pag_observacions','editable'=>true,'value'=>'Nota'],
    ['key'=>'data_reclamacio','editable'=>true,'value'=>null]]);
check($paymentProbe['params']===['Nota',null,$id,$dni,'Nota',null],'real nullable payment value');
$admin::assertPlan('payment',$id,$dni,$paymentProbe);
$modalProbe=$admin::probePlan('enrollment',$id,$dni,[['key'=>'pais_domicili','editable'=>true,'value'=>'ES'],
    ['key'=>'observacions_humanes','editable'=>true,'value'=>'Nota'],['key'=>'certificat','editable'=>true,'value'=>'NO']]);
check($modalProbe['params']===['ES','Nota',$id,$dni,'ES','Nota'],'administrative modal probe excludes certification');
$admin::assertPlan('enrollment',$id,$dni,$modalProbe);
check($admin::probePlan('payment',$id,$dni,[['key'=>'reclamat','editable'=>false,'value'=>null]])===null,'no writable fields no write plan');
rejects(fn()=>$admin::probePlan('general',$id,$dni,array_merge($fields,[$fields[0]])),503);
rejects(fn()=>$admin::probePlan('general',$id,$dni,[['key'=>'nom','editable'=>true]]),503);
$failure=new IntranetConsultaInfoEditUnavailable('WRITER_EXPLAIN_PREPARE',new RuntimeException('WEB driver failure',1064));
$diagnostic=IntranetConsultaInfoEditUnavailable::diagnostic($failure);
check(str_contains($diagnostic,'edit_stage=WRITER_EXPLAIN_PREPARE')&&str_contains($diagnostic,'cause1_mysql_errno=1064'),'nested driver stage');
$private=new Error('Call to undefined method PRIVATE_DATA::SECRET()');
$diagnostic=IntranetConsultaInfoEditUnavailable::diagnostic(new IntranetConsultaInfoEditUnavailable('WRITER_SCOPE',$private));
check(str_contains($diagnostic,'cause1_php_kind=MISSING_METHOD')&&!str_contains($diagnostic,'PRIVATE_DATA')&&!str_contains($diagnostic,'SECRET()'),'PHP classification without raw values');
echo "OK readiness CAS and private diagnostic regressions\n";

// Isolated process configuration. No connection or write.
$settings=new ReflectionMethod(IntranetStudentAdminWebWriter::class,'modalSettings');
$env=['SIF_ENV'=>'development','SIF_AEAT_ENABLED'=>'0','SIF_FISCAL_QR_ENABLED'=>'0',
    'SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_DEV'=>'0','INTRA_CONSULTA_INFO_EDIT_DEV'=>'1',
    'INTRA_PAYMENT_AUDIT_DEV'=>'1','INTRA_COURSE_TERMS_DEV'=>'0',
    'INTRA_LEGACY_WEB_DB_HOST'=>'localhost','INTRA_LEGACY_WEB_DB_NAME'=>'web_dev',
    'INTRA_LEGACY_WEB_DB_USER'=>'fixture_web','INTRA_LEGACY_WEB_DB_PASSWORD'=>'fixture_only',
    'INTRA_LEGACY_WEB_DB_PORT'=>'3306'];
$cases=['SIF_ENV'=>'production','SIF_AEAT_ENABLED'=>'1','SIF_FISCAL_QR_ENABLED'=>'1',
    'SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_DEV'=>'1','INTRA_STUDENT_AUDIT_DB_USER'=>'FIXTURE_WEB',
    'SIF_TRANSITIONAL_COURSE_TERMS_PRE_PASSWORD'=>'fixture_only','SIF_UC071_WEB_WRITE_USER'=>'fixture_web'];
$previous=[];
foreach($env+$cases+['SIF_REDSYS_COURSE_CUTOVER_ENABLED'=>'0'] as $key=>$v)$previous[$key]=getenv($key);
try {
    foreach($env as $key=>$v)putenv($key.'='.$v);
    putenv('SIF_REDSYS_COURSE_CUTOVER_ENABLED=0');
    foreach(['enrollment','payment'] as $scope) {
        check($settings->invoke(null,$scope)['user']==='fixture_web','canonical modal settings');
        foreach($cases as $key=>$v) {
            $before=getenv($key);
            putenv($key.'='.$v);
            rejects(fn()=>$settings->invoke(null,$scope),503);
            putenv($before===false?$key:$key.'='.$before);
        }
    }
    rejects(fn()=>$settings->invoke(null,'general'),503);
    putenv('INTRA_CONSULTA_INFO_EDIT_DEV=0');
    putenv('INTRA_PAYMENT_AUDIT_DEV=0');
    foreach(['enrollment','payment'] as $scope) rejects(fn()=>$settings->invoke(null,$scope),503);
} finally {foreach($previous as $key=>$v)putenv($v===false?$key:$key.'='.$v);}
echo "OK isolated modal settings and denial cases\n";

// Verify real SET order and final normalized values for every audited scope.
// The certificate note contains the full append, not just the input fragment.
$combined=IntranetConsultaInformacioEdit::plan($id,$dni,[
    'nom'=>['old'=>'Nom','value'=>'Nou'],
    'observacions_humanes'=>['old'=>null,'value'=>'Nota'],
    'obs_cert'=>['old'=>'Històric','value'=>'Text']
],$row);
check($admin::storageValues('enrollment',$id,$dni,$combined)===
    ['NOM'=>'Nou','OBS CERT'=>'Històric - Nota: Text','OBSERVACIONS_HUMANES'=>'Nota'],
    'storage validation checks complete bound modal values');
$general=IntranetStudentPersonalEditor::plan('general',$id,$dni,['adreca'=>['old'=>null,'value'=>'Carrer A']]);
check($admin::storageValues('general',$id,$dni,$general)===['ADRECA'=>'Carrer A'],'general exact storage');
$payment=IntranetStudentPersonalEditor::plan('payment',$id,$dni,
    ['data_reclamacio'=>['old'=>'2026-01-01 12:00:00','value'=>''],'pag_observacions'=>['old'=>null,'value'=>'Revisió']]);
check($admin::storageValues('payment',$id,$dni,$payment)===['data_reclamacio'=>null,'pag_observacions'=>'Revisió'],
    'payment actual NULL and note');
$text=static fn(string $charset,int $chars,int $bytes):array=>['varchar',$charset,$chars,$bytes,'YES','',"varchar($chars)"];
$checkStorage=$admin::assertStorageValue(...);
$checkStorage('general','NOM','À€',$text('latin1',2,2));
$checkStorage('enrollment','Poblacio','Київ',$text('utf8mb4',150,600));
rejects(fn()=>$checkStorage('enrollment','Poblacio','Київ',$text('latin1',150,150)),422);
rejects(fn()=>$checkStorage('enrollment','Poblacio','À🙂',$text('utf8mb4',2,5)),422);
rejects(fn()=>$checkStorage('general','ADRECA','Carrer A',$text('latin1',5,5)),422);
rejects(fn()=>$checkStorage('payment','pag_observacions','Revisió',$text('latin1',6,6)),422);
rejects(fn()=>$checkStorage('enrollment','OBS CERT','Històric - Nota: Text',$text('latin1',18,18)),422);
rejects(fn()=>$checkStorage('general','NOM',"\xff",$text('utf8mb4',10,40)),422);
rejects(fn()=>$checkStorage('general','NOM','A',$text('unknown',10,40)),503);
$phone=['int',null,null,null,'NO','','int(11)'];
$checkStorage('general','TELEFON','612345678',$phone);
$small=['smallint',null,null,null,'YES','','smallint unsigned'];
$checkStorage('enrollment','TELEFON','65535',$small);
rejects(fn()=>$checkStorage('enrollment','TELEFON','65536',$small),422);
$date=['datetime',null,null,null,'YES','DEFAULT_GENERATED','datetime'];
$checkStorage('payment','data_reclamacio',null,$date);
$date[4]='NO';
rejects(fn()=>$checkStorage('payment','data_reclamacio',null,$date),422);
$date[0]='date';
rejects(fn()=>$checkStorage('payment','data_reclamacio','2026-01-01 12:00:00',$date),503);
$generated=$text('latin1',50,50);$generated[5]='VIRTUAL GENERATED';
rejects(fn()=>$checkStorage('general','NOM','Nom',$generated),503);
rejects(fn()=>$checkStorage('payment','IDPAG','1',$text('latin1',4,4)),503);
echo "OK validate actual bound storage for all three scopes before audit\n";

// Payment and enrollment notes must not delete or introduce a machine marker,
// even when legacy records concatenate it with punctuation instead of spaces.
foreach (['[RID|12]','Comentari;PACK_GRUP|9','(RH1|4)','CURS REGAL','REGAL SIF PENDENT','REVISAT DUPLICAT'] as $marker) {
    foreach (['enrollment'=>['observacions','comentaris'],'payment'=>['pag_observacions','reclamat']] as $scope=>$keys) {
        foreach ($keys as $key) {
            rejects(fn()=>IntranetStudentPersonalEditor::plan($scope,$id,$dni,[$key=>['old'=>$marker,'value'=>'Nota']]),422);
            rejects(fn()=>IntranetStudentPersonalEditor::plan($scope,$id,$dni,[$key=>['old'=>'Nota','value'=>$marker]]),422);
        }
    }
}
// A protected payment note cannot be edited or posted back from the snapshot.
foreach (['[RID|12]','Comentari;PACK_GRUP|9','(RH1|4)','REVISAT DUPLICAT'] as $marker) {
    $snapshot=IntranetStudentPersonalEditor::snapshotFromExactValues('payment',$id,[
        'pag_observacions'=>$marker,'reclamat'=>'Recordatori','data_reclamacio'=>null,
    ]);
    $fields=array_column($snapshot['fields'],null,'key');
    check($fields['pag_observacions']['editable']===false && $fields['pag_observacions']['value']===null,
        'protected payment note kept read-only');
    check($fields['reclamat']['editable']===true && $fields['data_reclamacio']['editable']===true,
        'independent payment metadata stays editable');
}
echo "OK technical marker protection in all legacy notes\n";

// PRE/PROD administrative qualification is independent of every DEV gate,
// all other environment flags, and the still-DEV-only public editor ACL.
$policy=IntranetStudentAdminEnvironment::class;
foreach (['PRE'=>'preproduction','PROD'=>'production'] as $suffix=>$mode) {
    $base=['SIF_ENV'=>$mode,'SIF_INTRANET_PREPARED_IDENTITY_ENABLED'=>'1',
        'INTRA_CONSULTA_INFO_EDIT_'.$suffix.'_ENABLED'=>'1',
        'SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_'.$suffix.'_ENABLED'=>'1',
        'SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_QUALIFIED_'.$suffix.'_ENABLED'=>'1',
        'SIF_AEAT_ENABLED'=>'0','SIF_FISCAL_QR_ENABLED'=>'0'];
    foreach (['general','enrollment','payment'] as $scope)
        check($policy::enabled($scope,$read($base)),'qualified stage permits exact owner');
    foreach ($base as $flag=>$value) {
        if ($flag==='SIF_ENV') continue;
        $missing=$base;unset($missing[$flag]);
        check(!$policy::promotionEnabled($read($missing)),'missing guard '.$flag);
        $wrong=$base;$wrong[$flag]=$value==='1'?'0':'1';
        check(!$policy::promotionEnabled($read($wrong)),'wrong guard '.$flag);
    }
    $wrong=$base;$wrong['SIF_ENV']=$mode==='production'?'preproduction':'production';
    check(!$policy::promotionEnabled($read($wrong)),'no cross-stage gate');
    check(!$policy::enabled('fiscal',$read($base)),'no fiscal owner');
    check(!$policy::promotionEnabled($read(['SIF_ENV'=>$mode,'INTRA_CONSULTA_INFO_EDIT_DEV'=>'1','INTRA_PAYMENT_AUDIT_DEV'=>'1'])),
        'no DEV flags in promoted environment');
}
// Exercise the actual pinned configuration, using fake DNS names and no DB.
require_once __DIR__.'/../app/IntranetIdentityEnvironment.php';
$pinSettings=['inc/comprovarSessio.php'=>'SIF_UC001_APPROVED_SESSION_BOOTSTRAP_BLOB',
    'LegacyInvoiceReadContext.php'=>'SIF_UC001_APPROVED_READ_CONTEXT_BLOB',
    'SifInvoiceReadContext.php'=>'SIF_UC001_APPROVED_SIF_READ_CONTEXT_BLOB'];
$testEnv=['SIF_INTRANET_APPROVED_IDENTITY_CONNECTIONS_SHA256'=>IntranetIdentityEnvironment::sourceDigest(),
    'SIF_INTRANET_PREPARED_IDENTITY_ENABLED'=>'1','SIF_AEAT_ENABLED'=>'0','SIF_FISCAL_QR_ENABLED'=>'0',
    'SIF_LEGACY_DB_USER'=>'fixture_web_user','SIF_LEGACY_DB_PASSWORD'=>'fixture-web-password',
    'SIF_LEGACY_INTRANET_DB_USER'=>'fixture_intra_user','SIF_LEGACY_INTRANET_DB_PASSWORD'=>'fixture-intra-password',
    'INTRA_LEGACY_WEB_DB_HOST'=>'fixture-web.invalid','INTRA_LEGACY_WEB_DB_PORT'=>'3306',
    'INTRA_LEGACY_WEB_DB_USER'=>'fixture_web_user','INTRA_LEGACY_WEB_DB_PASSWORD'=>'fixture-web-password',
    'SIF_ENV'=>'preproduction','INTRA_LEGACY_WEB_DB_NAME'=>'web_pre',
    'SIF_LEGACY_DB_DSN'=>'mysql:host=fixture-web.invalid;dbname=web_pre;charset=utf8mb4',
    'SIF_LEGACY_INTRANET_DB_DSN'=>'mysql:host=fixture-intra.invalid;dbname=intra_pre;charset=utf8mb4'];
foreach ($pinSettings as $path=>$key) {
    $bytes=file_get_contents(__DIR__.'/../app/'.$path);
    $testEnv[$key]=sha1('blob '.strlen($bytes)."\0".$bytes);
}
foreach (['PRE','PROD'] as $suffix) {
    $testEnv['INTRA_CONSULTA_INFO_EDIT_'.$suffix.'_ENABLED']='1';
    $testEnv['SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_'.$suffix.'_ENABLED']='1';
    $testEnv['SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_QUALIFIED_'.$suffix.'_ENABLED']='1';
}
$restore=[];foreach ($testEnv as $key=>$value) {$restore[$key]=getenv($key);putenv($key.'='.$value);}
try {
    foreach (['preproduction'=>['web_pre','intra_pre','PRE'],'production'=>['web','intranet_prisma','PROD']] as $mode=>[$web,$intra,$suffix]) {
        putenv('SIF_ENV='.$mode);putenv('INTRA_LEGACY_WEB_DB_NAME='.$web);
        putenv('SIF_LEGACY_DB_DSN=mysql:host=fixture-web.invalid;dbname='.$web.';charset=utf8mb4');
        putenv('SIF_LEGACY_INTRANET_DB_DSN=mysql:host=fixture-intra.invalid;dbname='.$intra.';charset=utf8mb4');
        check($policy::webSchema()===$web && $policy::journalSchema()===$intra,'exact pinned environment schemas');
        $setting=$policy::preparedWebWriter();
        check($setting['name']===$web && $setting['user']==='fixture_web_user' && $setting['port']===3306,'reuse canonical WEB profile');
        check(!IntranetStudentConsultationAccess::editorAvailable('enrollment'),'web editor remains DEV only');
        check(!IntranetStudentConsultationAccess::editorAvailable('payment'),'payment web editor remains DEV only');
        putenv('INTRA_LEGACY_WEB_DB_HOST=wrong.invalid');
        rejects(fn()=>$policy::preparedWebWriter(),503);
        putenv('INTRA_LEGACY_WEB_DB_HOST=fixture-web.invalid');
        putenv('SIF_LEGACY_INTRANET_DB_USER=fixture_web_user');
        rejects(fn()=>$policy::journalSchema(),503);
        putenv('SIF_LEGACY_INTRANET_DB_USER=fixture_intra_user');
        putenv('INTRA_CONSULTA_INFO_EDIT_'.$suffix.'_ENABLED=0');
        rejects(fn()=>$policy::preparedWebWriter(),503);
        rejects(fn()=>$policy::journalSchema(),503);
        putenv('INTRA_CONSULTA_INFO_EDIT_'.$suffix.'_ENABLED=1');
    }
} finally {foreach($restore as $key=>$value) putenv($value===false?$key:$key.'='.$value);}
echo "OK stage qualification, exact account binding and disabled public access (no DB)\n";
