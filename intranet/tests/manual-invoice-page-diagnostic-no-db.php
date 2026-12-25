<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(2); }
require_once dirname(__DIR__).'/app/ManualInvoicePageDiagnostic.php';
require_once dirname(__DIR__).'/app/IntranetErrorPage.php';
$checks=0;
$check=static function(bool $ok,string $label) use (&$checks):void {
    ++$checks;
    if(!$ok) throw new RuntimeException($label);
};
$root=dirname(__DIR__);
$stage='REQUEST';
ManualInvoicePageDiagnostic::assertDependencies($root,$stage,ManualInvoicePageDiagnostic::PAGE_FILES);
ManualInvoicePageDiagnostic::assertDependencies($root,$stage,ManualInvoicePageDiagnostic::FORM_FILES);
ManualInvoicePageDiagnostic::assertDependencies($root,$stage,ManualInvoicePageDiagnostic::AJAX_FILES);
ManualInvoicePageDiagnostic::assertDependencies($root,$stage,ManualInvoicePageDiagnostic::NOTIFICATION_FILES);
$check($stage==='PAGE_DEPENDENCIES','DEPENDENCIES_PRESENT');
try {
    ManualInvoicePageDiagnostic::assertDependencies($root,$stage,['FORM_JS'=>'public/js/__missing_fixture__.js']);
    throw new LogicException('MISSING_NOT_REJECTED');
} catch (RuntimeException $error) {
    $check($error->getCode()===503 && $stage==='FORM_JS','MISSING_DEPENDENCY_503');
}
$log=tempnam(sys_get_temp_dir(),'manual-page-');
if($log===false) throw new RuntimeException('LOG_FIXTURE_UNAVAILABLE');
try {
    $old=ini_get('error_log');
    ini_set('error_log',$log);
    $reference=ManualInvoicePageDiagnostic::report('ACL_QUERY',503,new RuntimeException('SENSITIVE_FIXTURE'));
    $line=(string)file_get_contents($log);
    $check(preg_match('/^[a-f0-9]{16}$/D',$reference)===1,'REFERENCE_FORMAT');
    $check(str_contains($line,'ref='.$reference.' stage=ACL_QUERY http=503'),'CORRELATION');
    $check(!str_contains($line,'SENSITIVE_FIXTURE'),'NO_EXCEPTION_MESSAGE');
    $other=ManualInvoicePageDiagnostic::report('SENSITIVE_STAGE',503,new RuntimeException('fixture'));
    $line=(string)file_get_contents($log);
    $check(str_contains($line,'ref='.$other.' stage=UNKNOWN')&&!str_contains($line,'SENSITIVE_STAGE'),'STAGE_ALLOWLIST');
    $html=IntranetErrorPage::markup(503,'manual-invoice',$reference);
    $check(str_contains($html,'Crear factura manual')&&str_contains($html,$reference),'ERROR_LAYOUT_REFERENCE');
    $check(!str_contains(IntranetErrorPage::markup(503,'manual-invoice','<script>bad</script>'),'<script>'),'NO_REFLECTION');
    $check(str_contains(IntranetErrorPage::markup(422,'manual-invoice',$reference),'Error 422'),'HTTP_422');
} finally {
    ini_set('error_log',(string)$old);
    unlink($log);
}
echo "PASS $checks manual page diagnostics (offline)\n";
