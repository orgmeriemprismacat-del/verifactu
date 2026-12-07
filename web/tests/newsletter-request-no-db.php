<?php
declare(strict_types=1);
/** Actual source with local dependency/DB/mail doubles; no SQL engine or transport. */
require_once dirname(__DIR__) . '/app/PrismaWebLayout.php';
require_once PrismaWebLayout::path('inc/NewsletterSubmissionRequest.php');

$web = dirname(__DIR__);
$results = [];
$check = static function (string $name, bool $ok) use (&$results): void { $results[$name] = $ok; };
$reject = static function (array $post, array $query = []): bool {
    try { NewsletterSubmissionRequest::email($post, $query); return false; }
    catch (InvalidArgumentException) { return true; }
};
$email = 'newsletter+tag&unit@example.test';
$token = str_repeat('a', 64);
$valid = ['correu'=>$email, 'comprova'=>''];
$check('valid-email-preserves-local-part', NewsletterSubmissionRequest::email($valid, []) === $email);
$check('case-variants-use-original-confirmation-normalization',
    NewsletterSubmissionRequest::email(['correu'=>strtoupper($email),'comprova'=>''],[])===$email);
foreach ([
    'missing-honeypot'=>['correu'=>$email],
    'array-email'=>['correu'=>[$email], 'comprova'=>''],
    'array-honeypot'=>['correu'=>$email, 'comprova'=>[]],
    'filled-honeypot'=>['correu'=>$email, 'comprova'=>'bot'],
    'invalid-email'=>['correu'=>'not-an-email', 'comprova'=>''],
    'header-injection'=>['correu'=>"a@example.test\r\nBcc: other@example.test", 'comprova'=>''],
    'extra-field'=>$valid + ['confirmed'=>1],
    'overlong-email'=>['correu'=>str_repeat('x', 255).'@example.test', 'comprova'=>''],
] as $name=>$post) $check($name, $reject($post));
$check('query-pii-rejected', $reject($valid, ['correu'=>$email]));
foreach (['development'=>'web-dev.prisma.cat', 'preproduction'=>'web-pre.prisma.cat',
    'production'=>'www.prisma.cat'] as $env=>$host) {
    putenv('SIF_ENV='.$env);
    NewsletterSubmissionRequest::assertWebHost($host);
    $check($env.'-opaque-confirmation-link', NewsletterSubmissionRequest::confirmationUrl($token)
        === 'https://'.$host.'/mailing/subscripcio.php?token='.$token);
    try { NewsletterSubmissionRequest::assertWebHost('pay-dev.prisma.cat'); $ok=false; }
    catch (InvalidArgumentException) { $ok=true; }
    $check($env.'-pay-host-rejected', $ok);
}
putenv('SIF_ENV=production');
NewsletterSubmissionRequest::assertWebHost('prisma.cat');
$check('production-root-alias-preserved', true);
$status = NewsletterSubmissionRequest::dependencyStatus();
$check('current-source-dependency-is-reviewed-presence-only', $status['available']
    && !$status['handlerSemanticsVerified'] && !$status['subscriptionConfirmed']);

$temp = sys_get_temp_dir().'/prisma-newsletter-'.bin2hex(random_bytes(8));
mkdir($temp, 0700, true);
$remove = static function (string $dir) use (&$remove): void {
    if (!is_dir($dir) || is_link($dir)) { if (file_exists($dir) || is_link($dir)) unlink($dir); return; }
    foreach (new FilesystemIterator($dir, FilesystemIterator::SKIP_DOTS) as $file) $remove($file->getPathname());
    rmdir($dir);
};
$run = static function (array $case) use ($web, $temp): array {
    $flat = $case['flat'] ?? false;
    $runtime = $temp.'/case-'.bin2hex(random_bytes(5));
    $app = $runtime.($flat ? '' : '/app');
    $public = $runtime.($flat ? '' : '/public');
    foreach ([$app.'/inc', $public.'/ajax'] as $dir) if (!is_dir($dir)) mkdir($dir, 0700, true);
    copy($web.'/app/PrismaWebLayout.php', $app.'/PrismaWebLayout.php');
    foreach (['NewsletterSubmissionRequest.php','NewsletterConfirmationCapability.php','PrismaPayUrls.php','PublicWebMutationAuthorization.php','NewsletterPayFooterSubmission.php'] as $file)
        copy($web.'/app/inc/'.$file, $app.'/inc/'.$file);
    copy($web.'/public/ajax/mailingNou.php', $public.'/ajax/mailingNou.php');
    file_put_contents($public.'/index.php', '<?php // Fixture public root.');
    if (($case['handler'] ?? '') !== '') {
        mkdir($public.'/mailing', 0700, true);
        $handler = $public.'/mailing/subscripcio.php';
        if ($case['handler'] === 'empty') file_put_contents($handler, '');
        elseif ($case['handler'] === 'outside-symlink') {
            file_put_contents($runtime.'/outside.php', '<?php throw new Exception("Must not execute");');
            symlink($runtime.'/outside.php', $handler);
        } elseif ($case['handler'] === 'parent-symlink') {
            rmdir($public.'/mailing'); mkdir($public.'/other', 0700);
            file_put_contents($public.'/other/subscripcio.php', '<?php throw new Exception("Must not execute");');
            symlink($public.'/other', $public.'/mailing');
        } else file_put_contents($handler, '<?php throw new Exception("Confirmation must not execute in request test");');
    }
    if (($case['private'] ?? '') === 'symlink') {
        mkdir($runtime.'/outside-private',0700);
        symlink($runtime.'/outside-private',$runtime.'/private');
    } elseif (($case['private'] ?? '') === 'unsafe') {
        mkdir($runtime.'/private',0700);
        chmod($runtime.'/private',0777);
    }
    file_put_contents($app.'/ConnexioBBDD_PreparedStatment.php', <<<'PHP'
<?php
$GLOBALS['trace'][]='db-class-loaded';
class ConnexioBBDDSTMT {
    function __construct() {$GLOBALS['trace'][]='db-constructed';}
    function connectarBD() {$GLOBALS['trace'][]='db-connected';}
    function prepare($sql) {$GLOBALS['sql']=$sql; return new NewsletterTestStatement;}
    function closeStmt() {$GLOBALS['trace'][]='statement-closed';}
    function desconectarBD() {$GLOBALS['trace'][]='db-disconnected';}
}
class NewsletterTestStatement {
    function bind_param($type,&$value) {$GLOBALS['binding']=[$type,$value];return true;}
    function execute() {$GLOBALS['trace'][]='request-write-attempt';return $GLOBALS['executeOk'];}
}
PHP);
    file_put_contents($app.'/Mail.php', <<<'PHP'
<?php
$GLOBALS['trace'][]='mail-class-loaded';
class Mail {
    private $message=[];
    function addSubject($v) {$this->message['subject']=$v;}
    function addHeaders(...$v) {$this->message['headers']=$v;}
    function addTo($v) {$this->message['to']=$v;}
    function addMissatge($v) {$this->message['html']=$v;}
    function sendMessage() {$GLOBALS['mailAttempts'][]=$this->message;}
}
PHP);
    $server = ['REQUEST_METHOD'=>$case['method'] ?? 'POST', 'HTTP_HOST'=>$case['host'] ?? 'web-dev.prisma.cat',
        'HTTP_ORIGIN'=>$case['origin'] ?? 'https://web-dev.prisma.cat',
        'HTTP_X_REQUESTED_WITH'=>$case['requestedWith'] ?? 'XMLHttpRequest',
        'HTTP_SEC_FETCH_SITE'=>$case['fetchSite'] ?? '',
        'HTTP_SEC_FETCH_MODE'=>$case['fetchMode'] ?? '',
        'HTTP_SEC_FETCH_DEST'=>$case['fetchDest'] ?? '',
        'HTTP_REFERER'=>$case['referer'] ?? '',
        'CONTENT_TYPE'=>$case['contentType'] ?? 'application/x-www-form-urlencoded',
        'CONTENT_LENGTH'=>(string) ($case['contentLength'] ?? 80),
        'DOCUMENT_ROOT'=>($case['documentRootContainsPrivate']??false)?$runtime:'/unrelated/docroot', 'SCRIPT_FILENAME'=>'/unrelated/script.php'];
    $settings = ['server'=>$server, 'post'=>$case['post'] ?? ['correu'=>'newsletter+tag&unit@example.test','comprova'=>''],
        'get'=>$case['get'] ?? [], 'env'=>$case['env'] ?? 'development',
        'executeOk'=>$case['executeOk'] ?? true, 'endpoint'=>$public.'/ajax/mailingNou.php',
        'errorLog'=>$runtime.'/error.log'];
    $script = $runtime.'/run.php';
    file_put_contents($script, '<?php $settings='.var_export($settings,true).';'. <<<'PHP'
$_SERVER=$settings['server']; $_POST=$settings['post']; $_GET=$settings['get'];
putenv('SIF_ENV='.$settings['env']); putenv('WEB_ALLOWED_ORIGINS');
$GLOBALS['trace']=[];$GLOBALS['mailAttempts']=[];$GLOBALS['executeOk']=$settings['executeOk'];
ini_set('error_log',$settings['errorLog']);
ob_start();
register_shutdown_function(static function(){
    $body=ob_get_clean();
    echo json_encode(['status'=>http_response_code()?:200,'body'=>$body,'trace'=>$GLOBALS['trace'],
        'mailAttempts'=>$GLOBALS['mailAttempts'],'sql'=>$GLOBALS['sql']??null,'binding'=>$GLOBALS['binding']??null]);
});
require $settings['endpoint'];
PHP);
    $process = proc_open([PHP_BINARY, $script], [1=>['pipe','w'],2=>['pipe','w']], $pipes, $temp);
    if (!is_resource($process)) return ['status'=>0,'error'=>'PROCESS_UNAVAILABLE'];
    $out=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);
    fclose($pipes[1]);fclose($pipes[2]);$exit=proc_close($process);
    return (json_decode($out,true) ?? ['status'=>0,'raw'=>$out]) + ['exit'=>$exit,'stderr'=>$err];
};
try {
    foreach ([
        'get-never-mutates'=>[['method'=>'GET'],405],
        'head-never-mutates'=>[['method'=>'HEAD'],405],
        'cross-origin-never-mutates'=>[['origin'=>'https://attacker.invalid'],403],
        'pay-wrong-environment-never-mutates'=>[['origin'=>'https://pay-pre.prisma.cat',
            'requestedWith'=>''],403],
        'pay-cross-site-forgery-never-mutates'=>[['origin'=>'https://pay-dev.prisma.cat',
            'requestedWith'=>'','fetchSite'=>'cross-site','fetchMode'=>'navigate',
            'fetchDest'=>'document'],403],
        'pay-non-navigation-never-mutates'=>[['origin'=>'https://pay-dev.prisma.cat',
            'requestedWith'=>'','fetchSite'=>'same-site','fetchMode'=>'cors'],403],
        'pay-invalid-referer-never-mutates'=>[['origin'=>'https://pay-dev.prisma.cat',
            'requestedWith'=>'','fetchSite'=>'same-site','fetchMode'=>'navigate',
            'fetchDest'=>'document','referer'=>'https://attacker.invalid/'],403],
        'pay-wrong-content-type-never-mutates'=>[['origin'=>'https://pay-dev.prisma.cat',
            'requestedWith'=>'','fetchSite'=>'same-site','fetchMode'=>'navigate',
            'fetchDest'=>'document','contentType'=>'text/plain'],403],
        'pay-oversized-form-never-mutates'=>[['origin'=>'https://pay-dev.prisma.cat',
            'requestedWith'=>'','fetchSite'=>'same-site','fetchMode'=>'navigate',
            'fetchDest'=>'document','contentLength'=>8192],403],
        'nonajax-never-mutates'=>[['requestedWith'=>''],403],
        'environment-host-mismatch'=>[['env'=>'production'],403],
        'unknown-environment'=>[['env'=>'invalid'],503],
        'invalid-mail-never-mutates'=>[['post'=>['correu'=>'invalid','comprova'=>'']],422],
        'mixed-query-never-mutates'=>[['get'=>['mail'=>$email]],422],
        'missing-handler-before-db-and-mail'=>[[],503],
        'empty-handler-before-db-and-mail'=>[['handler'=>'empty'],503],
        'outside-symlink-handler-before-db-and-mail'=>[['handler'=>'outside-symlink'],503],
        'parent-symlink-handler-before-db-and-mail'=>[['handler'=>'parent-symlink'],503],
        'flat-pay-layout-missing-handler-before-db-and-mail'=>[['flat'=>true],503],
        'private-symlink-before-db-and-mail'=>[['handler'=>'present','private'=>'symlink'],503],
        'unsafe-private-permissions-before-db-and-mail'=>[['handler'=>'present','private'=>'unsafe'],503],
        'private-within-actual-documentroot-before-db-and-mail'=>[['handler'=>'present','documentRootContainsPrivate'=>true],503],
    ] as $name=>[$case,$expected]) {
        $result=$run($case);
        $check($name, $result['status']===$expected && $result['trace']===[]
            && $result['mailAttempts']===[] && $result['exit']===0 && $result['stderr']==='');
    }
    foreach ([['development','web-dev.prisma.cat',false], ['preproduction','web-pre.prisma.cat',false],
        ['production','www.prisma.cat',false], ['development','web-dev.prisma.cat',true]] as [$env,$host,$flat]) {
        $result=$run(['handler'=>'present','env'=>$env,'host'=>$host,'origin'=>'https://'.$host,'flat'=>$flat]);
        $name=$env.($flat?'-flat':'-separated');
        $check($name.'-preserves-request-only-writer', $result['status']===200 && $result['body']==='ok'
            && $result['sql']==='INSERT INTO subscriptors (CORREU, DATA) VALUES (?, CURRENT_DATE)'
            && $result['binding']===['s',$email] && count($result['mailAttempts'])===2
            && $result['exit']===0 && $result['stderr']==='');
        $mail=$result['mailAttempts'][1] ?? [];
        $check($name.'-same-environment-token-only-link', preg_match('~https://'.preg_quote($host,'~').'/mailing/subscripcio\.php\?token=[a-f0-9]{64}~',$mail['html']??'')===1
            && !str_contains($mail['html']??'','?mail=')
            && str_contains($mail['html']??'', 'newsletter+tag&amp;unit@example.test')
            && ($mail['headers']??[])===["Atenció a l'usuari",'atencio.usuari@prisma.cat','atencio.usuari@prisma.cat']);
    }
    // PAY submits a native, user-initiated form to WEB. Only WEB writes
    // subscriptors, sends the confirmation, and later activates mailing.
    foreach ([
        ['development','web-dev.prisma.cat','https://pay-dev.prisma.cat'],
        ['preproduction','web-pre.prisma.cat','https://pay-pre.prisma.cat'],
        ['production','www.prisma.cat','https://pay.prisma.cat'],
    ] as [$environment,$host,$payOrigin]) {
        $payRequest = ['handler'=>'present','env'=>$environment,'host'=>$host,
            'origin'=>$payOrigin,'requestedWith'=>'','fetchSite'=>'same-site',
            'fetchMode'=>'navigate','fetchDest'=>'document'];
        $result = $run($payRequest);
        $check($environment.'-pay-native-form-uses-web-writer',
            $result['status']===200 && str_contains($result['body'],'Revisa el teu correu')
            && str_contains($result['body'],'confirma-la amb l’enllaç')
            && $result['sql']==='INSERT INTO subscriptors (CORREU, DATA) VALUES (?, CURRENT_DATE)'
            && $result['binding']===['s',$email] && count($result['mailAttempts'])===2
            && $result['exit']===0 && $result['stderr']==='');
        $check($environment.'-pay-native-form-never-reflects-email',
            !str_contains($result['body'],$email)
            && !str_contains($result['body'],'?mail=')
            && !str_contains($result['body'],'mailing('));
        $unavailable = $run(array_merge($payRequest, ['handler'=>'']));
        $check($environment.'-pay-form-fails-closed-without-confirmation',
            $unavailable['status']===503 && $unavailable['trace']===[]
            && $unavailable['mailAttempts']===[]);
    }
    $result=$run(['handler'=>'present','executeOk'=>false]);
    $check('request-write-failure-no-notification-or-success', $result['status']===503
        && $result['body']!=='ok' && $result['mailAttempts']===[]
        && in_array('statement-closed',$result['trace'],true) && in_array('db-disconnected',$result['trace'],true));
} finally { $remove($temp); }
$failed=array_keys(array_filter($results,static fn(bool $ok):bool=>!$ok));
echo json_encode(['scope'=>'ACTUAL_NEWSLETTER_REQUEST_SOURCE_WITH_OFFLINE_DEPENDENCY_DOUBLES',
    'php'=>PHP_VERSION,'passed'=>count($results)-count($failed),'total'=>count($results), 'failed'=>$failed,
    'mysqlExecuted'=>false,'smtpExecuted'=>false,'confirmationHandlerExecuted'=>false,
    'realHostingConfirmationVerified'=>false],JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES).PHP_EOL;
exit($failed===[]?0:1);
