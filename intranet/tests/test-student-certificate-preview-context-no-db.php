<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli') exit(2);
require_once dirname(__DIR__).'/app/IntranetAcademicCertificateService.php';
use IntranetAcademicCertificateService as Certificate;
$legacy=['dni'=>'TEST','identity_snapshot'=>str_repeat('a',64),'apagar'=>40.0,'pagament'=>40.0,'observacio_certificat'=>''];
$document=str_repeat('c',64);
$context=Certificate::previewContext(42,'DIGITAL',$legacy,$document);
Certificate::assertPreviewContext(42,'DIGITAL',$legacy,0,$context,$document);
Certificate::assertPreviewContext(42,'DIGITAL',array_replace($legacy,['observacio_certificat'=>'new concurrent entry']),0,$context,$document);
$corrected=$legacy+['projection_revision'=>7,'academic_dni'=>'NEW'];
$correctedContext=Certificate::previewContext(42,'DIGITAL',$corrected,$document);
Certificate::assertPreviewContext(42,'DIGITAL',$corrected,7,$correctedContext,$document);
foreach ([
 [43,'DIGITAL',$legacy,0,$context,$document],
 [42,'PAPER',$legacy,0,$context,$document],
 [42,'DIGITAL',array_replace($legacy,['identity_snapshot'=>str_repeat('b',64)]),0,$context,$document],
 [42,'DIGITAL',$corrected,0,$context,$document],
 [42,'DIGITAL',$corrected,7,$context,$document],
 [42,'DIGITAL',$legacy,7,$correctedContext,$document],
 [42,'DIGITAL',$legacy,0,$context,str_repeat('d',64)],
] as $args) {
    try { Certificate::assertPreviewContext(...$args); }
    catch (RuntimeException $e) { if ($e->getCode()===409) continue; throw $e; }
    throw new LogicException('Stale preview accepted');
}
echo "CERTIFICATE_PREVIEW_CONTEXT: original and projected revision, exact enrollment/format, changed source rejected PASS\n";
