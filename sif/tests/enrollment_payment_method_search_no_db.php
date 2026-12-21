<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(2); }
require_once dirname(__DIR__) . '/src/Repository/EnrollmentPaymentMethodSearch.php';
use Prisma\Sif\Repository\EnrollmentPaymentMethodSearch as Search;
$n=0;
$check=static function(bool $ok,string $label) use (&$n):void {
    if (!$ok) throw new RuntimeException($label);
    ++$n;
};
$check(Search::selection('TPV')['methods']===['REDSYS'],'original TPV maps to Redsys');
$check(Search::selection('redsys')['legacy']===['TPV','REDSYS'],'Redsys accepts original TPV');
$check(Search::selection('Transferència')['methods']===['TRANSFERENCIA'],'generic bank transfer');
$check(in_array('BBVA',Search::selection('Transferència')['legacy'],true),'generic transfer includes old BBVA');
$check(Search::selection('Caixa')===['methods'=>['TRANSFERENCIA','MANUAL'],'legacy'=>['Caixa'],'bank'=>'CAIXA'],'specific bank requires recorded Caixa metadata');
$check(Search::selection('BBVA')===['methods'=>['TRANSFERENCIA','MANUAL'],'legacy'=>['BBVA'],'bank'=>'BBVA'],'specific bank requires recorded BBVA metadata');
$check(Search::selection('Manual')['methods']===['MANUAL'],'manual');
$check(Search::selection('Compensació')['methods']===['COMPENSACIO'],'compensation distinct');
$check(Search::selection('Altres')['legacy']===['Altres'],'preserve exact legacy-only option');
foreach (['',"x\x00",str_repeat('x',401)] as $value) {
    try { Search::selection($value); throw new LogicException('Invalid selector accepted'); }
    catch (InvalidArgumentException $e) { $check(true,'invalid selector rejected'); }
}
$doc=['legacy_id'=>'123','invoice_year'=>'2026','seq'=>'42','number'=>'A2026/00042',
      'series'=>'A','entity'=>'Asso','group_id'=>'100'];
$check(Search::documentIdentity($doc)===[123,2026,42],'canonical original identity');
foreach (['number'=>'A2026/00043','invoice_year'=>2025,'seq'=>0,'group_id'=>0,'series'=>'R','entity'=>''] as $k=>$v) {
    try { Search::documentIdentity(array_replace($doc,[$k=>$v])); throw new LogicException('Invalid identity accepted'); }
    catch (RuntimeException|DomainException $e) { $check(true,'invalid identity rejected'); }
}
$receipt=['enrollment_id'=>42,'group_enrollments'=>1,'links'=>1,'old_links'=>1];
$evidence=['registered_payments'=>0,'enrollment_count'=>1,'inconsistent_lines'=>0,'enrollment_id'=>42];
$check(Search::canUseOriginalReceipt($receipt,$evidence),'fiscal-only migration retains verified original receipt');
foreach (['registered_payments'=>1,'enrollment_count'=>2,'inconsistent_lines'=>1,'enrollment_id'=>99] as $k=>$v) {
    $check(!Search::canUseOriginalReceipt($receipt,array_replace($evidence,[$k=>$v])),'reject mixed or ambiguous migration');
}
foreach (['group_enrollments'=>2,'links'=>0,'old_links'=>0,'enrollment_id'=>99] as $k=>$v) {
    $check(!Search::canUseOriginalReceipt(array_replace($receipt,[$k=>$v]),$evidence),'reject ambiguous WEB origin');
}
echo 'ENROLLMENT_PAYMENT_METHOD_SEARCH: ' . $n . ' PASS (pure selection/identity; no DB)' . PHP_EOL;
