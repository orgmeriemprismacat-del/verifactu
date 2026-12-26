<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli') exit(2);
require_once dirname(__DIR__).'/app/IntranetAcademicIdentityProjection.php';
$anchor=str_repeat('a',64);
$row=['REVISION'=>1,'ID'=>42,'DNI'=>'TEST-HISTORY','CORREU'=>'history@example.invalid',
    'IDPAG'=>123,'ANCHOR_SHA256'=>$anchor,'JOURNAL_ANCHOR'=>$anchor,
    'HISTORICAL_DNI'=>'TEST-HISTORY','HISTORICAL_EMAIL'=>'history@example.invalid','HISTORICAL_IDPAG'=>123,
    'ACADEMIC_DNI'=>'VALID-CORRECTION','ACADEMIC_EMAIL'=>'academic@example.invalid','DOCUMENT_TYPE'=>null,'ISSUER_COUNTRY'=>null];
$stale=array_replace($row,['ID'=>43,'JOURNAL_ANCHOR'=>str_repeat('b',64),'ACADEMIC_DNI'=>'UNVERIFIED-CORRECTION']);
$method=new ReflectionMethod(IntranetAcademicIdentityProjection::class,'summarizeRows');
$html=$method->invoke(null,[$stale,$row]);
if (!str_contains($html,'VALID-CORRECTION')||str_contains($html,'UNVERIFIED-CORRECTION')
    ||!str_contains($html,'No s’ha pogut verificar'))
    throw new RuntimeException('Partial projection must preserve only verified corrections');
$alias=new ReflectionMethod(IntranetAcademicIdentityProjection::class,'aliasEvidence');
$stale['DNI']='STALE';$evidence=$alias->invoke(null,[$stale,$row]);
if ($evidence!==['ids'=>['TEST-HISTORY'],'partial'=>true]) throw new RuntimeException('Partial search must retain only verified aliases');
echo "PARTIAL_ACADEMIC_IDENTITY: verified correction preserved, stale anchor rejected PASS\n";
