<?php
declare(strict_types=1);
/**
 * One-shot, no arguments. Only PAY-DEV private CLI. No simulated callbacks,
 * no persistence in SIF/WEB, no AEAT/PDF job/outbox/real bank call.
 * The only external operation is test SMTP addressed to the configured QA inbox.
 */
if (PHP_SAPI!=='cli') { http_response_code(404); exit(2); }
umask(0077);
$root=dirname(__DIR__);

use Prisma\Sif\Qa\FractionPostpaymentFixture as Fixture;
use Prisma\Sif\Contract\QrCodePngEncoderInterface;
use Prisma\Sif\Service\AeatInvoiceQrUrlBuilder;
use Prisma\Sif\Service\FiscalRuntimeFlags;
use Prisma\Sif\Service\NotificationPhpMailerTransport;
use Prisma\Sif\Service\PdfEngineFactory;
use Prisma\Sif\Service\VerifactuFiscalPdfRenderer;

$run='QA-FRACTION-POSTPAYMENT-20261231-R1';
$private=$root.'/private';
$stage='CLI_ARGUMENTS'; $dir=null; $config=null;
$report=['run'=>$run,'runner_revision'=>'R1-FRACTION-PREFLIGHT-20261231','mode'=>'SYNTHETIC_NO_PERSISTENCE',
    'bank_call'=>false,'aeat_call'=>false,'invoice_persisted'=>false,'payment_persisted'=>false,'outbox_persisted'=>false,
    'checks'=>[],'status'=>'BLOCKED'];
$write=static function(string $file,string $bytes): void {
    // All destinations are fresh, private fixed names. No overwrite/symlinks.
    $h=fopen($file,'xb'); if ($h===false) throw new RuntimeException('QA_FILE_CREATE');
    try {
        $len=strlen($bytes); $offset=0;
        while ($offset<$len) {
            $n=fwrite($h,substr($bytes,$offset)); if (!$n) throw new RuntimeException('QA_FILE_WRITE');
            $offset+=$n;
        }
        if (!fflush($h)) throw new RuntimeException('QA_FILE_FLUSH');
    } finally { fclose($h); }
};
try {
    if (count($argv??[])!==1) throw new RuntimeException('QA_NO_ARGUMENTS');
    $stage='AUTOLOAD';
    if (!is_readable($root.'/src/autoload.php')) throw new RuntimeException('QA_AUTOLOAD_UNAVAILABLE');
    require $root.'/src/autoload.php';
    $stage='CONFIG';
    if (!is_readable($root.'/config/sif.php')) throw new RuntimeException('QA_CONFIG_UNAVAILABLE');
    $config=require $root.'/config/sif.php';
    if (($config['env']??null)!=='development'||getenv('SIF_ENV')!=='development') throw new RuntimeException('QA_DEV_ONLY');
    $stage='SCHEMA_CONFIG';
    $schema=static function(mixed $dsn): ?string {
        if (!is_string($dsn)||!str_starts_with($dsn,'mysql:')) return null;
        $names=[];
        foreach(explode(';',substr($dsn,6)) as $part) {
            if(preg_match('/^dbname=([^;]+)$/iD',$part,$m)===1) $names[]=$m[1];
        }
        return count($names)===1?$names[0]:null;
    };
    if ($schema($config['db']['dsn']??null)!=='sif_dev'
        || $schema($config['legacy_db']['dsn']??null)!=='web_dev') throw new RuntimeException('QA_SCHEMA_CONFIG_NOT_DEV');
    $stage='FISCAL_FLAGS';
    // Never set, unset or override any runtime variable.
    if (FiscalRuntimeFlags::aeatEnabled() || FiscalRuntimeFlags::qrEnabled()
        || ($config['aeat']['send_enabled']??null)!==false || ($config['documents']['fiscal_qr_enabled']??null)!==false) {
        throw new RuntimeException('QA_AEAT_OR_QR_NOT_EXPLICITLY_OFF');
    }
    $report['checks']['flags']=['aeat'=>false,'qr'=>false,'changed'=>false];
    $stage='FIXTURE_BOOTSTRAP';
    if (!is_readable(__DIR__.'/qa-fraction-postpayment-fixtures-20261231.php')) throw new RuntimeException('QA_FIXTURE_UNAVAILABLE');
    require __DIR__.'/qa-fraction-postpayment-fixtures-20261231.php';
    if (Fixture::RUN!==$run) throw new RuntimeException('QA_DEPLOYMENT_REVISION_MISMATCH');
    $stage='PRIVATE_OUTPUT';
    if (is_link($private)||!is_dir($private)||realpath($private)!==$private) throw new RuntimeException('QA_PRIVATE_DIRECTORY');
    $candidate=$private.'/qa-fraction-postpayment-20261231-r1';
    // Atomic one-shot reservation, even if a cron fires concurrently. Never retry
    // SMTP on a previous/ambiguous run; review the stored per-message journal.
    if (file_exists($candidate)||is_link($candidate)) throw new RuntimeException('QA_ALREADY_RUN');
    if (!@mkdir($candidate,0700)) {
        // A concurrent runner may have reserved the same name meanwhile.
        if (file_exists($candidate)||is_link($candidate)) throw new RuntimeException('QA_ALREADY_RUN');
        throw new RuntimeException('QA_OUTPUT_DIRECTORY_CREATE_FAILED');
    }
    $dir=$candidate;
    $stage='PDF_RENDERER';
    $documents=(array)$config['documents'];
    $configured=(array)($config['issuer']??[]);
    $issuer=['name'=>trim((string)($configured['name']??'')),'nif'=>strtoupper(trim((string)($configured['nif']??''))),
        'address'=>trim((string)getenv('SIF_ISSUER_ADDRESS')),'postal_code'=>trim((string)getenv('SIF_ISSUER_POSTAL_CODE')),
        'city'=>trim((string)getenv('SIF_ISSUER_CITY')),'province'=>trim((string)getenv('SIF_ISSUER_PROVINCE')),
        'country'=>trim((string)getenv('SIF_ISSUER_COUNTRY'))];
    $engine=PdfEngineFactory::forFiscalDocuments($documents);
    $qr=new class implements QrCodePngEncoderInterface {
        public int $calls=0;
        public function encode(string $payload,string $errorCorrection='M'): string {
            ++$this->calls; throw new RuntimeException('QA_UNEXPECTED_QR');
        }
    };
    $renderer=new VerifactuFiscalPdfRenderer($engine,$qr,new AeatInvoiceQrUrlBuilder(
        'https://example.invalid/qa-no-qr','0.5.0'),
        $issuer['nif'],$issuer['name'],(int)($documents['qr_size_mm']??35),true);
    $when=new DateTimeImmutable('now',new DateTimeZone('Europe/Madrid'));
    $messages=[];
    $stage='PURE_FRACTION_CONTRACTS';
    $cases=Fixture::buildAll($issuer,$when);
    $report['checks']['shared_atomic_runtime_enabled']=(new \Prisma\Sif\Service\SharedReceiptRuntimePolicy())->enabled();
    $report['checks']['pack_group_operational_settlement']='NOT_EXECUTED; see shared_route per fraction';
    foreach ($cases as $source=>$built) {
        $stage='RENDER_'.$source;
        $result=$renderer->render($built['snapshot'],['DOCUMENT_TYPE'=>'PDF']);
        $pdf=$result['contents']??null;
        if (!is_string($pdf)||!str_starts_with($pdf,'%PDF-')||preg_match('/%%EOF[ \t\r\n]*\z/',$pdf)!==1||$qr->calls!==0) {
            throw new RuntimeException('QA_PDF_INVALID');
        }
        $pdfName='PROVA-SINTETICA-SENSE-VALIDESA-'.$source.'.pdf';
        $write($dir.'/'.$pdfName,$pdf);
        $write($dir.'/correu-'.$source.'.html',$built['mail']['html']);
        $write($dir.'/correu-'.$source.'.txt',$built['mail']['text']);
        $report['checks'][$source]=['fiscal_plan'=>$built['plan']['fiscal_action'],'amount'=>$built['receipt'],'paid_after'=>$built['plan']['paid_after'],'fiscal_recipient'=>$built['billing']['nif'],'shared_route'=>$built['shared_route'],
            'pending'=>$built['plan']['pending_payment_after'],'pdf'=>'GENERATED','pdf_bytes'=>strlen($pdf),
            'pdf_sha256'=>hash('sha256',$pdf),'qr_encoder_calls'=>$qr->calls,'mail_template'=>'RENDERED','smtp'=>'NOT_ATTEMPTED','qa_archive_copy'=>'NOT_ATTEMPTED'];
        $messages[$source]=$built['mail']+['to'=>$built['billing']['email'],'to_name'=>$built['billing']['name'],
            'archive_payment_copy'=>false,'attachments'=>[['name'=>$pdfName,'bytes'=>$pdf]]];
    }
    $stage='SMTP_PREFLIGHT';
    $qa=trim((string)getenv('SIF_DEV_SMTP_TEST_RECIPIENT'));
    if (getenv('SIF_NOTIFICATION_SMTP_ENABLED')!=='1'||!\Prisma\Sif\Service\CourseLegacyNoticePolicy::smtpRecipientPolicyReady()||!filter_var($qa,FILTER_VALIDATE_EMAIL)||strpbrk($qa,"\r\n\0")!==false
        || \Prisma\Sif\Service\PaymentResguardCopyPolicy::matchesRecipient($qa)
        || in_array(strtolower($qa),['gestio@prisma.cat','secretaria@prisma.cat','suport.informatic@prisma.cat','resguard.gestio@prisma.cat','resguard.secretaria@prisma.cat'],true)) {
        throw new RuntimeException('QA_SMTP_INBOX_NOT_READY');
    }
    // Use the canonical dated payment profile and the same verified
    // independent read-only session as the DEV manual-mail cron, not
    // the broader operational grant fence. Do not fall back to another
    // sender or change any flags. ConnectionFactory returns no PDO.
    $stage='SMTP_PROFILE';
    $smtp=\Prisma\Sif\Database\ConnectionFactory::resolveQaPostpaymentSmtpProfile($config);
    $report['checks']['smtp_profile']='ORIGINAL_WEB_DEV_VERIFIED_READ_ONLY';
    $smtp['env']='development'; $smtp['dev_test_recipient']=$qa; $smtp['reply_to']='';
    $stage='SMTP_TRANSPORT_CONFIG';
    if (!NotificationPhpMailerTransport::smtpConfigurationValid($smtp)) {
        throw new RuntimeException('QA_SMTP_TRANSPORT_CONFIG_INVALID');
    }
    $stage='SMTP_PHPMAILER';
    foreach(['Exception.php','SMTP.php','PHPMailer.php'] as $file) {
        if (!is_readable($root.'/vendor/phpmailer/src/'.$file)) throw new RuntimeException('QA_SMTP_PHPMAILER_UNAVAILABLE');
    }
    $stage='SMTP_TLS';
    if (!in_array('tls',stream_get_transports(),true)) throw new RuntimeException('QA_SMTP_TLS_UNAVAILABLE');
    $stage='SMTP_TRANSPORT_SETUP';
    $transport=new NotificationPhpMailerTransport($smtp);
    unset($smtp,$qa);
    foreach ($messages as $source=>$message) {
        $stage='SMTP_'.$source;
        // Durable filesystem evidence precedes each send. Ambiguous SMTP is
        // never retried automatically: the one-shot directory already exists.
        $write($dir.'/smtp-'.$source.'-attempted.txt',Fixture::RUN.' '.$source."\n");
        $report['checks'][$source]['smtp']='OUTCOME_UNCERTAIN';
        $transport->send($message,Fixture::RUN.'|'.$source);
        $write($dir.'/smtp-'.$source.'-accepted.txt',"SMTP_ACCEPTED_NOT_MAILBOX_PROOF\n");
        $report['checks'][$source]['smtp']='ACCEPTED_NOT_MAILBOX_PROOF';
        // Same rendered confirmation/PDF as an archive copy, but separately
        // labeled and delivered only to QA. Never address a real archive.
        $stage='SMTP_QA_COPY_'.$source;
        $copy=$message;
        $copy['subject']='[CÒPIA QA RESGUARD] '.$copy['subject'];
        $write($dir.'/smtp-'.$source.'-qa-copy-attempted.txt',Fixture::RUN.' '.$source."\n");
        $report['checks'][$source]['qa_archive_copy']='OUTCOME_UNCERTAIN';
        $transport->send($copy,Fixture::RUN.'|'.$source.'|QA_COPY');
        $write($dir.'/smtp-'.$source.'-qa-copy-accepted.txt',"SMTP_ACCEPTED_NOT_MAILBOX_PROOF\n");
        $report['checks'][$source]['qa_archive_copy']='ACCEPTED_NOT_MAILBOX_PROOF';
    }
    $stage='COMPLETE';
    $report['status']='PASS_SYNTHETIC_PREVIEWS_NOT_OPERATIONAL_SETTLEMENT';
    $report['ok']=true;
} catch (Throwable $e) {
    // No exception text, receipt evidence, config details or recipients.
    $report['status']='REVIEW_REQUIRED';$report['ok']=false;$report['blocked_stage']=$stage;
    $report['exception_class']=get_class($e);
    $cause=$e->getMessage();
    if (preg_match('/^QA_[A-Z0-9_]+$/D',$cause)===1
        || ($stage==='CONFIG' && (in_array($cause,[
            'SIF_TEST_DATABASE_TARGET_NOT_ISOLATED','SIF_DB_ENVIRONMENT_UNKNOWN',
            'SIF_DB_PASSWORD_REUSED_ACROSS_DATABASES','SIF_DB_USER_REUSED_ACROSS_DATABASES',
        ],true) || preg_match('/^SIF_DB_(?:CREDENTIAL_CONFIGURATION_(?:INVALID|INCOMPLETE)|WRONG_ENVIRONMENT)_(?:DB|LEGACY_DB|LEGACY_INTRANET_DB)$/D',$cause)===1))) {
        $report['reason']=$cause;
    } else {
        $report['reason']=match($stage) {
            'AUTOLOAD'=>'QA_AUTOLOAD_FAILED',
            'CONFIG'=>match($cause) {
                'Ambiguous private runtime secrets location.'=>'QA_RUNTIME_SECRETS_AMBIGUOUS',
                'Private runtime secrets file is not readable.'=>'QA_RUNTIME_SECRETS_UNREADABLE',
                'Private runtime secrets file is invalid.','Private runtime secrets file contains invalid value.'=>'QA_RUNTIME_SECRETS_INVALID',
                default=>'QA_CONFIG_LOAD_FAILED',
            },
            'FIXTURE_BOOTSTRAP'=>'QA_FIXTURE_LOAD_FAILED',
            default=>'QA_STAGE_FAILED',
        };
    }
}
$report['finished_utc']=gmdate('c');
$json=json_encode($report,JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR)."\n";
if ($dir!==null) {
    try { $write($dir.'/resultat.json',$json); }
    catch (Throwable) { fwrite(STDERR,"QA_REPORT_NOT_SAVED\n"); echo $json; exit(1); }
} elseif (getenv('SIF_ENV')==='development'
    && ($config===null || (is_array($config) && ($config['env']??null)==='development'))
    && !is_link($private) && is_dir($private) && realpath($private)===$private) {
    // Report failed preflight independently of the one-shot SEND directory.
    // Never create that directory early, delete it, or reuse its SMTP journal.
    // Restricted to verified DEV and a physical private directory; no secrets.
    try {
        $diagnostic=$private.'/qa-fraction-postpayment-20261231-r1-preflight.json';
        if (file_exists($diagnostic)||is_link($diagnostic)) {
            $diagnostic=$private.'/qa-fraction-postpayment-20261231-r1-preflight-'.gmdate('Ymd-His').'-'.bin2hex(random_bytes(6)).'.json';
        }
        $write($diagnostic,$json);
        fwrite(STDERR,'QA_PREFLIGHT_REPORT_SAVED '.basename($diagnostic).PHP_EOL);
    } catch (Throwable) { fwrite(STDERR,"QA_PREFLIGHT_REPORT_NOT_SAVED\n"); }
} else {
    // If DEV identity/private filesystem cannot be proven, do not write files.
    fwrite(STDERR,"QA_PREFLIGHT_STDOUT_ONLY\n");
}
echo $json;
exit(($report['ok']??false)?0:1);
