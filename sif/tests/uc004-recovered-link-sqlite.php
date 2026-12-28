<?php
declare(strict_types=1);
require __DIR__.'/../src/autoload.php';

use Prisma\Sif\Service\InvoiceBeforePaymentCommandService;

// Isolated in-memory test; never connects to WEB/PAY or creates a fiscal document.
function check(bool $ok,string $label): void {
    if (!$ok) throw new RuntimeException($label);
    echo "PASS ".$label."\n";
}
$db=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$web=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$hash=str_repeat('a',64);
$uuid='11111111-1111-4111-8111-111111111111';
$result=['ok'=>true,'idempotency_reused'=>true,'action'=>'confirm','fingerprint_verified'=>true,
    'fiscal_confirmation_hash'=>$hash,'fingerprint'=>$hash,'payment_registered'=>false,
    'emesa_abans_cobrament'=>1,'uuid_factura'=>$uuid,'invoice_status'=>'ISSUED','payment_status'=>'PENDING',
    'mail_delivery'=>['status'=>'NOT_REQUESTED','destination'=>'NONE']];
$count=0;
$loader=static function()use(&$count,$web):PDO{++$count;return $web;};
putenv('SIF_ENV=test');
check(InvoiceBeforePaymentCommandService::resumeRecoveredLink($db,$result,'operator',$loader)===$result && $count===0,
    'disabled gate leaves exact result and does not open WEB');

// Values only in this test process: exercise the existing DEV admission path.
foreach(['SIF_ENV'=>'development','SIF_UC004_TRANSITIONAL_DEV_ENABLED'=>'1','SIF_INVOICE_PAYMENT_LINK_DEV_ENABLED'=>'1',
    'SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_DEV'=>'1','SIF_REDSYS_COURSE_CUTOVER_ENABLED'=>'1',
    'SIF_REDSYS_COURSE_LEGACY_DRAIN_CONFIRMED'=>'1','SIF_AEAT_ENABLED'=>'0','SIF_FISCAL_QR_ENABLED'=>'0'] as $k=>$v)putenv("$k=$v");
foreach([['invoice_status'=>'RECTIFIED'],['payment_status'=>'PAID'],['payment_status'=>'PARTIALLY_PAID'],
    ['fingerprint_verified'=>false],['fiscal_confirmation_hash'=>str_repeat('b',64)],['payment_registered'=>true],
    ['idempotency_reused'=>false],['action'=>'preview']] as $delta){
    $changed=array_replace($result,$delta);
    check(InvoiceBeforePaymentCommandService::resumeRecoveredLink($db,$changed,'operator',$loader)===$changed,
        'no postcommit continuation for '.json_encode($delta));
}
check($count===0,'no WEB opened for nonrecoverable or subsequently settled result');
$db->beginTransaction();
check(InvoiceBeforePaymentCommandService::resumeRecoveredLink($db,$result,'operator',$loader)===$result && $count===0,
    'no postcommit continuation inside fiscal transaction');
$db->rollBack();
$db->exec('CREATE TABLE factura_rectificacio(UUID_FACTURA_RECTIFICADA TEXT,UUID_FACTURA_RECTIFICATIVA TEXT,MODE_RECTIFICACIO TEXT)');
$db->exec('CREATE TABLE commercial_operation(UUID_OPERATION TEXT,SOURCE_TYPE TEXT,SOURCE_ID TEXT)');
$db->exec('CREATE TABLE commercial_operation_line(UUID_OPERATION TEXT,UUID_LINE TEXT)');
$db->exec('CREATE TABLE operation_line_invoice_link(UUID_LINE TEXT,FACTURA_LINE_ID INTEGER)');
$db->exec('CREATE TABLE factura_linia(ID INTEGER,UUID_FACTURA TEXT)');
$db->exec('CREATE TABLE invoice_payment_link(UUID_FACTURA TEXT,VERSION_NO INTEGER,STATE TEXT,PUBLIC_ID TEXT)');
$db->prepare("INSERT INTO invoice_payment_link VALUES(?,2,'ACTIVE','private')")->execute([$uuid]);
$expected=$result+['invoice_payment_link'=>['state'=>'ACTIVE','version'=>2]];
check(InvoiceBeforePaymentCommandService::resumeRecoveredLink($db,$result,'operator',$loader)===$expected,
    'existing link reused by actual custody owner; no bearer or new mail');
check(InvoiceBeforePaymentCommandService::resumeRecoveredLink($db,$result,'operator',$loader)===$expected
    && (int)$db->query('SELECT COUNT(*) FROM invoice_payment_link')->fetchColumn()===1,
    'exact repeat preserves existing publication');
$db->exec("UPDATE invoice_payment_link SET STATE='REVOKED',VERSION_NO=3");
$revoked=InvoiceBeforePaymentCommandService::resumeRecoveredLink($db,$result,'operator',$loader);
check($revoked['invoice_payment_link']===['state'=>'REVOKED','version'=>3],'retired link never rotated on retry');
$broken=static function():PDO{throw new RuntimeException('fixture WEB unavailable');};
$review=InvoiceBeforePaymentCommandService::resumeRecoveredLink($db,$result,'operator',$broken);
check($review===$result+['invoice_payment_link'=>['state'=>'REVIEW_REQUIRED']],'WEB outage preserves committed fiscal result and original no-mail choice');

// A fiscal V7 result with an unfinished WEB projection must report REVIEW
// even when link publication is disabled; it never reinvokes the F1 issuer.
putenv('SIF_INVOICE_PAYMENT_LINK_DEV_ENABLED=0');
putenv('SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_DEV=0');
$projection=$result+['projection_required'=>true];
$before=$count;
check(InvoiceBeforePaymentCommandService::resumeRecoveredLink($db,$projection,'operator',$loader)
    ===$projection+['projection_status'=>'REVIEW']&&$count===$before,
    'V7 projection recovery is independent of payment link flag and respects closed fence');
