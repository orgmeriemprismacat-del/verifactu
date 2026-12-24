<?php

declare(strict_types=1);

/**
 * UC-014/049/058: independent postcommit workers, safe fiscal attachment and
 * DEVelopment-only Comvive routing. No live SQL/SMTP/AEAT, files or invoices.
 */
if (PHP_SAPI !== 'cli' || count($argv) !== 1) exit(2);
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Service\CoursePaymentFiscalMailAttachment;
use Prisma\Sif\Exception\SifException;

final class Uc014MailReadyPdo extends PDO
{
    public int $queries = 0;
    public array $responses;
    public function __construct(array $responses) { $this->responses = $responses; }
    public function inTransaction(): bool { return false; }
    public function prepare(string $sql, array $options = []): PDOStatement|false
    {
        ++$this->queries;
        $kind = str_contains($sql, 'FROM factura_documents') ? 'document' : 'invoice';
        return new Uc014MailReadyStmt($this->responses[$kind] ?? []);
    }
}
final class Uc014MailReadyStmt extends PDOStatement
{
    public function __construct(private array $rows) {}
    public function execute(?array $params = null): bool { return true; }
    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array { return $this->rows; }
}
$passed = 0;
$failed = 0;
$check = static function (string $label, bool $ok) use (&$passed,&$failed): void {
    echo ($ok ? 'PASS' : 'FAIL'), ' ', $label, PHP_EOL;
    if ($ok) ++$passed; else ++$failed;
};
$uuid='01234567-89ab-4cde-8fed-0123456789ab';
$invoice = static fn(string $aeat): array => [
    'UUID_FACTURA'=>$uuid,'NUM_VISIBLE'=>'A2026/002922',
    'ESTAT_FACTURA'=>'ISSUED', 'ESTAT_AEAT'=>$aeat
];
// Explicit process-local flag avoids dependence on the developer's runtime.
require_once dirname(__DIR__) . '/config/load-runtime-secrets.php';
putenv('SIF_AEAT_ENABLED=1');
$guard = new CoursePaymentFiscalMailAttachment();
$test = static fn(array $responses) => new Uc014MailReadyPdo($responses);

foreach(['PENDING','RETRY','PROCESSING'] as $aeat) {
    $db=$test(['invoice'=>[$invoice($aeat)]]);
    $r=$guard->prepare($db,$uuid,'billing@example.test','');
    $check('AEAT ' . $aeat . ' waits without claiming PDF or SMTP',
        $r === ['ready'=>false,'reason'=>'WAIT_AEAT'] && $db->queries === 1);
}
foreach(['REJECTED','DEAD_LETTER','REVIEW'] as $aeat) {
    $db=$test(['invoice'=>[$invoice($aeat)]]);
    $r=$guard->prepare($db,$uuid,'billing@example.test','');
    $check('AEAT ' . $aeat . ' requires manual fiscal review',
        $r === ['ready'=>false,'reason'=>'REVIEW_AEAT'] && $db->queries===1);
}
foreach (['ACCEPTED', 'ACCEPTED_WITH_ERRORS'] as $aeat) {
    $db=$test(['invoice'=>[$invoice($aeat)],'document'=>[]]);
    $check($aeat . ' invoice waits for missing PDF (not generated inside SMTP)',
        $guard->prepare($db,$uuid,'billing@example.test','') ===
        ['ready'=>false,'reason'=>'WAIT_PDF'] && $db->queries===2);
}

$blocked = static function (Uc014MailReadyPdo $db, string $uuid, string $email) use ($guard): bool {
    try { $guard->prepare($db,$uuid,$email,''); }
    catch(SifException) { return true; }
    return false;
};
$db=$test(['invoice'=>[]]);
$check('missing fiscal invoice fails closed', $blocked($db,$uuid,'billing@example.test'));
$db=$test(['invoice'=>[$invoice('ACCEPTED'),$invoice('ACCEPTED')]]);
$check('ambiguous fiscal invoice fails closed', $blocked($db,$uuid,'billing@example.test'));
$db=$test(['invoice'=>[$invoice('ACCEPTED')],'document'=>[
    ['STORAGE_REF'=>'one.pdf','PATH_FITXER'=>'','HASH_FITXER'=>str_repeat('a',64)],
    ['STORAGE_REF'=>'two.pdf','PATH_FITXER'=>'','HASH_FITXER'=>str_repeat('b',64)]
]]);
$check('multiple READY fiscal PDFs require review',
    $blocked($db,$uuid,'billing@example.test'));
$db=$test(['invoice'=>[$invoice('PENDING')]]);
$check('invalid notification invoice UUID blocked before PDO',
    $blocked($db,'not-uuid','billing@example.test') && $db->queries===0);
$db=$test(['invoice'=>[$invoice('PENDING')]]);
$check('invalid billing recipient blocked before PDO',
    $blocked($db,$uuid,'bad email') && $db->queries===0);

$root=dirname(__DIR__);
$sender=(string) file_get_contents($root.'/scripts/process-course-notification-outbox.php');
$prefix=strpos($sender,'$preparedAttachment = $attachmentGuard->prepare(');
$claim=strpos($sender,'$claim = $delivery->claim(');
$attach=strpos($sender,'$mail->addStringAttachment(');
$after=strpos($sender,'$latestAttachment = $attachmentGuard->prepare(');
$smtp=strpos($sender,'$accepted = $mail->send();');
$check('invoice proof and PDF bytes before durable SMTP claim',
    $prefix!==false&&$attach!==false&&$claim!==false&&$prefix<$attach&&$attach<$claim);
$check('AEAT, fiscal contact and PDF hash rechecked after claim before SMTP',
    $after!==false&&$claim<$after&&$after<$smtp
    &&str_contains($sender,"$"."preparedAttachment['sha256']"));

$guardSource=(string) file_get_contents($root.'/src/Service/CoursePaymentFiscalMailAttachment.php');
$check('guard reuses UC049 frozen recipient and private document custody',
    str_contains($guardSource,'Uc049FiscalAttachmentRecipientGuard')
    &&str_contains($guardSource,'PrivateDocumentStore')
    &&!str_contains($guardSource,'issueInvoice(')
    &&!str_contains($guardSource,'registerPayment('));

$cronScripts=[
    'comvive-postpayment-aeat-test.php'=>[
        'SIF_POSTPAYMENT_AEAT_TEST_DEV_ENABLED','run-aeat-worker.php','--send-test'],
    'comvive-postpayment-pdf.php'=>[
        'SIF_POSTPAYMENT_PDF_DEV_ENABLED','run-document-worker.php'],
    'comvive-postpayment-course-mail.php'=>[
        'SIF_POSTPAYMENT_COURSE_SMTP_DEV_ENABLED','process-course-notification-outbox.php'],
];
foreach($cronScripts as $file=>$markers){
    $body=(string)file_get_contents($root.'/scripts/'.$file);
    $ok=str_contains($body,"PHP_SAPI !== 'cli'")
        &&($file === 'comvive-postpayment-aeat-test.php'
            ? str_contains($body,"getenv('SIF_ENV') !== 'development'")
            : str_contains($body,"!in_array(getenv('SIF_ENV'), ['development', 'preproduction'], true)"))
        &&str_contains($body,"!== '1'")
        &&str_contains($body,'PostPaymentCronResultRecorder');
    foreach($markers as $marker) $ok=$ok&&str_contains($body,$marker);
    $check('private gated Comvive worker: '.$file,$ok);
}
$inspector=(string)file_get_contents($root.'/src/Service/PostPaymentPipelineInspector.php');

$check('inspector reads AEAT canonical global head/hold without queue writes',
    str_contains($inspector, 'FiscalQueueMetricsRepository())->snapshot($db)')
    && str_contains($inspector, "'head_status'")
    && str_contains($inspector, "'unresolved_dead_letter'")
    && str_contains($inspector, "'flow_control_hold'")
    && !str_contains($inspector, 'runOnce('));
$check('inspector preserves independent AEAT readiness and QR policy',
    str_contains($inspector, "'technical_ready' =>")
    && str_contains($inspector, "'aeat_send_enabled' =>")
    && str_contains($inspector, "'ready_to_send' =>")
    && str_contains($inspector, "'fiscal_qr_enabled_for_new_invoices' =>")
    && str_contains($inspector, 'FiscalRuntimeFlags::qrEnabled()'));
$launch=(string)file_get_contents($root.'/scripts/comvive-postpayment-pipeline-inspect.php');
$check('combined triage is read-only and CLI-only',
    str_contains($launch,"PHP_SAPI !== 'cli'")
    &&str_contains($launch,"'mode' => 'READ_ONLY'")
    &&str_contains($inspector,'document_job')
    &&str_contains($inspector,'fiscal_queue')
    &&str_contains($inspector,'notification_outbox')
    &&!str_contains($inspector,'INSERT INTO ')
    &&!str_contains($inspector,'UPDATE '));

$manifest=json_decode((string)file_get_contents($root.'/config/pay-domain-deployment.json'),true,512,JSON_THROW_ON_ERROR);
$required=[
    'src/Service/CoursePaymentFiscalMailAttachment.php',
    'src/Service/PostPaymentPipelineInspector.php',
    'src/Service/PostPaymentCronResultRecorder.php',
    'scripts/comvive-postpayment-aeat-test.php',
    'scripts/comvive-postpayment-pdf.php',
    'scripts/comvive-postpayment-course-mail.php',
    'scripts/comvive-postpayment-pipeline-inspect.php',
];
$counts=array_map(static fn(string $x):int=>count(array_filter(
    $manifest['sifFiles']??[],static fn(mixed $v):bool=>$v===$x
)), $required);
$check('all 7 release dependencies declared exactly once',
    !in_array(0,$counts,true) && !array_filter($counts,static fn(int $v):bool=>$v!==1));

echo "UC014 three postpayment workers + fiscal PDF: {$passed} PASS / {$failed} FAIL (no network/DB)\n";
exit($failed===0?0:1);
