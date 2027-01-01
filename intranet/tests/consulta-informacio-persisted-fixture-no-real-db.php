<?php
declare(strict_types=1);
// CLI only. Synthetic SQLite memory fixture; NEVER a real WEB/INTRA connection.
// The production SQL planner/allowlist is used unchanged, but two SQL dialect
// operations are translated below. This tests CAS/readback, not native MySQL
// privileges, audit durability, or the real HTTP session/PAY transport.
if (PHP_SAPI!=='cli') {http_response_code(404);exit(2);}
require_once __DIR__.'/../app/IntranetConsultaInformacioEdit.php';
require_once __DIR__.'/../app/IntranetEnrollmentAcademicReader.php';
require_once __DIR__.'/../app/IntranetEnrollmentPaymentReader.php';
if (!in_array('sqlite',PDO::getAvailableDrivers(),true)) {
    echo "SKIP fixture: PDO SQLite not available\n";exit(0);
}
function expectFixture(bool $condition,string $message):void {
    if (!$condition) throw new RuntimeException($message);
}
function rejectFixture(callable $fn,int $status):void {
    try {$fn();} catch (RuntimeException $e) {expectFixture($e->getCode()===$status,'unexpected refusal');return;}
    throw new RuntimeException('unexpected acceptance');
}

/** Translate only the already verified MySQL CAS dialect, not its predicates or
 * bound values. The native SQLite engine applies the exact changed-column and
 * enrollment/identity/lifecycle comparisons to actual isolated rows. */
function fixtureSql(string $sql,string $scope,bool $update=false):string {
    if ($update) {
        $join=' LEFT JOIN inscripcions newer ON newer.DNI = i.DNI AND (newer.DATA_INSC > i.DATA_INSC OR (newer.DATA_INSC = i.DATA_INSC AND newer.ID > i.ID))';
        if ($scope==='general') {
            expectFixture(str_contains($sql,$join) && str_contains($sql,'newer.ID IS NULL AND '),'latest SQL changed');
            $sql=str_replace($join,'',$sql);
            $sql=str_replace('newer.ID IS NULL AND ','NOT EXISTS (SELECT 1 FROM inscripcions newer WHERE newer.DNI = i.DNI AND (newer.DATA_INSC > i.DATA_INSC OR (newer.DATA_INSC = i.DATA_INSC AND newer.ID > i.ID))) AND ',$sql);
        }
        expectFixture(str_starts_with($sql,'UPDATE inscripcions i SET '),'SQL fixture scope');
        $sql=str_replace('UPDATE inscripcions i SET ','UPDATE inscripcions AS i SET ',$sql);
        [$head,$where]=explode(' WHERE ',$sql,2);
        // SQLite does not qualify SET targets with an alias.
        $sql=str_replace('i.','',$head).' WHERE '.$where;
    }
    $sql=preg_replace('/BINARY (i\.)?DNI\s*=\s*BINARY \?/','CAST($1DNI AS TEXT) COLLATE BINARY = ? COLLATE BINARY',$sql);
    $sql=preg_replace('/BINARY CONVERT\((i\.\x60[^\x60]+\x60) USING utf8mb4\) <=> BINARY \?/','CAST($1 AS TEXT) COLLATE BINARY IS ? COLLATE BINARY',$sql);
    expectFixture(!str_contains($sql,'BINARY CONVERT')&&!str_contains($sql,'<=>'),'unsupported dialect in fixture');
    return $sql;
}
function fixtureQuery(PDO $db,string $sql,string $types,array $params):PDOStatement {
    $stmt=$db->prepare($sql);
    foreach ($params as $i=>$value)
        $stmt->bindValue($i+1,$value,$value===null?PDO::PARAM_NULL:($types[$i]==='i'?PDO::PARAM_INT:PDO::PARAM_STR));
    $stmt->execute();return $stmt;
}
function fixtureApply(PDO $db,string $scope,int $id,string $dni,array $plan):int {
    IntranetStudentAdminWebWriter::assertPlan($scope,$id,$dni,$plan);
    return fixtureQuery($db,fixtureSql($plan['sql'],$scope,true),$plan['types'],$plan['params'])->rowCount();
}
function fixtureSnapshot(PDO $db,string $scope,int $id,string $dni):array {
    $rows=fixtureQuery($db,fixtureSql(IntranetStudentPersonalEditor::snapshotSql($scope),$scope),'is',[$id,$dni])->fetchAll(PDO::FETCH_NUM);
    expectFixture(count($rows)===1,'selected enrollment unavailable or ambiguous');
    $values=array_combine(array_keys(IntranetStudentPersonalEditor::fields($scope)),array_slice($rows[0],1));
    return IntranetStudentPersonalEditor::snapshotFromExactValues($scope,$id,$values);
}
function fixtureAnchor(PDO $db,int $id,string $dni):array {
    $rows=fixtureQuery($db,fixtureSql(IntranetConsultaInformacioEdit::exactSql(true,true),'enrollment'),'is',[$id,$dni])->fetchAll(PDO::FETCH_NUM);
    expectFixture(count($rows)===1,'selected anchor unavailable');
    return $rows[0];
}
function fixtureRead(PDO $db,int $id,string $dni):string {
    $e=fixtureQuery($db,fixtureSql(IntranetConsultaInformacioFields::enrollmentSql(['OBSERVACIONS_HUMANES']),'enrollment'),'is',[$id,$dni])->fetch(PDO::FETCH_ASSOC);
    $p=fixtureQuery($db,fixtureSql(IntranetEnrollmentPaymentReader::SQL,'payment'),'is',[$id,$dni])->fetch(PDO::FETCH_ASSOC);
    expectFixture(is_array($e)&&is_array($p),'modal reads the selected row');
    $e['HUMAN_NOTES_AVAILABLE']=true;
    $course=['SOURCE'=>'curs','ID_CURS'=>'2026TEST12','ROOM'=>'B','TITOL'=>'Curs de prova','ESTAT'=>'1'];
    return IntranetEnrollmentAcademicReader::render($e,$course,[],2,['status'=>'absent'],
        IntranetEnrollmentPaymentReader::render($p,['matched'=>[],'review'=>[]],$id,true,false,'',true));
}
function fixtureValue(PDO $db,int $id,string $column):mixed {
    // All column names used in this fixture are fixed by the test.
    return $db->query('SELECT `'.$column.'` FROM inscripcions WHERE ID='.(int)$id)->fetchColumn();
}

$db=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$db->exec('CREATE TABLE inscripcions (
 ID INTEGER PRIMARY KEY,DNI TEXT COLLATE NOCASE,NOM TEXT COLLATE NOCASE,COGNOMS TEXT,CORREU TEXT,
 ANY INTEGER,MES TEXT,CURS TEXT,Grup TEXT,DATA_INSC TEXT,`INSC CURS` TEXT,GENERAT INTEGER,USUARI INTEGER,
 CERTIFICAT TEXT,`OBS CERT` TEXT,correu_curs_superat INTEGER,OBSERVACIONS_HUMANES TEXT,
 TELEFON TEXT,ADRECA TEXT,Codi_Postal TEXT,Poblacio TEXT,PERFIL TEXT,Titulacio TEXT,OBSERVACIONS TEXT,
 COMENTARIS TEXT,PERENNE TEXT,INSC_MAILING TEXT,TIPUS_INSC TEXT,DATA_BAIXA TEXT,MOTIU_BAIXA TEXT,QUI_BAIXA TEXT,
 A_PAGAR TEXT,PAGAMENT TEXT,`DATA PAG` TEXT,IDPAG TEXT,pag_observacions TEXT,FRACCIONAT INTEGER,
 FRACCIO TEXT,FACTURA_RELACIONADA TEXT,data_reclamacio TEXT,reclamat TEXT)');
$seed=$db->prepare('INSERT INTO inscripcions
 (ID,DNI,NOM,COGNOMS,ANY,MES,CURS,Grup,DATA_INSC,`INSC CURS`,GENERAT,USUARI,CERTIFICAT,`OBS CERT`,correu_curs_superat,
 OBSERVACIONS_HUMANES,OBSERVACIONS,COMENTARIS,PERENNE,INSC_MAILING,TIPUS_INSC,A_PAGAR,PAGAMENT,IDPAG,FRACCIONAT,data_reclamacio)
 VALUES (?,?,?,?,2026,\'12\',\'TEST\',\'B\',?,\'1\',0,123,\'\',\'31/12/26 (D)\',0,\'Antiga\',\'PACK|123\',NULL,\'0\',\'1\',\'I\',\'80.00\',\'20.00\',\'123\',1,\'2026-12-03 14:25:37\')');
$seed->execute([11,'TEST-X','Històrica','Exemple','2026-11-01']);
$seed->execute([44,'TEST-X','Actual','Exemple','2026-12-01']);
$seed->execute([45,'TEST-Y','Altra','Persona','2026-12-01']);

// Genuine modal read and snapshot for a historical enrollment.
expectFixture(str_contains(fixtureRead($db,11,'TEST-X'),'Històrica'),'historical modal before edit');
$fields=array_column(fixtureSnapshot($db,'enrollment',11,'TEST-X')['fields'],null,'key');
expectFixture($fields['nom']['value']==='Històrica','snapshot belongs to selected historical row');
expectFixture($fields['observacions']['editable']===false,'technical fields not editable');
$anchor=fixtureAnchor($db,11,'TEST-X');
$plan=IntranetConsultaInformacioEdit::plan(11,'TEST-X',[
    'nom'=>['old'=>$fields['nom']['value'],'value'=>'Matrícula revisada'],
    'comentaris'=>['old'=>null,'value'=>'Seguiment revisat'],
    'observacions_humanes'=>['old'=>'Antiga','value'=>'Nota de seguiment'],
],$anchor);
expectFixture(fixtureApply($db,'enrollment',11,'TEST-X',$plan)===1,'one selected row updated');
$html=fixtureRead($db,11,'TEST-X');
foreach (['Matrícula revisada','Seguiment revisat','Nota de seguiment'] as $value)
    expectFixture(str_contains($html,$value),'modal refreshed after persistence');
expectFixture(fixtureValue($db,44,'NOM')==='Actual'&&fixtureValue($db,45,'NOM')==='Altra','other enrollments intact');
expectFixture(fixtureValue($db,11,'OBSERVACIONS')==='PACK|123','technical bytes intact');
// Stale editor must fail even when the changed field is case-only different.
$stale=IntranetConsultaInformacioEdit::plan(11,'TEST-X',['nom'=>['old'=>'Matrícula revisada','value'=>'Incorrecte']],fixtureAnchor($db,11,'TEST-X'));
$db->exec("UPDATE inscripcions SET NOM='matrícula revisada' WHERE ID=11");
expectFixture(fixtureApply($db,'enrollment',11,'TEST-X',$stale)===0,'exact casing CAS');
$anchor=fixtureAnchor($db,11,'TEST-X');
$lifecycle=IntranetConsultaInformacioEdit::plan(11,'TEST-X',['comentaris'=>['old'=>'Seguiment revisat','value'=>'No inserir']],$anchor);
$db->exec("UPDATE inscripcions SET GENERAT=1 WHERE ID=11");
expectFixture(fixtureApply($db,'enrollment',11,'TEST-X',$lifecycle)===0,'changed academic state blocks stale write');
$wrong=IntranetConsultaInformacioEdit::plan(11,'test-x',['nom'=>['old'=>'matrícula revisada','value'=>'No inserir']],fixtureAnchor($db,11,'TEST-X'));
expectFixture(fixtureApply($db,'enrollment',11,'test-x',$wrong)===0,'exact identity case even on NOCASE schema');

// General profile edit selects only the most recent enrollment, not the historical row.
$oldGeneral=IntranetStudentPersonalEditor::plan('general',11,'TEST-X',['nom'=>['old'=>'matrícula revisada','value'=>'No inserir']]);
expectFixture(fixtureApply($db,'general',11,'TEST-X',$oldGeneral)===0,'general profile rejects historical row');
$general=IntranetStudentPersonalEditor::plan('general',44,'TEST-X',['nom'=>['old'=>'Actual','value'=>'Fitxa actualitzada']]);
expectFixture(fixtureApply($db,'general',44,'TEST-X',$general)===1,'general profile updates latest row only');
expectFixture(str_contains(fixtureRead($db,44,'TEST-X'),'Fitxa actualitzada'),'latest inscription reread');

// Administrative payment notes and native date value; no economic column changes.
$paymentFields=array_column(fixtureSnapshot($db,'payment',11,'TEST-X')['fields'],null,'key');
$pay=IntranetStudentPersonalEditor::plan('payment',11,'TEST-X',[
    'pag_observacions'=>['old'=>$paymentFields['pag_observacions']['value'],'value'=>'Revisió de pagament'],
    'data_reclamacio'=>['old'=>$paymentFields['data_reclamacio']['value'],'value'=>'2027-01-02 12:34:56'],
]);
expectFixture(fixtureApply($db,'payment',11,'TEST-X',$pay)===1,'payment edit persisted');
expectFixture(str_contains(fixtureRead($db,11,'TEST-X'),'Revisió de pagament'),'payment tab rereads actual row');
expectFixture(fixtureValue($db,11,'data_reclamacio')==='2027-01-02 12:34:56','exact seconds preserved');
expectFixture(fixtureApply($db,'payment',11,'TEST-X',$pay)===0,'duplicate POST not replayed');
foreach (['IDPAG'=>'123','A_PAGAR'=>'80.00','PAGAMENT'=>'20.00'] as $column=>$value)
    foreach ([11,44,45] as $id) expectFixture(fixtureValue($db,$id,$column)===$value,'economic column unchanged');
expectFixture(fixtureValue($db,44,'pag_observacions')===null && fixtureValue($db,45,'pag_observacions')===null,'other payment rows intact');
// Protected technical payment note and actual storage contract before journal.
$db->exec("UPDATE inscripcions SET pag_observacions='Comentari;PACK_GRUP|9' WHERE ID=11");
$fields=array_column(fixtureSnapshot($db,'payment',11,'TEST-X')['fields'],null,'key');
expectFixture($fields['pag_observacions']['editable']===false,'protected marker hidden from editor');
rejectFixture(fn()=>IntranetStudentPersonalEditor::plan('payment',11,'TEST-X',
    ['pag_observacions'=>['old'=>'Comentari;PACK_GRUP|9','value'=>'Substitució']]),422);
rejectFixture(fn()=>IntranetStudentAdminWebWriter::assertStorageValue('payment','reclamat','Massa llarg',
    ['varchar','latin1',5,5,'YES','','varchar(5)']),422);
echo "PASS SQLite fixture: historical modal, exact CAS, latest profile, protected notes, payment readback and unchanged economics (no native MySQL)\n";
