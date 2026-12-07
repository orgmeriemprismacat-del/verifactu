<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/app/inc/RecipientScopedBillingConfirmation.php';
require_once dirname(__DIR__) . '/app/inc/RecipientScopedReturnContext.php';
require_once dirname(__DIR__) . '/app/inc/SifRecipientPaymentIntentClient.php';
require_once dirname(__DIR__) . '/app/inc/RecipientScopedGateway.php';

ob_start();
$restore = [];
foreach ([
    'SIF_ENV' => 'development', 'SIF_UC088_RECIPIENT_PAYMENTS_ENABLED' => '1',
    'SIF_UC015_PACK_CHECKOUT_HMAC_SECRET' => 'synthetic-uc088-pack-secret-at-least-32-characters',
    'SIF_UC014_GROUP_CHECKOUT_HMAC_SECRET' => 'synthetic-uc088-group-secret-at-least-32-characters',
    'SIF_INTERNAL_API_BASE_URL' => 'https://pay-dev.prisma.cat',
    'SIF_REDSYS_EXPECTED_PAY_HOST' => 'pay-dev.prisma.cat',
    'SIF_INTERNAL_API_KEY_ID' => 'synthetic-key', 'SIF_INTERNAL_API_SECRET' => 'synthetic-http-secret',
    'SIF_UC087_IDOTRO_ISSUANCE_ENABLED' => '0',
] as $key => $value) { $restore[$key] = getenv($key); putenv($key . '=' . $value); }
$passed = 0;
$check = static function (bool $ok, string $message) use (&$passed): void {
    if (!$ok) throw new RuntimeException($message);
    ++$passed;
};
$reject = static function (callable $action, string $message) use ($check): void {
    try { $action(); } catch (RuntimeException) { $check(true, $message); return; }
    throw new RuntimeException('Expected rejection: ' . $message);
};
try {
    $scope = [
        'source_type' => 'PACK', 'idpag' => 940, 'purchase_title' => 'Pack de dos cursos',
        'uuid_operation' => '33333333-3333-4333-8333-333333333333',
        'scope_sha256' => str_repeat('a', 64),
        'lines' => [
            ['id_insc' => 702, 'uuid_line' => '22222222-2222-4222-8222-222222222222',
                'net_amount' => '50.00', 'pending_amount' => '50.00', 'title' => 'Segon curs', 'recipient_key' => null],
            ['id_insc' => 701, 'uuid_line' => '11111111-1111-4111-8111-111111111111',
                'net_amount' => '60.00', 'pending_amount' => '40.00', 'title' => 'Primer curs', 'recipient_key' => null],
        ],
    ];
    $scope = RecipientScopedCheckout::scope($scope, 'PACK', 940);
    $check($scope['total_amount'] === '110.00' && $scope['paid_before'] === '20.00'
        && $scope['pending_before'] === '90.00', 'Authoritative line cents reconcile totals');
    $check($scope['purchase_title'] === 'Pack de dos cursos',
        'Authenticated PACK title is retained for the fiscal preview');
    $badTitle = $scope; $badTitle['purchase_title'] = ['untrusted'];
    $reject(fn()=> RecipientScopedCheckout::scope($badTitle, 'PACK', 940),
        'Non-text purchase title is refused at the PAY boundary');
    $check(array_column($scope['lines'], 'id_insc') === [701,702], 'Stable numerical enrollment order');
    $check(RecipientScopedCheckout::enabled(), 'Explicit development gate is available');
    putenv('SIF_ENV=production'); $check(!RecipientScopedCheckout::enabled(), 'Flag cannot enable production');
    putenv('SIF_ENV=development');
    foreach (['idpag', 'scope_sha256', 'lines'] as $field) {
        $bad = $scope; $bad[$field] = null;
        $reject(fn() => RecipientScopedCheckout::scope($bad, 'PACK', 940), 'Malformed scope: ' . $field);
    }
    $bad = $scope; $bad['lines'][] = $bad['lines'][0];
    $reject(fn() => RecipientScopedCheckout::scope($bad, 'PACK', 940), 'Duplicate enrollment rejected');
    $bad = $scope; $bad['lines'][0]['pending_amount'] = '60.01';
    $reject(fn() => RecipientScopedCheckout::scope($bad, 'PACK', 940), 'Pending exceeds original obligation');
    $bad = $scope; $bad['lines'][0]['net_amount'] = 60.0;
    $reject(fn() => RecipientScopedCheckout::scope($bad, 'PACK', 940), 'Float amounts rejected');
    $selection = RecipientScopedCheckout::selection($scope, ['702','701'], '40,01');
    $check($selection === ['inscription_ids'=>[701,702], 'receipt_amount'=>'40.01'], 'Exact chosen IDs and decimal cents');
    foreach ([['701','701'], ['999'], [['701']], [], ['0701']] as $ids) {
        $reject(fn() => RecipientScopedCheckout::selection($scope, $ids, '10.00'), 'Invalid subset rejected');
    }
    $reject(fn() => RecipientScopedCheckout::selection($scope, ['701','702'], '40.00'), 'Every selected enrollment receives cents');
    $reject(fn() => RecipientScopedCheckout::selection($scope, ['702'], '50.01'), 'Cannot consume another enrollment share');
    $token = PackCheckoutToken::issue(940);
    $billing = ['name'=>'Empresa Facturable', 'nif'=>'B12345678', 'address'=>'Carrer Fiscal 12',
        'cp'=>'08001','city'=>'Barcelona','province'=>'Barcelona','country'=>'ES','email'=>'fiscal@example.org'];
    $payer = ['name'=>'Pagadora Diferent', 'document'=>'12345678Z'];
    $csrf = RecipientScopedBillingConfirmation::begin($scope, $token);
    $_COOKIE['PRISMA_BILLING']=session_id();
    $reject(fn() => RecipientScopedBillingConfirmation::confirm($scope,$token,$csrf,['702'],'25.00',$billing,$payer),
        'Fiscal choice is mandatory even if all fiscal data is supplied');
    $reject(fn() => RecipientScopedBillingConfirmation::confirm($scope,$token,str_repeat('b',64),['702'],'25.00',$billing,$payer, true, 'other'), 'Forged CSRF denied');
    $confirmed = RecipientScopedBillingConfirmation::confirm($scope,$token,$csrf,['702'],'25.00',$billing,$payer, true, 'other');
    $check(RecipientScopedBillingConfirmation::resume('PACK',940,$token) === null,
        'An unlaunched review must not bypass the fiscal-source step when reopened');
    $request = RecipientScopedBillingConfirmation::requireConfirmed('PACK',940,$token,$confirmed['nonce']);
    $check($request['selected_inscription_ids'] === [702] && $request['requested_amount'] === '25.00', 'Selection frozen in PAY session');
    $check($request['billing_confirmation']['billing']['nif'] !== $request['billing_confirmation']['payer']['document'], 'Declared payer remains separate');
    $check($request['billing_confirmation']['payer']['source'] === 'PAY_CHECKOUT_DECLARED', 'Channel declares payer provenance');
    $check($request['billing_confirmation']['recipient_payment_scope'] === [
        'source_type'=>'PACK','idpag'=>940,'recipient_key'=>'NIF:B12345678','receipt_amount'=>'25.00',
        'inscription_ids'=>[702],'snapshot_sha256'=>str_repeat('a',64),
    ], 'Exact receiver subset commitment');
    $check(!array_key_exists('ds_order',$request) && strlen($request['request_key']) === 64, 'SIF owns bank order; nonce provides stable request key');
    $check($request === RecipientScopedBillingConfirmation::requireConfirmed('PACK',940,$token,$confirmed['nonce']), 'Repeated launch reuses identical immutable request');
    $reject(fn()=>RecipientScopedBillingConfirmation::editConfirmed('PACK',940,$token,str_repeat('b',64),$confirmed['nonce']), 'Forged review-edit CSRF does not revoke receipt');
    $reject(fn()=>RecipientScopedBillingConfirmation::editConfirmed('PACK',940,$token,$csrf,str_repeat('0',64)), 'Forged review-edit nonce does not revoke receipt');
    $check($request === RecipientScopedBillingConfirmation::requireConfirmed('PACK',940,$token,$confirmed['nonce']), 'Forged edits preserve original review');
    $edit = RecipientScopedBillingConfirmation::editConfirmed('PACK',940,$token,$csrf,$confirmed['nonce']);
    $check($edit['billing']['nif'] === $billing['nif'] && $edit['payer']['name'] === $payer['name']
        && $edit['selected_inscription_ids'] === [702] && $edit['requested_amount'] === '25.00'
        && $edit['fiscal_choice'] === 'other', 'Back from final review restores fiscal, payer and selection data');
    $check($edit['csrf'] !== $csrf, 'Back from review rotates the CSRF');
    $reject(fn()=>RecipientScopedBillingConfirmation::requireConfirmed('PACK',940,$token,$confirmed['nonce']), 'Back invalidates the old final review nonce');
    $reject(fn()=>RecipientScopedBillingConfirmation::confirm($scope,$token,$csrf,['702'],'25.00',$billing,$payer,true,'other'), 'Old review CSRF cannot confirm another receipt');
    $csrf = $edit['csrf'];
    $confirmed = RecipientScopedBillingConfirmation::confirm($scope,$token,$csrf,['702'],'25.00',$billing,$payer,true,'other');
    $request = RecipientScopedBillingConfirmation::requireConfirmed('PACK',940,$token,$confirmed['nonce']);
    $reject(fn() => RecipientScopedBillingConfirmation::confirm($scope,$token,str_repeat('c',64),['701'],'10.00',$billing,$payer, true, 'other'), 'Forged correction denied');
    $check($request === RecipientScopedBillingConfirmation::requireConfirmed('PACK',940,$token,$confirmed['nonce']), 'Forged correction does not revoke consent');
    $invalidBilling = $billing; $invalidBilling['province'] = '';
    $reject(fn() => RecipientScopedBillingConfirmation::confirm($scope,$token,$csrf,['702'],'25.00',$invalidBilling,$payer, true, 'other'), 'Authenticated invalid billing rejected');
    $reject(fn() => RecipientScopedBillingConfirmation::requireConfirmed('PACK',940,$token,$confirmed['nonce']), 'Authenticated correction revokes old consent');
    $changedScope = $scope; $changedScope['scope_sha256'] = str_repeat('d',64);
    $reject(fn() => RecipientScopedBillingConfirmation::confirm($changedScope,$token,$csrf,['702'],'25.00',$billing,$payer, true, 'other'), 'Changed SIF ledger needs new confirmation');
    $csrf = RecipientScopedBillingConfirmation::begin($scope,$token);
    $confirmed = RecipientScopedBillingConfirmation::confirm($scope,$token,$csrf,['702'],'25.00',$billing,$payer, true, 'other');
    $request = RecipientScopedBillingConfirmation::requireConfirmed('PACK',940,$token,$confirmed['nonce']);
    $groupScope = $scope; $groupScope['source_type']='GRUP'; $groupScope['idpag']=941;
    $groupScope['purchase_title']='';
    $groupToken = GroupCheckoutToken::issue(941);
    $groupCsrf = RecipientScopedBillingConfirmation::begin($groupScope,$groupToken);
    $groupReview = RecipientScopedBillingConfirmation::confirm($groupScope,$groupToken,$groupCsrf,['701'],'10.00',$billing,$payer, true, 'other');
    $groupEdit = RecipientScopedBillingConfirmation::editConfirmed('GRUP',941,$groupToken,$groupCsrf,$groupReview['nonce']);
    $check($groupEdit['selected_inscription_ids'] === [701] && $groupEdit['requested_amount'] === '10.00',
        'GRUP final review returns to its own fiscal entry with the same subset');
    RecipientScopedBillingConfirmation::confirm($groupScope,$groupToken,$groupEdit['csrf'],['701'],'10.00',$billing,$payer, true, 'other');
    $check($request === RecipientScopedBillingConfirmation::requireConfirmed('PACK',940,$token,$confirmed['nonce']), 'Independent group tab does not overwrite pack consent');
    $boundScope=$scope; $boundScope['lines'][1]['recipient_key']='NIF:87654321X';
    $boundCsrf=RecipientScopedBillingConfirmation::begin($boundScope,$token);
    $reject(fn()=>RecipientScopedBillingConfirmation::confirm($boundScope,$token,$boundCsrf,['702'],'10.00',$billing,$payer, true, 'other'), 'Cannot silently replace already bound recipient');

    $recoveryCsrf=RecipientScopedBillingConfirmation::begin($scope,$token);
    $recovery=RecipientScopedBillingConfirmation::confirm($scope,$token,$recoveryCsrf,['702'],'25.00',$billing,$payer, true, 'other');
    $attempted=RecipientScopedBillingConfirmation::forLaunch('PACK',940,$token,$recovery['nonce']);
    $reject(fn()=>RecipientScopedBillingConfirmation::editConfirmed('PACK',940,$token,$recoveryCsrf,$recovery['nonce']),
        'Back to fiscal data is denied after a bank request has been attempted');
    $check(RecipientScopedBillingConfirmation::requireConfirmed('PACK',940,$token,$recovery['nonce']) === $attempted,
        'Rejected edit cannot change an attempted, immutable SIF request');
    $reject(fn()=>RecipientScopedBillingConfirmation::begin($scope,$token),'A fresh screen cannot discard an attempted request key');
    $reject(fn()=>RecipientScopedBillingConfirmation::confirm($scope,$token,$recoveryCsrf,['701'],'10.00',$billing,$payer, true, 'other'),'An attempted receipt cannot be edited into another payment');
    $resumed=RecipientScopedBillingConfirmation::resume('PACK',940,$token);
    $check($resumed!==null && $resumed['attempted'] && $resumed['request']===$attempted,'Lost-response recovery returns the exact original request');
    $check($resumed['nonce']!==$recovery['nonce'],'Recovery rotates only its PAY transport nonce');
    $check(RecipientScopedBillingConfirmation::forLaunch('PACK',940,$token,$resumed['nonce'])===$attempted,'Recovery keeps the same SIF request key');
    $reject(fn()=>RecipientScopedBillingConfirmation::requireConfirmed('PACK',940,$token,$recovery['nonce']),'Old transport nonce is revoked after recovery');
    $renewedPayload='p1.940.'.(time()+1700);
    $renewedToken=$renewedPayload.'.'.rtrim(strtr(base64_encode(hash_hmac('sha256','UC015|PACK_CHECKOUT|'.$renewedPayload,
        'synthetic-uc088-pack-secret-at-least-32-characters',true)),'+/','-_'),'=');
    session_name('PRISMA_BILLING');session_id($_COOKIE['PRISMA_BILLING']);session_start();
    $_SESSION['uc088_recipient_billing_v1']['PACK:940']['expires_at']=time()-1;
    session_write_close();
    $renewed=RecipientScopedBillingConfirmation::resume('PACK',940,$renewedToken);
    $check($renewed!==null && $renewed['request']===$attempted,'A renewed authorized handoff recovers an attempted receipt after the old token expiry');
    $reject(fn()=>RecipientScopedBillingConfirmation::begin($scope,$renewedToken),'A renewed token cannot overwrite an unresolved receipt');
    $reject(fn()=>RecipientScopedBillingConfirmation::begin($scope,$renewedToken,str_repeat('0',64)),'A different completed request cannot clear this attempted receipt');
    session_name('PRISMA_BILLING');session_id($_COOKIE['PRISMA_BILLING']);session_start();
    $_SESSION['uc088_recipient_billing_v1']['PACK:940']['confirmed']['request']['billing_confirmation']['confirmed_at']=gmdate('Y-m-d\TH:i:s\Z',time()-3600);
    session_write_close();
    $aged=RecipientScopedBillingConfirmation::resume('PACK',940,$renewedToken);
    $freshLaunch=RecipientScopedBillingConfirmation::forLaunch('PACK',940,$renewedToken,$aged['nonce']);
    $agedRequest=$aged['request'];$agedRequest['billing_confirmation']['confirmed_at']=$freshLaunch['billing_confirmation']['confirmed_at'];
    $check($freshLaunch===$agedRequest && strtotime($freshLaunch['billing_confirmation']['confirmed_at'])>time()-60,
        'Explicit recovered launch refreshes only transport timestamp, retaining request key and all fiscal data');
    $newCsrf=RecipientScopedBillingConfirmation::begin($scope,$renewedToken,$attempted['request_key']);
    $check(strlen($newCsrf)===64,'The caller may start a new checkout only after exact prior request terminal verification');
    RecipientScopedGateway::assertCryptoReady(base64_encode(str_repeat('k',24)));
    $check(true,'Gateway cryptography is tested locally before intent reservation');
    foreach(['invalid!base64',base64_encode(str_repeat('k',16)),base64_encode(str_repeat('k',32)),''] as $badKey){
        $reject(fn()=>RecipientScopedGateway::assertCryptoReady($badKey),'Invalid gateway key is rejected before intent creation');
    }

    $captured = [];
    $intent = ['source_type'=>'PACK','idpag'=>940,'currency'=>'EUR','request_key'=>$request['request_key'],
        'uuid_intent'=>'44444444-4444-4444-8444-444444444444','ds_order'=>'123456789012',
        'status'=>'PENDING','selected_inscription_ids'=>[702],'recipient_key'=>'NIF:B12345678','expected_amount'=>'25.00'];
    $client = new SifRecipientPaymentIntentClient(function(string $url,string $body,array $headers) use (&$captured,$scope,$intent): array {
        $captured[]=[$url,$body,$headers];
        $result=str_ends_with($url,'recipient-scope.php') ? ['scope'=>$scope] : ['intent'=>$intent];
        return ['status'=>200,'body'=>json_encode(['ok'=>true]+$result)];
    });
    $check($client->scope('PACK',940)===$scope,'SIF preview response validated');
    $check($client->create($request)===$intent,'SIF intent response matches exact confirmed subset');
    $settled=$intent;$settled['status']='SETTLED';
    $settledClient=new SifRecipientPaymentIntentClient(fn()=>['status'=>200,'body'=>json_encode(['ok'=>true,'intent'=>$settled])]);
    $check($settledClient->create($request)['status']==='SETTLED','Settled replay remains queryable instead of launching new order');
    [$url,$body,$headers]=$captured[1]; $map=[];
    foreach($headers as $header){[$name,$value]=explode(': ',$header,2);$map[$name]=$value;}
    $canonical=implode("\n",['POST','/api/redsys/recipient-intent.php',$map['X-SIF-Timestamp'],$map['X-SIF-Request-Id'],
        'pay-prisma-cat','PAYMENT_CHANNEL',hash('sha256',$body)]);
    $check(hash_equals(hash_hmac('sha256',$canonical,'synthetic-http-secret'),$map['X-SIF-Signature']),'PAY signs exact method/path/body and actor');
    $check(!str_contains($url,'940')&&!str_contains($url,'B12345678'),'No purchase or recipient identifiers in endpoint URL');
    foreach(['expected_amount'=>'25.01','recipient_key'=>'NIF:87654321X','selected_inscription_ids'=>[701],
        'request_key'=>str_repeat('f',64),'idpag'=>941] as $field=>$value){
        $bad=$intent;$bad[$field]=$value;
        $fake=new SifRecipientPaymentIntentClient(fn()=>['status'=>200,'body'=>json_encode(['ok'=>true,'intent'=>$bad])]);
        $reject(fn()=>$fake->create($request),'Contradictory signed intent response rejected: '.$field);
    }
    $status=['source_type'=>'PACK','idpag'=>940,'uuid_intent'=>$intent['uuid_intent'],'ds_order'=>$intent['ds_order'],
        'status'=>'CONFIRMED','receipt_amount'=>'25.00','invoice_count'=>1,
        'uuid_payment'=>'55555555-5555-4555-8555-555555555555','document_status'=>'PENDING',
        'recipient_key'=>'NIF:B12345678'];
    $reader=new SifRecipientPaymentIntentClient(fn()=>['status'=>200,'body'=>json_encode(['ok'=>true,'payment'=>$status])]);
    $identity=array_intersect_key($intent,array_flip(['source_type','idpag','uuid_intent','ds_order']));
    $safe=$reader->status($identity);
    $check($safe===['status'=>'CONFIRMED','receipt_amount'=>'25.00','invoice_count'=>1,'document_status'=>'PENDING'],'Browser receives only safe status fields');
    $check(!isset($safe['recipient_key'],$safe['uuid_payment'],$safe['ds_order']),'Fiscal and bank identifiers stay server-side');
    $review=$status;$review['status']='REVIEW';$review['receipt_amount']=null;$review['uuid_payment']=null;$review['invoice_count']=0;
    $reviewClient=new SifRecipientPaymentIntentClient(fn()=>['status'=>200,'body'=>json_encode(['ok'=>true,'payment'=>$review])]);
    $check($reviewClient->status($identity)['status']==='REVIEW','Corrupt receipt evidence stays review even without reconcilable amount');
    $badStatus=$status;$badStatus['status']='PENDING';
    $badStatusClient=new SifRecipientPaymentIntentClient(fn()=>['status'=>200,'body'=>json_encode(['ok'=>true,'payment'=>$badStatus])]);
    $reject(fn()=>$badStatusClient->status($identity),'Pending response cannot carry confirmed economic identifiers');
    $_SERVER=['HTTP_HOST'=>'pay-dev.prisma.cat','HTTP_ORIGIN'=>'https://pay-dev.prisma.cat',
        'HTTP_SEC_FETCH_SITE'=>'same-origin','REQUEST_METHOD'=>'POST'];
    $view=RecipientScopedReturnContext::remember($intent,$token);
    $sessionId=session_id(); $_COOKIE['PRISMA_PAY_RECIPIENT_RETURN']=$sessionId;
    $check($sessionId!==$_COOKIE['PRISMA_BILLING'],'Return capability uses a separate backing session from fiscal consent');
    $check((bool)preg_match('/^[a-f0-9]{32}$/D',$view),'Return URL uses opaque random capability');
    $check(RecipientScopedReturnContext::remember($intent,$token)===$view,'Replay retains exact return capability');
    $check(RecipientScopedReturnContext::resolve($view)===$identity,'Return resolves exact intent identity');
    $check(RecipientScopedReturnContext::continuation($view)['checkout_token']===$token,'Remaining balance requires original checkout token');
    $reject(fn()=>RecipientScopedReturnContext::resolve(str_repeat('0',32)),'Unknown view has no latest-attempt fallback');
    $_SERVER['HTTP_ORIGIN']='https://attacker.example';
    $reject(fn()=>RecipientScopedReturnContext::remember($intent,$token),'Foreign origin cannot create return capability');
    echo "UC088 recipient checkout: {$passed} PASS (sessions, signed client, selection and return; no network/database).\n";
} finally {
    if(session_status()===PHP_SESSION_ACTIVE)session_write_close();
    foreach($restore as $key=>$value){if($value===false)putenv($key);else putenv($key.'='.$value);}
    ob_end_flush();
}
