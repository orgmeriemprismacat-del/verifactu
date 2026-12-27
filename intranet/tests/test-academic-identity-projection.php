<?php
declare(strict_types=1);
require_once __DIR__.'/../app/IntranetAcademicIdentityProjection.php';
require_once __DIR__.'/../app/IntranetAcademicCertificateService.php';
function check(bool $value,string $message):void { if (!$value) throw new RuntimeException($message); }
function rejects(callable $run,int $code):void {
    try { $run(); } catch (RuntimeException $error) { check($error->getCode()===$code,'wrong rejection'); return; }
    throw new RuntimeException('expected rejection');
}
$before=['dni'=>'12345678Z','correu'=>'old@example.test','document_type'=>null,'issuer_country'=>null];
$after=['dni'=>'00000000T','correu'=>'new@example.test','document_type'=>'DNI','issuer_country'=>'ES'];
check(IntranetAcademicIdentityProjection::validate($before,$before,$after)===$after,'classified historical correction');
$email=array_replace($before,['correu'=>'new@example.test']);
check(IntranetAcademicIdentityProjection::validate($before,$before,$email)===$email,'email only, unclassified');
rejects(fn()=>IntranetAcademicIdentityProjection::validate($before,$after,$email),409);
rejects(fn()=>IntranetAcademicIdentityProjection::validate($before,$before,array_replace($after,['dni'=>'00000000Z'])),422);
rejects(fn()=>IntranetAcademicIdentityProjection::validate($before,$before,$before),422);
$key=str_repeat('x',32);$now=1800000000;$command=['scope',17,'historical',1,$before,$after];
$ticket=IntranetAcademicIdentityProjection::ticket($command,$now+300,$key);
check(IntranetAcademicIdentityProjection::matches($ticket,$command,$now,$key),'valid ticket');
rejects(fn()=>IntranetAcademicCertificateService::academicTemplate('<p>unexpected</p>','DIGITAL',['dni'=>$before['dni'],'academic_dni'=>$after['dni']]),503);
check(!IntranetAcademicIdentityProjection::matches($ticket,array_replace($command,[3=>2]),$now,$key),'stale revision');
check(!IntranetAcademicIdentityProjection::matches($ticket,$command,$now+301,$key),'expired');
check(IntranetAcademicCertificateService::academicTemplate('amb <strong>nom</strong>, amb DNI <strong>12345678Z</strong>,','DIGITAL',['dni'=>$before['dni'],'academic_dni'=>$after['dni']])==='amb <strong>nom</strong>, amb DNI <strong>00000000T</strong>,','document only');
$legacySql=IntranetAcademicIdentityProjection::sourceColumns([]);
check(str_contains($legacySql['select'],'NULL AS TIPUS_DOCUMENT')&&str_contains($legacySql['select'],'NULL AS PAIS_EMISSOR_DOCUMENT'),'legacy source without UC087 columns');
$modernSql=IntranetAcademicIdentityProjection::sourceColumns(['TIPUS_DOCUMENT','PAIS_EMISSOR_DOCUMENT']);
check(str_contains($modernSql['anchor'],'HEX(i.TIPUS_DOCUMENT)')&&str_contains($modernSql['anchor'],'HEX(i.PAIS_EMISSOR_DOCUMENT)'),'modern source classification anchored');
$ctx=['dni'=>$before['dni'],'academic_dni'=>$after['dni'],'projection_revision'=>1,'projection_anchor'=>str_repeat('a',64),'observacio_certificat'=>'old'];
$documentDigest=str_repeat('c',64);
$token=IntranetAcademicCertificateService::previewContext(17,'DIGITAL',$ctx,$documentDigest);
check($token===IntranetAcademicCertificateService::previewContext(17,'DIGITAL',array_replace($ctx,['observacio_certificat'=>'new']),$documentDigest),'journal not part of reviewed context');
check($token!==IntranetAcademicCertificateService::previewContext(17,'PAPER',$ctx,$documentDigest),'format bound to preview');
check($token!==IntranetAcademicCertificateService::previewContext(17,'DIGITAL',array_replace($ctx,['projection_anchor'=>str_repeat('b',64)]),$documentDigest),'historical anchor bound to preview');
echo "Academic projection validation and certificate: PASS\n";
