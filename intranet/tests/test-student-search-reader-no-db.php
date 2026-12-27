<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli') {http_response_code(404);exit(2);}
require_once dirname(__DIR__).'/app/IntranetStudentSearchReader.php';
require_once dirname(__DIR__).'/app/IntranetStudentEditAudit.php';
function check(bool $value):void {if (!$value) throw new RuntimeException('Assertion failed');}
check(IntranetStudentSearchReader::predicate('dni')==='SELECT `DNI` FROM `inscripcions` WHERE `DNI` LIKE ? GROUP BY `DNI`, BINARY `DNI`');
check(str_contains(IntranetStudentSearchReader::predicate('any'),'`ANY` LIKE ?'));
check(str_contains(IntranetStudentSearchReader::predicate('inscrit'),'`INSC CURS` LIKE ?'));
try {IntranetStudentSearchReader::predicate('DNI; DROP TABLE');throw new LogicException('invalid key accepted');}
catch (InvalidArgumentException $e) {check($e->getCode()===422);}
$html=IntranetStudentSearchReader::render(['options'=>['cursos-dispo'=>['<x>','A&"B']],'unavailable'=>['anys-dispo']]);
check(str_contains($html,'id="anys-dispo" disabled'));
check(str_contains($html,'id="dni"')&&str_contains($html,'id="cercar-alumne"'));
check(str_contains($html,'&lt;x&gt;')&&!str_contains($html,'<x>')&&str_contains($html,'A&amp;&quot;B'));
check(str_contains($html,'Alguns selectors avançats'));
check(str_contains($html,'class="v12-filter-row"')&&str_contains($html,'class="v12-filter-row cerca-av" style="display:none"'));
check(substr_count($html,'v12-search-title')===1 && !str_contains($html,'justify-content-center') && !str_contains($html,'boto-blau'));
$advanced=strpos($html,'class="v12-filter-row cerca-av"');
check(strpos($html,'id="dni"')<strpos($html,'id="email"') && strpos($html,'id="email"')<strpos($html,'id="cog"') && strpos($html,'id="cog"')<strpos($html,'id="tel"'));
check(strpos($html,'id="tel"')<$advanced && strpos($html,'id="nom"')>$advanced);
$result=IntranetStudentSearchReader::selectableMatches(['TEST-1','test-1','12345678','00123','TEST-1',' 12345678','12345678 ','BAD@DNI',str_repeat('A',33),'BAD@DNI']);
check($result===['ids'=>['TEST-1','test-1','12345678','00123'],'unselectable_identity_count'=>4]);
check(IntranetStudentSearchReader::selectableMatches([' ','','*'])===['ids'=>[],'unselectable_identity_count'=>3]);
try {IntranetStudentSearchReader::selectableMatches([123]);throw new LogicException('numeric reference accepted');}
catch (RuntimeException $e) {check($e->getCode()===503);}
$plan=IntranetStudentPersonalEditor::plan('general',42,'TEST-1',['nom'=>['old'=>'Maria','value'=>'Mària'],'cognoms'=>['old'=>'X','value'=>'X']]);
check($plan['audit']===['nom'=>['old'=>'Maria','value'=>'Mària']]);
check(str_contains($plan['sql'],'newer.ID IS NULL'));
if (!function_exists('sodium_crypto_aead_xchacha20poly1305_ietf_encrypt')) {
    try {IntranetStudentEditAudit::envelope(str_repeat('x',32),str_repeat('a',32),'actor',42,'general','TEST-1',$plan['audit']);
        throw new LogicException('audit missing sodium accepted');}
    catch (RuntimeException $e) {check($e->getCode()===503);}
    echo "PASS missing Sodium fails closed; crypto positive test not verified\n";
}
echo "PASS student search rendering, fixed predicate and audited general CAS (no DB)\n";
