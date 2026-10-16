<?php

declare(strict_types=1);

require dirname(__DIR__) . '/inc/PayPackReturnContext.php';
require dirname(__DIR__) . '/inc/PayPackStatusClient.php';

putenv('SIF_ENV=development');
putenv('SIF_INTERNAL_API_BASE_URL=https://pay-dev.prisma.cat');
putenv('SIF_REDSYS_EXPECTED_PAY_HOST=pay-dev.prisma.cat');
putenv('SIF_INTERNAL_API_KEY_ID=synthetic-key');
putenv('SIF_INTERNAL_API_SECRET=synthetic-secret-for-offline-test');
$_SERVER['HTTP_HOST'] = 'pay-dev.prisma.cat';
$_SERVER['HTTP_ORIGIN'] = 'https://pay-dev.prisma.cat';
$_SERVER['REQUEST_METHOD'] = 'POST';
$_SERVER['HTTP_SEC_FETCH_SITE'] = 'same-origin';
ob_start();
$count = 0;
function yes(bool $value, string $reason): void { global $count; if (!$value) throw new RuntimeException('FAIL: '.$reason); ++$count; }
function no(callable $fn, string $reason): void {
    global $count;
    try {$fn();} catch (RuntimeException) {++$count;return;}
    throw new RuntimeException('FAIL expected refusal: '.$reason);
}
$intent = ['ds_order'=>'123456789012','idpag'=>950, 'uuid_intent'=>'00000000-0000-4000-8000-000000000001',
    'source_type'=>'PACK', 'status'=>'PENDING'];
try {
    $viewA = PayPackReturnContext::remember($intent, 950);
    $cookie = session_id();
    yes(preg_match('/^[a-f0-9]{32}$/', $viewA) === 1 && $cookie !== '', 'opaque view with session');
    $_COOKIE['PRISMA_PAY_PACK_RETURN'] = $cookie;
    // A CURS session alone must not authorize a PACK view.
    $_COOKIE['PRISMA_PAY_RETURN'] = $cookie;
    $viewB = PayPackReturnContext::remember(array_replace($intent, ['ds_order'=>'123456789013', 'idpag'=>951]), 951);
    yes($viewB !== $viewA, 'independent operations and tabs');
    yes(PayPackReturnContext::resolve($viewA)['idpag'] === 950, 'A resolved');
    yes(PayPackReturnContext::resolve($viewB)['ds_order'] === '123456789013', 'B resolved');
    no(fn()=>PayPackReturnContext::resolve('bad-view'), 'bad capability');
    unset($_COOKIE['PRISMA_PAY_PACK_RETURN']);
    no(fn()=>PayPackReturnContext::resolve($viewA), 'missing cookie even when CURS cookie exists');
    $_COOKIE['PRISMA_PAY_PACK_RETURN'] = $cookie;
    no(fn()=>PayPackReturnContext::resolve(str_repeat('f',32)), 'unknown session view');
    $_SERVER['HTTP_HOST'] = 'www.prisma.cat';
    no(fn()=>PayPackReturnContext::resolve($viewA), 'wrong host');
    $_SERVER['HTTP_HOST'] = 'pay-dev.prisma.cat';
    no(fn()=>PayPackReturnContext::remember(array_replace($intent,['source_type'=>'CURS']),950), 'foreign channel intent');
    no(fn()=>PayPackReturnContext::remember(array_replace($intent,['status'=>'REVIEW']),950), 'non pending intent');
    $_SERVER['HTTP_ORIGIN']='https://www.prisma.cat';
    no(fn()=>PayPackReturnContext::remember($intent,950), 'cross site form');
    $_SERVER['HTTP_ORIGIN']='https://pay-dev.prisma.cat';
    $_SERVER['HTTP_SEC_FETCH_SITE']='cross-site';
    no(fn()=>PayPackReturnContext::remember($intent,950), 'inconsistent cross-site browser signal');
    $_SERVER['HTTP_SEC_FETCH_SITE']='same-origin';
    $_SERVER['REQUEST_METHOD']='GET';
    no(fn()=>PayPackReturnContext::remember($intent,950), 'read cannot register new intent');
    $_SERVER['REQUEST_METHOD']='POST';
    session_name('PRISMA_PAY_PACK_RETURN');session_id($cookie);session_start();
    $_SESSION['pack_return_v1'][$viewA]['expires_at'] = time()-1;
    session_write_close();
    no(fn()=>PayPackReturnContext::resolve($viewA), 'expired view');
    yes(PayPackReturnContext::resolve($viewB)['idpag'] === 951, 'other view survives expiry');
    $uuid = '00000000-0000-4000-8000-000000000011';
    $payload = ['ok'=>true,'payment'=>['ds_order'=>'123456789012','idpag'=>950,
        'source_type'=>'PACK','status'=>'CONFIRMED','uuid_payment'=>$uuid,'invoice_count'=>2]];
    $called = 0;
    $transport = function (string $url, string $body, array $headers) use (&$called, $payload): array {
        ++$called;
        if ($url !== 'https://pay-dev.prisma.cat/api/redsys/pack-status.php') throw new RuntimeException('wrong SIF target');
        if (json_decode($body, true) !== ['ds_order'=>'123456789012','idpag'=>950]) throw new RuntimeException('wrong identity');
        $flat = implode("\n", $headers);
        if (strpos($flat, 'X-SIF-Signature: ') === false || strpos($flat,'PAYMENT_CHANNEL')===false) throw new RuntimeException('missing HMAC');
        return ['status'=>200,'body'=>json_encode($payload)];
    };
    $client = new PayPackStatusClient($transport);
    yes($client->read('123456789012',950) === ['status'=>'CONFIRMED','document_status'=>'NOT_CHECKED'], 'confirmed but no PDF or PII');
    yes($called===1, 'signed transport called once');
    no(fn()=>$client->read('evil/path',950),'reject malformed DS_ORDER');
    $wrong = $payload; $wrong['payment']['source_type']='CURS';
    no(fn()=>(new PayPackStatusClient(static fn()=>['status'=>200,'body'=>json_encode($wrong)]))->read('123456789012',950),'foreign channel response');
    $wrong = $payload; $wrong['payment']['idpag']=951;
    no(fn()=>(new PayPackStatusClient(static fn()=>['status'=>200,'body'=>json_encode($wrong)]))->read('123456789012',950),'foreign IDPAG response');
    $wrong = $payload; $wrong['payment']['uuid_payment']=null;
    no(fn()=>(new PayPackStatusClient(static fn()=>['status'=>200,'body'=>json_encode($wrong)]))->read('123456789012',950),'cannot confirm without payment');
    $wrong = $payload; $wrong['payment']['invoice_count']=0;
    no(fn()=>(new PayPackStatusClient(static fn()=>['status'=>200,'body'=>json_encode($wrong)]))->read('123456789012',950),'cannot confirm without fiscal invoice link');
    $wrong = $payload; $wrong['payment']['status']='UNSUPPORTED';
    no(fn()=>(new PayPackStatusClient(static fn()=>['status'=>200,'body'=>json_encode($wrong)]))->read('123456789012',950),'unknown status');
    yes((new PayPackStatusClient(static fn()=>['status'=>200,'body'=>json_encode(['ok'=>true,'payment'=>[
        'ds_order'=>'123456789012','idpag'=>950,'source_type'=>'PACK','status'=>'REVIEW']])]))->read('123456789012',950)['status']==='REVIEW', 'review does not require invoice');
    no(fn()=>(new PayPackStatusClient(static fn()=>['status'=>503,'body'=>''] ))->read('123456789012',950),'unavailable SIF');
    putenv('SIF_INTERNAL_API_BASE_URL=https://www.prisma.cat');
    no(fn()=>$client->read('123456789012',950),'cross-environment SIF disallowed');
    echo "UC015 PACK PAY status: {$count}/{$count} PASS\n";
} finally {
    if (session_status()===PHP_SESSION_ACTIVE) session_write_close();
    ob_end_flush();
}
