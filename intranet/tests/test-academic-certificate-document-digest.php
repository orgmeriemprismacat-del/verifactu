<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli') exit(2);
require_once dirname(__DIR__).'/app/IntranetAcademicCertificateService.php';
use IntranetAcademicCertificateService as Certificate;
if (!class_exists(DOMDocument::class)) throw new RuntimeException('DOM required to test original document digest');
{
    $preview="<div><p></p><p>CERTIFICAT D'ASSISTÈNCIA I APROFITAMENT</p><p>CURS</p><p>President</p><p>CERTIFICO,</p><p>Que en/na <strong>Alumne</strong>, amb DNI <strong>TEST</strong></p><p>GTAF 123 / FISS À</p><p>Girona, avui</p></div>";
    $print='<html><head><style>body{margin:0 7mm}</style></head><body>'.str_replace('<div>','<div style="width: 550px">',$preview).'</body></html>';
    $digest=Certificate::documentDigest($preview,'DIGITAL');
    if ($digest!==Certificate::documentDigest($print,'DIGITAL')) throw new LogicException('Preview and print text differ');
    if ($digest===Certificate::documentDigest(str_replace('GTAF 123','GTAF 124',$print),'DIGITAL')) throw new LogicException('Recognition change ignored');
    $envelope='<div><p><strong>Alumne</strong><br/>Carrer 1<br/>08000 Girona</p></div>';
    if (Certificate::documentDigest($envelope,'SOBRE')===Certificate::documentDigest(str_replace('Carrer 1','Carrer 2',$envelope),'SOBRE')) throw new LogicException('Address change ignored');
    foreach (['<html><head><style>body{margin:60mm 8mm 0mm 120mm}</style></head><body></body></html>','<div><p><strong></strong><br/>Carrer</p></div>'] as $empty) {
        try { Certificate::documentDigest($empty,'SOBRE'); }
        catch (RuntimeException $e) { if ($e->getCode()===503) continue; throw $e; }
        throw new LogicException('Empty envelope accepted');
    }
}
echo 'CERTIFICATE DOCUMENT DIGEST: preview/print, change in recognition, envelope and empty rendering PASS'.PHP_EOL;
