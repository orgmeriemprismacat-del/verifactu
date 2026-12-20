<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(2); }
require_once dirname(__DIR__) . '/app/IntranetStudentPersonalEditor.php';
$checks = 0;
$check = static function (bool $ok, string $why) use (&$checks): void {
    if (!$ok) throw new RuntimeException($why);
    ++$checks;
};
$plan = static fn (string $scope, array $changes): array => IntranetStudentPersonalEditor::plan($scope, 42, 'TEST-1', $changes);
$reject = static function (string $scope, array $changes) use ($plan, $check): void {
    try { $plan($scope, $changes); }
    catch (RuntimeException $error) { $check($error->getCode() === 422, 'Invalid request rejected'); return; }
    throw new RuntimeException('Invalid request accepted');
};
$check(array_keys(IntranetStudentPersonalEditor::fields('general')) === [
    'nom','cognoms','telefon','adreca','cp','poblacio','perfil','titulacio'
], 'General fields and separate names');
putenv('INTRA_STUDENT_IDENTITY_DEV=0');
putenv('INTRA_STUDENT_HUMAN_NOTES_DEV=0');
$check(count(IntranetStudentPersonalEditor::fields('enrollment')) === 10, 'Enrollment has two extra note fields');
$p = $plan('general', ['nom'=>['old'=>'Maria','value'=>'Mària'], 'cognoms'=>['old'=>'Soler','value'=>'Soler']]);
$check(str_contains($p['sql'], 'UPDATE inscripcions i LEFT JOIN inscripcions newer'), 'Atomic latest check');
$check(str_contains($p['sql'], 'newer.DATA_INSC > i.DATA_INSC') && str_contains($p['sql'], 'newer.ID > i.ID'), 'Stable latest tie-break');
$check(str_contains($p['sql'], 'newer.ID IS NULL'), 'Only latest enrollment');
$check(str_contains($p['sql'], 'WHERE i.ID = ? AND BINARY i.DNI = BINARY ?'), 'Exact enrollment and student predicate');
$check(str_contains($p['sql'], 'BINARY CONVERT(i.' . chr(96) . 'NOM' . chr(96) . ' USING utf8mb4) <=> BINARY ?'), 'Exact null-safe comparison');
$check(!str_contains($p['sql'], 'COGNOMS'), 'Unchanged surname not written');
$check($p['types'] === 'siss' && $p['params'] === ['Mària',42,'TEST-1','Maria'], 'Bound new and previous name');
$p = $plan('enrollment', ['adreca'=>['old'=>null,'value'=>'Carrer de l’Àngel'], 'comentaris'=>['old'=>"A\r\nB",'value'=>"A\nC"]]);
$check(!str_contains($p['sql'], 'newer'), 'Historical enrollment edit does not target latest');
$check($p['types'] === 'ssisss' && $p['params'] === ['Carrer de l’Àngel',"A\nC",42,'TEST-1',null,"A\r\nB"], 'NULL and original newlines preserved');
$check(str_contains(IntranetStudentPersonalEditor::snapshotSql('general'), 'newer.ID IS NULL'), 'General snapshot restricts latest');
$check(!str_contains(IntranetStudentPersonalEditor::snapshotSql('general'), 'OBSERVACIONS'), 'General snapshot excludes enrollment notes');
$check(str_contains(IntranetStudentPersonalEditor::snapshotSql('enrollment'), 'OBSERVACIONS'), 'Enrollment snapshot includes notes');
$p = $plan('general', ['nom'=>['old'=>'Àngels','value'=>'àngels']]);
$check($p['params'] === ['àngels',42,'TEST-1','Àngels'], 'Case-only edit preserved');
$p = $plan('general', ['cp'=>['old'=>'08912','value'=>'']]);
$check($p['params'][0] === '', 'Optional field may be cleared');
$p = $plan('general', ['telefon'=>['old'=>'0','value'=>'612345678']]);
$check($p['params'][0] === '612345678', 'Legacy numeric phone');
foreach (['dni','correu','idpag','pagament','factura','data_baixa','inscrit','certificat','generat','observacions','comentaris','unknown'] as $key) {
    $reject('general', [$key=>['old'=>'a','value'=>'b']]);
}
foreach ([
    ['nom'=>['old'=>'A','value'=>'']],
    ['nom'=>['old'=>'A','value'=>str_repeat('a',51)]],
    ['nom'=>['old'=>'A','value'=>'<b>A</b>']],
    ['nom'=>['old'=>'A','value'=>'😀']],
    ['nom'=>['old'=>'A','value'=>"A\nB"]],
    ['nom'=>['old'=>'A','value'=>"A\0B"]],
    ['nom'=>['old'=>'A','value'=>null]],
    ['nom'=>['old'=>'A','value'=>'B','extra'=>'x']],
    ['nom'=>['value'=>'B']],
    ['nom'=>['old'=>'A','value'=>'A']],
    ['adreca'=>['old'=>null,'value'=>'']],
    ['telefon'=>['old'=>'612345678','value'=>'9999999999']],
    ['telefon'=>['old'=>'612345678','value'=>'+34612345678']],
    ['telefon'=>['old'=>'612345678','value'=>'0612345678']],
    ['telefon'=>['old'=>'612345678','value'=>'0']],
    ['nom'=>['old'=>'<bad>','value'=>'Valid']],
    ['nom'=>['old'=>str_repeat('A',51),'value'=>'Valid']],
    [],
] as $changes) $reject('general',$changes);
$reject('enrollment',['observacions'=>['old'=>'A','value'=>str_repeat('a',4001)]]);
$reject('other',['nom'=>['old'=>'A','value'=>'B']]);
foreach (['PACK|21', 'PACK_ORDINAL|2', 'PACK_TOTAL|100.00', 'RID|abc', 'RH1|def', 'CURS REGAL'] as $marker) {
    $reject('enrollment', ['observacions'=>['old'=>$marker, 'value'=>'Nova observació']]);
    $reject('enrollment', ['observacions'=>['old'=>'Nota', 'value'=>'Nota ' . $marker]]);
}
$p = $plan('enrollment', ['comentaris'=>['old'=>'CURS REGAL', 'value'=>'Comentari nou']]);
$check(str_contains($p['sql'], 'COMENTARIS'), 'Ordinary comment still editable');
$check(array_keys(IntranetStudentPersonalEditor::fields('payment')) === ['pag_observacions','reclamat','data_reclamacio'], 'Payment metadata closed list');
$p = $plan('payment', ['pag_observacions'=>['old'=>null,'value'=>'Nota de pagament'], 'reclamat'=>['old'=>'Avís anterior','value'=>'Avís nou']]);
$check($p['params'] === ['Nota de pagament','Avís nou',42,'TEST-1',null,'Avís anterior'], 'Payment notes CAS parameters');
$check(str_contains($p['sql'],'NOT EXISTS (SELECT 1 FROM regal') &&
    str_contains(IntranetStudentPersonalEditor::snapshotSql('payment'),'NOT EXISTS (SELECT 1 FROM regal'),
    'REGAL redemption code protected on both snapshot and mutation');
$check(str_contains($p['sql'], 'WHERE i.ID = ? AND BINARY i.DNI = BINARY ?') && !str_contains($p['sql'], 'newer'), 'Only selected enrollment');
foreach (['a_pagar','pagament','data_pag','idpag','factura_relacionada','fraccio','fraccionat','nom','observacions'] as $key) {
    $reject('payment', [$key=>['old'=>'1','value'=>'2']]);
}
$reject('payment', ['pag_observacions'=>['old'=>'PACK|21','value'=>'Nota']]);
$reject('payment', ['reclamat'=>['old'=>'Nota','value'=>'<script>']]);
$reject('payment', ['pag_observacions'=>['old'=>'Nota','value'=>str_repeat('a',4001)]]);
$reject('enrollment', ['pag_observacions'=>['old'=>'Nota','value'=>'Nova']]);
$p = $plan('payment', ['data_reclamacio'=>['old'=>null,'value'=>'2026-12-11']]);
$check($p['params'] === ['2026-12-11 00:00:00',42,'TEST-1',null], 'Claim date optional time');
$check(str_contains($p['sql'], 'data_reclamacio') && !str_contains($p['sql'], 'DATA PAG'), 'Claim date only');
$p = $plan('payment', ['data_reclamacio'=>['old'=>'2026-12-10 09:30:12','value'=>'']]);
$check($p['params'] === [null,42,'TEST-1','2026-12-10 09:30:12'], 'Clear claim date to NULL with exact previous timestamp');
$p = $plan('payment', ['data_reclamacio'=>['old'=>'2026-12-10 09:30:12','value'=>'2028-02-29 12:34:56'], 'reclamat'=>['old'=>'Avís','value'=>'Segon avís']]);
$check($p['params'] === ['2028-02-29 12:34:56','Segon avís',42,'TEST-1','2026-12-10 09:30:12','Avís'], 'Claim date and text saved atomically');
foreach (['2026-02-29','2026-04-31','2026-12-11 24:00:00','2026-12-11 12:60:00','2026-12-11 12:00:60','0000-00-00','11/12/2026','2026-12-11 12:00','2026-12-11 00:00:00x',null] as $value) {
    $reject('payment', ['data_reclamacio'=>['old'=>null,'value'=>$value]]);
}
$reject('payment', ['data_reclamacio'=>['old'=>'0000-00-00 00:00:00','value'=>'2026-12-11']]);
$reject('payment', ['data_reclamacio'=>['old'=>'2026-12-11 00:00:00','value'=>'2026-12-11']]);
$reject('payment', ['data_reclamacio'=>['old'=>null,'value'=>'']]);
$reject('enrollment', ['data_reclamacio'=>['old'=>null,'value'=>'2026-12-11']]);
$reject('enrollment',['comentaris'=>['old'=>'REVISAT DUPLICAT','value'=>'Nota']]);
$reject('enrollment',['comentaris'=>['old'=>'Nota','value'=>'REVISAT DUPLICAT']]);
$reject('enrollment',['observacions'=>['old'=>'Nota;PACK|21','value'=>'Nota']]);
$reject('enrollment',['observacions_humanes'=>['old'=>null,'value'=>'Nota']]);
putenv('INTRA_STUDENT_HUMAN_NOTES_DEV=1');
$check(count(IntranetStudentPersonalEditor::fields('enrollment')) === 11,'Separate human notes');
$p=$plan('enrollment',['observacions_humanes'=>['old'=>null,'value'=>'Nota humana']]);
$check(str_contains($p['sql'],'OBSERVACIONS_HUMANES')&&!str_contains($p['sql'],'i.`OBSERVACIONS`'),'Only separate column changed');
$reject('enrollment',['observacions'=>['old'=>'CURS REGAL','value'=>'Nota']]);
$reject('general',['observacions_humanes'=>['old'=>null,'value'=>'Nota']]);
putenv('INTRA_STUDENT_HUMAN_NOTES_DEV=0');
putenv('SIF_ENV=development');
putenv('INTRA_STUDENT_IDENTITY_DEV=1');
$identity = $plan('enrollment', [
    'dni'=>['old'=>'TEST-1','value'=>'12345678z'],
    'correu'=>['old'=>null,'value'=>'persona@example.test'],
]);
$check($identity['params'] === ['12345678Z','12345678Z','persona@example.test',42,'TEST-1','TEST-1',null,'12345678Z'],
    'DNI normalization and CAS binding order');
$check(str_contains($identity['sql'],'linked.ID IS NULL') && str_contains($identity['sql'],'i.IDPAG')
    && !str_contains($identity['sql'],'i.USUARI') && str_contains($identity['sql'],'aobservacions'),
    'Identity joins and eligibility are part of the same UPDATE');
$reject('enrollment',['dni'=>['old'=>'TEST-1','value'=>'12345678A']]);
$reject('enrollment',['correu'=>['old'=>null,'value'=>'not-an-address']]);
$general = $plan('general', ['dni'=>['old'=>'TEST-1','value'=>'12345678Z']]);
$check(str_contains($general['sql'],'newer.ID IS NULL') && str_contains($general['sql'],'linked.ID IS NULL'),
    'General profile requires latest enrollment and rejects duplicate documents');
$check(substr_count(file_get_contents(dirname(__DIR__).'/app/IntranetStudentPersonalEditor.php'),
    'private static function supported(')===1, 'Editor has one implementation');
foreach (['INTRA_STUDENT_LINKED_IDENTITY_DEV', 'SIF_PAYMENT_ACCESS_OTP_ENABLED',
    'SIF_PAYMENT_LINK_REVOCATION_ENABLED','SIF_REDSYS_COURSE_CUTOVER_ENABLED',
    'SIF_REDSYS_COURSE_LEGACY_DRAIN_CONFIRMED'] as $flag) putenv($flag.'=1');
$linked = $plan('enrollment',['correu'=>['old'=>null,'value'=>'persona@example.test']]);
$check(str_contains($linked['sql'],'sibling_pay.ID IS NULL')
    && str_contains($linked['sql'],'i.PAY_IDENTITY_EPOCH = i.PAY_IDENTITY_EPOCH + CASE')
    && $linked['types']==='siss' && $linked['params']===['persona@example.test',42,'TEST-1',null],
    'Linked identity update binds the existing order and changes the epoch in the same statement');
putenv('SIF_REDSYS_COURSE_LEGACY_DRAIN_CONFIRMED=0');
$check(!str_contains($plan('enrollment',['correu'=>['old'=>null,'value'=>'persona@example.test']])['sql'],
    'PAY_IDENTITY_EPOCH'), 'Linked edits require confirmed legacy drain');
putenv('INTRA_STUDENT_IDENTITY_DEV=0');
$reject('enrollment',['dni'=>['old'=>'TEST-1','value'=>'12345678Z']]);
echo 'STUDENT_PERSONAL_EDITOR: ' . $checks . ' PASS (validation and SQL plan; no DB)' . PHP_EOL;
