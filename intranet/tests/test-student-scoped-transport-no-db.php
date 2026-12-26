<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli') exit(2);
require_once dirname(__DIR__).'/app/SifInternalApiClient.php';
// Synthetic configuration only. No signed request or network access.
$vars=['SIF_ENV'=>'development','SIF_INTERNAL_API_KEY_ID'=>'test-key','SIF_INTERNAL_API_SECRET'=>'test-secret',
    'SIF_INTERNAL_API_URL'=>'https://pay-dev.prisma.cat/api/factures/query.php',
    'SIF_INTERNAL_QUERY_API_URL'=>'','SIF_INTERNAL_API_SIGNED_PATH'=>'/api/factures/query.php',
    'SIF_STUDENT_ECONOMIC_API_URL'=>'','SIF_INTERNAL_STUDENT_ECONOMICS_SIGNED_PATH'=>'/api/students/economics.php',
    'SIF_COURSE_CHANGE_MANAGE_API_URL'=>'http://unrelated.invalid/',
    'SIF_INVOICE_ISSUE_API_URL'=>'http://unrelated.invalid/'];
foreach ($vars as $k=>$v) putenv($k.'='.$v);
$guard=new ReflectionMethod(SifInternalApiClient::class,'assertScopedRequest');
$read=SifInternalApiClient::forStudentConsultation();
$read->assertDevStudentEconomicsTransport();
$root='https://pay-dev.prisma.cat';
$path='/api/students/economics.php';
$guard->invoke($read,$root.$path,$path,['id_insc'=>42]);
$guard->invoke($read,$root.$path,$path,['action'=>'direct_charge_methods']);
$guard->invoke($read,$root.$path,$path,['action'=>'selected_enrollment_documents','id_insc'=>42]);
$reject=static function(callable $fn):void {
    try { $fn(); } catch (RuntimeException $e) { if (in_array($e->getCode(),[403,503],true)) return; throw $e; }
    throw new LogicException('Invalid scoped operation allowed');
};
$reject(fn()=>$guard->invoke($read,$root.$path,$path,['action'=>'manual_invoice_discovery_access']));
$reject(fn()=>$guard->invoke($read,$root.'/api/factures/issue.php','/api/factures/issue.php',[]));
$payer=SifInternalApiClient::forStudentConsultation('PAYER');
$guard->invoke($payer,$root.'/api/payment-access/contact.php','/api/payment-access/contact.php',['action'=>'READ']);
$reject(fn()=>$guard->invoke($payer,$root.$path,$path,['id_insc'=>42]));
putenv('SIF_STUDENT_ECONOMIC_API_URL=https://pay-dev.prisma.cat/api/students/economics.php');
putenv('SIF_INTERNAL_API_URL=https://unrelated.invalid/path');
SifInternalApiClient::forStudentConsultation()->assertDevStudentEconomicsTransport();
$reject(fn()=>SifInternalApiClient::forStudentConsultation('PAYER'));
putenv('SIF_STUDENT_ECONOMIC_API_URL=https://pay-dev.prisma.cat/api/students/economics.php?x=1');
$reject(fn()=>SifInternalApiClient::forStudentConsultation());
putenv('SIF_STUDENT_ECONOMIC_API_URL=https://pay-dev.prisma.cat/api/students/economics.php');
putenv('SIF_INTERNAL_STUDENT_ECONOMICS_SIGNED_PATH=/api/factures/issue.php');
$reject(fn()=>SifInternalApiClient::forStudentConsultation());
echo "SCOPED_STUDENT_TRANSPORT: independent read, exact route and action guards PASS\n";
