<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/app/inc/PayCourseReturnContext.php';
require_once dirname(__DIR__) . '/app/inc/PayCourseStatusClient.php';
ob_start();
$checks = 0;
function check(bool $ok, string $label): void {
    global $checks; ++$checks;
    if (!$ok) throw new RuntimeException('FAIL: ' . $label);
}
function rejects(callable $fn, int $code, string $label): void {
    try { $fn(); } catch (RuntimeException $e) { check($e->getCode() === $code, $label); return; }
    check(false, $label . ': accepted');
}
putenv('SIF_ENV=development');
putenv('SIF_INTERNAL_API_BASE_URL=https://pay-dev.prisma.cat');
putenv('SIF_REDSYS_EXPECTED_PAY_HOST=pay-dev.prisma.cat');
putenv('SIF_INTERNAL_API_KEY_ID=synthetic-only');
putenv('SIF_INTERNAL_API_SECRET=synthetic-secret-not-a-credential');
$order = '1234AbCd'; $idpag = 12;
$uuid = '11111111-1111-4111-8111-111111111111';
$valid = ['ok' => true, 'payment' => ['ds_order' => $order, 'idpag' => $idpag,
    'status' => 'CONFIRMED', 'uuid_factura' => $uuid, 'uuid_payment' => $uuid,
    'customer' => 'PII_CANARY']];
$respond = static fn(array $body): array => ['status' => 200,
    'body' => json_encode($body, JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION)];
$calls = [];
$client = new PayCourseStatusClient(static function ($url, $body, $headers) use (&$calls, $valid, $respond) {
    $calls[] = [$url, $body, $headers]; return $respond($valid);
});
for ($i = 0; $i < 2; $i++) {
    check($client->read($order, $idpag) === ['status' => 'CONFIRMED', 'document_status' => 'NOT_CHECKED'], 'minimal public projection');
}
$requestIds = [];
foreach ($calls as [$url, $body, $rawHeaders]) {
    $headers = [];
    foreach ($rawHeaders as $line) { [$name, $value] = explode(': ', $line, 2); $headers[$name] = $value; }
    check($url === 'https://pay-dev.prisma.cat/api/redsys/course-status.php', 'only canonical read endpoint');
    check(json_decode($body, true) === ['ds_order' => $order, 'idpag' => $idpag], 'exact canonical identity');
    $canonical = implode("\n", ['POST', '/api/redsys/course-status.php', $headers['X-SIF-Timestamp'],
        $headers['X-SIF-Request-Id'], 'pay-prisma-cat', 'PAYMENT_CHANNEL', hash('sha256', $body)]);
    check(hash_equals(hash_hmac('sha256', $canonical, 'synthetic-secret-not-a-credential'), $headers['X-SIF-Signature']), 'canonical HMAC');
    $requestIds[] = $headers['X-SIF-Request-Id'];
}
check($requestIds[0] !== $requestIds[1], 'read retries use fresh authentication nonce');
foreach (['PENDING','PROCESSING','CONFIRMED','REJECTED','REVIEW','CANCELLED'] as $state) {
    $response = $valid; $response['payment']['status'] = $state;
    $answer = (new PayCourseStatusClient(static fn() => $respond($response)))->read($order,$idpag);
    check($answer === ['status'=>$state,'document_status'=>'NOT_CHECKED'], $state . ' is not browser-derived');
}
foreach (['12.0','012','1.2e1',12.0,12.9,true,false,null,[],13] as $bad) {
    $response = $valid; $response['payment']['idpag'] = $bad;
    rejects(fn() => (new PayCourseStatusClient(fn() => $respond($response)))->read($order,$idpag),502,'bad IDPAG');
}
foreach (['1234abcd',' 1234AbCd','1234AbCd ',1234,[],null] as $bad) {
    $response = $valid; $response['payment']['ds_order'] = $bad;
    rejects(fn() => (new PayCourseStatusClient(fn() => $respond($response)))->read($order,$idpag),502,'bad DS_ORDER');
}
foreach (['confirmed','COMPLETED',[],null,true] as $bad) {
    $response = $valid; $response['payment']['status'] = $bad;
    rejects(fn() => (new PayCourseStatusClient(fn() => $respond($response)))->read($order,$idpag),502,'unknown state');
}
foreach (['uuid_factura','uuid_payment'] as $field) foreach (['',null,[],true,'PII_CANARY'] as $bad) {
    $response = $valid; $response['payment'][$field] = $bad;
    rejects(fn() => (new PayCourseStatusClient(fn() => $respond($response)))->read($order,$idpag),502,'confirmed without terminal links');
}
foreach ([null,false,1,[],['ok'=>'true','payment'=>$valid['payment']]] as $bad) {
    rejects(fn() => (new PayCourseStatusClient(fn()=>['status'=>200,'body'=>json_encode($bad)]))->read($order,$idpag),502,'bad envelope');
}
foreach ([302,400,401,403,404,409,500,503] as $status) {
    rejects(fn() => (new PayCourseStatusClient(fn()=>['status'=>$status,'body'=>json_encode($valid)]))->read($order,$idpag),503,'upstream failure is not denial of a charge');
}
rejects(fn() => (new PayCourseStatusClient(fn()=>['status'=>200,'body'=>'<html>CANARY</html>']))->read($order,$idpag),502,'invalid JSON');
rejects(fn() => (new PayCourseStatusClient(fn()=>['status'=>200,'body'=>str_repeat('x',32769)]))->read($order,$idpag),503,'response bound');
rejects(fn() => (new PayCourseStatusClient(function(){throw new RuntimeException('CURL_CANARY');}))->read($order,$idpag),503,'timeout');
foreach (['http://pay-dev.prisma.cat','https://pay.prisma.cat','https://pay-pre.prisma.cat',
    'https://user:pass@pay-dev.prisma.cat','https://pay-dev.prisma.cat:443',
    'https://pay-dev.prisma.cat/path','https://pay-dev.prisma.cat?x=1','https://pay-dev.prisma.cat#x'] as $bad) {
    putenv('SIF_INTERNAL_API_BASE_URL='.$bad);
    $hit = false;
    rejects(fn() => (new PayCourseStatusClient(function()use(&$hit){$hit=true;}))->read($order,$idpag),503,'origin rejected');
    check(!$hit,'reject before HTTP');
}
putenv('SIF_INTERNAL_API_BASE_URL=https://pay-dev.prisma.cat');

$dir = sys_get_temp_dir().'/pay-return-session-'.bin2hex(random_bytes(6));
mkdir($dir,0700); session_save_path($dir);
$_SERVER = ['HTTP_HOST'=>'pay-dev.prisma.cat','REQUEST_METHOD'=>'POST','HTTP_ORIGIN'=>'https://pay-dev.prisma.cat'];
try {
    $_COOKIE=[];
    $a = PayCourseReturnContext::remember(['ds_order'=>$order,'idpag'=>$idpag],$idpag);
    $session = session_id(); $_COOKIE['PRISMA_PAY_RETURN']=$session;
    $b = PayCourseReturnContext::remember(['ds_order'=>'1234Second','idpag'=>34],34);
    check($a!==$b && strlen($a)===32,'two tabs have separate selectors');
    check(PayCourseReturnContext::remember(['ds_order'=>$order,'idpag'=>(string)$idpag],$idpag)===$a,'same attempt reused');
    check(PayCourseReturnContext::resolve($a)===['ds_order'=>$order,'idpag'=>$idpag],'first tab preserved');
    check(PayCourseReturnContext::resolve($b)===['ds_order'=>'1234Second','idpag'=>34],'second tab preserved');
    check(session_status()===PHP_SESSION_NONE,'no session lock during HTTP');
    check(session_get_cookie_params()['httponly']===true && session_get_cookie_params()['secure']===true,'HttpOnly and secure');
    foreach ([null,[],str_repeat('a',32),'',strtoupper($a)] as $bad) {
        rejects(fn()=>PayCourseReturnContext::resolve($bad),410,'unknown selector never falls back to latest');
    }
    $_COOKIE=[];
    rejects(fn()=>PayCourseReturnContext::resolve($a),410,'selector without session denied');
    $other=PayCourseReturnContext::remember(['ds_order'=>'1234Other','idpag'=>56],56);
    $_COOKIE['PRISMA_PAY_RETURN']=session_id();
    rejects(fn()=>PayCourseReturnContext::resolve($a),410,'another browser cannot use selector');
    $_COOKIE['PRISMA_PAY_RETURN']=$session;
    $_SERVER['HTTP_HOST']='pay.prisma.cat';
    rejects(fn()=>PayCourseReturnContext::resolve($a),403,'host mismatch');
    $_SERVER['HTTP_HOST']='pay-dev.prisma.cat';
    $_SERVER['HTTP_ORIGIN']='https://web-dev.prisma.cat';
    rejects(fn()=>PayCourseReturnContext::remember(['ds_order'=>$order,'idpag'=>12],12),403,'only authorized PAY POST stores binding');
    $_SERVER['HTTP_ORIGIN']='null'; $_SERVER['HTTP_SEC_FETCH_SITE']='same-origin';
    check(PayCourseReturnContext::remember(['ds_order'=>$order,'idpag'=>12],12)===$a,'no-referrer same-origin form');
    $_SERVER['HTTP_SEC_FETCH_SITE']='cross-site';
    rejects(fn()=>PayCourseReturnContext::remember(['ds_order'=>$order,'idpag'=>12],12),403,'null cross-site rejected');
    $_SERVER['HTTP_ORIGIN']='https://pay-dev.prisma.cat';unset($_SERVER['HTTP_SEC_FETCH_SITE']);
    session_name('PRISMA_PAY_RETURN');session_id($session);session_start();
    $_SESSION['course_return_v1'][$a]['expires_at']=time()-1;
    session_write_close();
    rejects(fn()=>PayCourseReturnContext::resolve($a),410,'expired binding');
    check(PayCourseReturnContext::resolve($b)['idpag']===34,'expired first tab does not invalidate second');
    // Read-only TPV return views are bounded. Many failed attempts (or tabs)
    // cannot strand a new SIF checkout merely by filling the PHP session.
    $lastView = ''; $lastOrder = ''; $lastIdpag = 0;
    for ($n = 0; $n < 25; ++$n) {
        $lastOrder = '5678' . str_pad((string) $n, 8, '0', STR_PAD_LEFT);
        $lastIdpag = 100 + $n;
        $lastView = PayCourseReturnContext::remember(
            ['ds_order' => $lastOrder, 'idpag' => $lastIdpag], $lastIdpag
        );
    }
    check(PayCourseReturnContext::resolve($lastView) ===
        ['ds_order' => $lastOrder, 'idpag' => $lastIdpag],
        'new payment retains its own exact return selector');
    check(PayCourseReturnContext::remember(
        ['ds_order' => $lastOrder, 'idpag' => $lastIdpag], $lastIdpag
    ) === $lastView, 'idempotent retry retains its selector after pruning');
    rejects(fn() => PayCourseReturnContext::resolve($b), 410,
        'evicted old view cannot be used to read a different attempt');
    session_name('PRISMA_PAY_RETURN'); session_id($session); session_start();
    check(count($_SESSION['course_return_v1']) === 20,
        'only the most recent twenty read-only selectors remain');
    session_write_close();
} finally {
    if(session_status()===PHP_SESSION_ACTIVE)session_write_close();
    foreach(glob($dir.'/*')?:[] as $file)unlink($file);rmdir($dir);
}
ob_end_clean();
echo json_encode(['ok'=>true,'checks'=>$checks,'database'=>false,'network'=>false,'bank'=>false]),"\n";
