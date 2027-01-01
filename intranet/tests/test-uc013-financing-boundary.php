<?php

declare(strict_types=1);

require dirname(__DIR__) . '/UsocInput.php';

$passed = 0;
$check = static function (bool $condition, string $name) use (&$passed): void {
    if (!$condition) throw new RuntimeException($name);
    ++$passed;
};
foreach (['1' => '1.00', '10.2' => '10.20', '00010.25' => '10.25', '0.01' => '0.01', '9999999999.99' => '9999999999.99'] as $input => $expected) {
    $check(UsocInput::positiveMoney($input, 'invalid') === $expected, 'Exact money');
}
foreach (['0', '-1', '10.001', '1e2', '1,20', 'NaN', '', '10000000000', 1.2, true, [], null] as $input) {
    try {
        UsocInput::positiveMoney($input, 'invalid');
        throw new LogicException('Accepted invalid money');
    } catch (InvalidArgumentException $exception) {
        $check($exception->getCode() === 422, 'Invalid money status');
    }
}
foreach ([1, '42', (string) PHP_INT_MAX] as $input) {
    $check(UsocInput::positiveInt($input, 'invalid') === (int) $input, 'Exact identity');
}
foreach (['0', '-1', '1.1', '1e2', '9223372036854775808', 1.0, true, [], null] as $input) {
    try {
        UsocInput::positiveInt($input, 'invalid');
        throw new LogicException('Accepted invalid identity');
    } catch (InvalidArgumentException $exception) {
        $check($exception->getCode() === 422, 'Invalid identity status');
    }
}
foreach ([['', ''], [null, null], ['token', 'other'], ['token', []]] as [$expected, $received]) {
    try {
        UsocInput::assertCsrf($expected, $received);
        throw new LogicException('Accepted invalid CSRF');
    } catch (RuntimeException $exception) {
        $check($exception->getCode() === 403, 'CSRF status');
    }
}
UsocInput::assertCsrf('token', 'token');
$check(true, 'Valid CSRF');

$validExecution=['effective_at'=>'2026-10-26 12:00:03','fiscal_approvals'=>[
    'student'=>'11111111-1111-4111-8111-111111111111','entity'=>'22222222-2222-4222-8222-222222222222']];
$check(UsocInput::courseChangeExecution($validExecution)===$validExecution,'Execution keeps exact approved fields');
foreach ([['effective_at'=>[]],['effective_at'=>'2026-02-30 12:00:00'],['effective_at'=>'2026-10-26 12:00'],
    ['amount'=>'0.01'],['fiscal_approvals'=>[]],['fiscal_approvals'=>['student'=>$validExecution['fiscal_approvals']['student'],'entity'=>$validExecution['fiscal_approvals']['student']]],
    ['entity_billing'=>['name'=>[]]],['notification_recipients'=>[['email'=>'attacker@example.test']]]] as $bad) {
    try { UsocInput::courseChangeExecution(array_replace($validExecution,$bad)); throw new LogicException('Accepted invalid execution'); }
    catch (InvalidArgumentException $error) { $check($error->getCode()===422,'Execution boundary validation'); }
}

// Real PHP HTTP controllers with an isolated session and signed-client fixture.
// No database or external request; verify what reaches the signer.
$root = sys_get_temp_dir() . '/uc013-' . bin2hex(random_bytes(8));
mkdir($root . '/app/ajax/alumnes', 0700, true);
foreach (['sifUsoc.php', 'usocFinancament.php'] as $file) {
    copy(dirname(__DIR__) . '/app/ajax/alumnes/' . $file, $root . '/app/ajax/alumnes/' . $file);
}
copy(dirname(__DIR__) . '/app/UsocInput.php', $root . '/app/UsocInput.php');
mkdir($root . '/app/pages', 0700, true);
copy(dirname(__DIR__) . '/app/pages/alumnes-usoc-financament.php', $root . '/app/pages/alumnes-usoc-financament.php');
file_put_contents($root . '/app/alumnes-usoc-financament.php', '<?php require __DIR__."/pages/alumnes-usoc-financament.php";');
foreach (['UsocCourseChangeAcademicRuntime.php','UsocCourseChangeAcademicService.php','UsocMoodleCourseWithdrawal.php'] as $file) copy(dirname(__DIR__).'/app/'.$file,$root.'/app/'.$file);
copy(dirname(__DIR__) . '/app/SifAuthenticatedActor.php', $root . '/app/SifAuthenticatedActor.php');
copy(dirname(__DIR__) . '/app/LegacyInvoiceMutationAuthorization.php', $root . '/app/LegacyInvoiceMutationAuthorization.php');
file_put_contents($root . '/app/LegacyUsocContext.php', <<<'STUB'
<?php
class FixtureUser {
    function getUsuari() { return 'server-actor'; }
    function getRols() { return ['SECRETARIA']; }
    function tePermisVisualitzacio($roles) { return !file_exists(__DIR__ . '/deny-edit') && $roles === 'SECRETARIA'; }
}
class FixtureIntranet {
    function consultaRolsEdiicio($page) { return $page === '/alumnes/mostrar-alumne/' ? 'SECRETARIA' : ''; }
}
class LegacyUsocContext {
    static function open() {
        putenv('SIF_USOC_COURSE_CHANGE_FISCAL_UI_ENABLED='.(file_exists(__DIR__.'/fiscal-ui-enabled')?'1':'0'));
        if(file_exists(__DIR__.'/cancellation-enabled')) putenv('SIF_USOC_CANCELLATION_UI_ENABLED=1');
        $_SESSION = ['csrf_alumnes_lifecycle' => 'token', 'csrf_usoc_financament' => 'token'];
        if (file_exists(__DIR__.'/hint')) $_SESSION['usoc_cancellation_hint']=json_decode(file_get_contents(__DIR__.'/hint'),true);
        if (file_exists(__DIR__ . '/deny-session')) throw new RuntimeException('Denied', 401);
        return [new FixtureUser(), new FixtureIntranet()];
    }
    static function persist($user, $intranet) {
        if(isset($_SESSION['usoc_cancellation_hint']))file_put_contents(__DIR__.'/hint',json_encode($_SESSION['usoc_cancellation_hint']));
    }
}
STUB);
file_put_contents($root . '/app/SifInternalUsocClient.php', <<<'STUB'
<?php
class SifInternalUsocClient {
    function __call($name, $args) {
        file_put_contents(__DIR__ . '/calls', json_encode([$name, $args]) . "\n", FILE_APPEND);
        if ($name==='cancellationExecutionStatus') return ['ok'=>true,'execution'=>[
            'REQUEST_ID'=>$args[2],'ACTOR_ID'=>$args[2]==='foreign'?'another':$args[0],
            'ID_INSC'=>12,'IDPAG'=>13,'STATE'=>'COMPLETED','OPERATION'=>'CANCELLATION',
            'REQUEST_JSON'=>json_encode(['entity'=>['fiscal_action'=>'DEFER_FISCAL','economic_action'=>'DEFER_REFUND','refund_reference'=>'private']]),
            'RESULT_JSON'=>'private',
        ]];
        return ['ok' => true, 'fixture_method' => $name, 'args' => $args, '_http_status' => 200];
    }
}
STUB);
$socket = stream_socket_server('tcp://127.0.0.1:0', $errno, $error);
if ($socket === false) throw new RuntimeException($error);
$address = stream_socket_get_name($socket, false);
fclose($socket);
$process = null;
try {
    $process = proc_open([PHP_BINARY, '-S', $address, '-t', $root . '/app'],
        [['pipe', 'r'], ['file', $root . '/server.log', 'a'], ['file', $root . '/server.log', 'a']],
        $pipes, $root, array_merge(getenv(), ['SIF_USOC_UI_ENABLED' => '1', 'SIF_USOC_CANCELLATION_ACADEMIC_ENABLED'=>'0', 'INTRANET_ALLOWED_ORIGINS' => 'http://localhost']));
    if (!is_resource($process)) throw new RuntimeException('Could not start fixture server');
    fclose($pipes[0]);
    for ($attempt = 0; $attempt < 100; ++$attempt) {
        $ready = @stream_socket_client('tcp://' . $address, $errno, $error, 0.1);
        if ($ready !== false) { fclose($ready); break; }
        usleep(20000);
    }
    $request = static function (string $file, array $payload, bool $csrf = true, string $method = 'POST', string $origin = 'http://localhost') use ($address): array {
        $json = $file === 'sifUsoc.php';
        $headers = ['Origin: ' . $origin, 'X-Requested-With: XMLHttpRequest', 'Content-Type: ' . ($json ? 'application/json' : 'application/x-www-form-urlencoded')];
        if ($csrf) $headers[] = 'X-CSRF-Token: token';
        $context = stream_context_create(['http' => ['method' => $method, 'header' => implode("\r\n", $headers),
            'content' => $json ? json_encode($payload) : http_build_query($payload), 'ignore_errors' => true, 'timeout' => 5]]);
        $body = file_get_contents('http://' . $address . '/ajax/alumnes/' . $file, false, $context);
        preg_match('/\s(\d{3})\s/', $http_response_header[0] ?? '', $matches);
        return [(int) ($matches[1] ?? 0), json_decode((string) $body, true)];
    };
    $payload = ['action' => 'issue_entity_invoice', 'actor_id' => 'forged', 'roles' => ['ADMIN'], 'input' => [
        'id_insc' => 12, 'idpag' => 13, 'student_amount' => '10.00', 'amount' => '90.25',
        'student_invoice_uuid' => 'student', 'billing' => ['name' => 'USOC']]];
    [$status, $body] = $request('sifUsoc.php', $payload);
    $check($status === 200 && $body['fixture_method'] === 'issueEntityInvoice', 'Modal signed dispatch');
    $check($body['args'][0] === 'server-actor' && $body['args'][1] === ['SECRETARIA'], 'Actor from session');
    $check($body['args'][2]['amount'] === '90.25', 'Exact amount reaches signer');
    $payment = ['action' => 'register_entity_payment', 'uuid_entity_invoice' => 'entity', 'payment' => ['amount' => '20.01', 'movement_date' => '2026-10-26', 'method' => 'TRANSFERENCIA']];
    [$status, $body] = $request('sifUsoc.php', $payment);
    $check($status === 200 && $body['args'][3]['amount'] === '20.01', 'Payment keeps exact amount');
    $baseline = file_get_contents($root . '/app/calls');
    $payment['payment']['amount'] = 20.01;
    [$status] = $request('sifUsoc.php', $payment);
    $check($status === 422, 'JSON payment floats rejected before signing');
    foreach (['90.251', '9e1', 90.25, []] as $amount) {
        $invalid = $payload; $invalid['input']['amount'] = $amount;
        [$status] = $request('sifUsoc.php', $invalid);
        $check($status === 422, 'Modal invalid money');
    }
    [$status] = $request('sifUsoc.php', $payload, false);
    $check($status === 403, 'Modal requires CSRF');
    [$status] = $request('sifUsoc.php', $payload, true, 'POST', 'https://attacker.invalid');
    $check($status === 403, 'Real same-origin guard rejects foreign origin');
    touch($root . '/app/deny-edit');
    [$status] = $request('sifUsoc.php', $payload);
    $check($status === 403, 'Modal requires edit permission');
    unlink($root . '/app/deny-edit');
    touch($root . '/app/deny-session');
    [$status] = $request('sifUsoc.php', $payload);
    $check($status === 401, 'Modal requires valid session');
    unlink($root . '/app/deny-session');
    [$status] = $request('sifUsoc.php', [], true, 'GET');
    $check($status === 405, 'Modal POST only');
    $check(file_get_contents($root . '/app/calls') === $baseline, 'Rejections never call signer');
    $form = ['action' => 'issue_entity_invoice', 'csrfToken' => 'token', 'id_insc' => '12', 'idpag' => '13',
        'student_invoice_uuid' => 'student', 'student_amount' => '10.00', 'amount' => '90.25', 'billing_name' => 'USOC', 'billing_nif' => 'G00000000'];
    [$status, $body] = $request('usocFinancament.php', $form);
    $check($status === 200 && $body['args'][2]['amount'] === '90.25', 'Form signed dispatch');
    $baseline = file_get_contents($root . '/app/calls');
    foreach (['90.251', '9e1'] as $amount) {
        $invalid = $form; $invalid['amount'] = $amount;
        [$status] = $request('usocFinancament.php', $invalid);
        $check($status === 422, 'Form rejects lossy money');
    }
    $invalid = $form; $invalid['csrfToken'] = 'wrong';
    [$status] = $request('usocFinancament.php', $invalid);
    $check($status === 403, 'Form requires valid CSRF');
    $form['id_insc'] = '1.5';
    [$status] = $request('usocFinancament.php', $form);
    $check($status === 422, 'Form rejects fractional identity');
    $check(file_get_contents($root . '/app/calls') === $baseline, 'Invalid forms never call signer');
    $change = ['action' => 'course_change_preview', 'id_insc' => '12', 'idpag' => '13',
        'target' => ['year' => '2027', 'month' => '01', 'course' => 'CURS-B', 'change_number' => 4]];
    [$status, $body] = $request('sifUsoc.php', $change);
    $check($status === 200 && $body['fixture_method'] === 'courseChangePreview', 'Course change preview dispatch');
    $check($body['args'][0] === 'server-actor' && $body['args'][4]['change_number'] === 4, 'Change actor and edition from validated proxy');
    $baseline = file_get_contents($root . '/app/calls');
    $bad = $change; $bad['target']['management_fee'] = '0.01';
    [$status] = $request('sifUsoc.php', $bad);
    $check($status === 422 && file_get_contents($root . '/app/calls') === $baseline, 'Browser cannot price its own change');
    $change['action'] = 'prepare_course_change';
    $change['request_id'] = 'change-test';
    $change['expected_pricing_fingerprint'] = str_repeat('a',64);
    [$status, $body] = $request('sifUsoc.php', $change);
    $check($status === 200 && $body['fixture_method'] === 'prepareCourseChange', 'Prepare dispatch');
    $check($body['args'][6] === str_repeat('a',64), 'Preview fingerprint preserved');
    $baseline = file_get_contents($root . '/app/calls');
    $change['expected_pricing_fingerprint'] = 'bad';
    [$status] = $request('sifUsoc.php', $change);
    $check($status === 422 && file_get_contents($root . '/app/calls') === $baseline, 'Invalid fingerprint never reaches signer');
    $academic=['action'=>'complete_course_change_academic','request_id'=>'change-test','reason'=>'Motiu'];
    [$status] = $request('sifUsoc.php',$academic);
    $check($status === 503,'Academic effects are OFF by default');
    [$status] = $request('sifUsoc.php',$academic,false);
    $check($status === 403,'Academic change requires CSRF before any adapter');
    $bad=$academic; $bad['destination_id_insc']=123;
    [$status] = $request('sifUsoc.php',$bad);
    $check($status === 422,'Browser cannot choose its own academic destination');
    $execute=['action'=>'execute_course_change','request_id'=>'change-test','destination_id_insc'=>'89','input'=>$validExecution];
    [$status,$body]=$request('sifUsoc.php',$execute);
    $check($status===200 && $body['args'][4]===$validExecution,'Fiscal execution keeps approved references and UTC seconds');
    $baseline=file_get_contents($root.'/app/calls');
    $bad=$execute; $bad['input']['effective_at']=[];
    [$status]=$request('sifUsoc.php',$bad);
    $check($status===422 && file_get_contents($root.'/app/calls')===$baseline,'Malformed date never reaches signer');
    $approval=['action'=>'course_change_approve_fiscal','request_id'=>'change-test','payer_role'=>'student','approval_request_id'=>'approval-test',
        'proposal_fingerprint'=>str_repeat('a',64),'invoice_type'=>'R4','legal_basis'=>'Explicit synthetic legal basis','business_facts'=>'Explicit documented synthetic facts'];
    [$status,$body]=$request('sifUsoc.php',$approval);
    $check($status===200 && $body['args'][0]==='server-actor' && $body['args'][2]['invoice_type']==='R4','Human classification uses authenticated actor');
    $baseline=file_get_contents($root.'/app/calls');
    $bad=$approval;$bad['correction']=['amount'=>'-1.00'];
    [$status]=$request('sifUsoc.php',$bad);
    $check($status===422 && file_get_contents($root.'/app/calls')===$baseline,'Browser cannot approve its own correction amount');
    [$status]=$request('sifUsoc.php',$approval,false);
    $check($status===403,'Fiscal approval requires CSRF');
    $html=file_get_contents('http://'.$address.'/alumnes-usoc-financament.php');
    $check(!str_contains($html,'id="usoc-change-fiscal"'),'Fiscal UI hidden by default');
    touch($root.'/app/fiscal-ui-enabled');
    $html=file_get_contents('http://'.$address.'/alumnes-usoc-financament.php');
    $check(str_contains($html,'id="usoc-change-fiscal"') && str_contains($html,'id="usoc-fiscal-student-type"'),'Fiscal UI renders human classification when enabled');
    unlink($root.'/app/fiscal-ui-enabled');
    $tax=['action'=>'cancellation_approval_status','request_id'=>'cancel-test','id_insc'=>12,'idpag'=>13,'input'=>[],'payer_role'=>'student'];
    [$status]=$request('sifUsoc.php',$tax);
    $check($status===403,'Cancellation proposal requires enabled UI');
    touch($root.'/app/cancellation-enabled');
    [$status,$body]=$request('sifUsoc.php',$tax);
    $check($status===200 && $body['args'][0]==='server-actor' && $body['args'][2]===$tax,'Cancellation proposal binds server actor');
    [$status]=$request('sifUsoc.php',$tax+['actor_id'=>'untrusted']);
    $check($status===422,'Cancellation approval rejects actor override');
    $tax['action']='cancellation_approve_fiscal';
    [$status]=$request('sifUsoc.php',$tax);
    $check($status===422,'Missing cancellation classification rejected');
    $tax+=['invoice_type'=>'R4','legal_basis'=>'test','business_facts'=>'fixture','proposal_fingerprint'=>str_repeat('a',64)];
    [$status]=$request('sifUsoc.php',$tax,false);
    $check($status===403,'Cancellation approval requires CSRF');
    [$status,$body]=$request('sifUsoc.php',$tax);
    $check($status===200 && $body['args'][2]===$tax,'Cancellation approval forwards exact decision');

    [$status]=$request('sifUsoc.php',['action'=>'execute_cancellation','request_id'=>'cancel-test','id_insc'=>12,'idpag'=>13,'input'=>[]]);
    $check($status===503,'No economic write when academic cancellation is disabled');
    file_put_contents($root.'/app/hint',json_encode([12=>['actor'=>'server-actor','idpag'=>13,'request_id'=>'cancel-test']]));
    [$status,$body]=$request('sifUsoc.php',['action'=>'cancellation_execution_status','request_id'=>'cancel-test']);
    $check($status===200 && $body['execution']['STATE']==='COMPLETED' && $body['academic']['state']==='UNAVAILABLE','Financial receipt survives disabled academic runtime');
    $check($body['decisions']['entity']['economic_action']==='DEFER_REFUND' && !str_contains(json_encode($body),'private')
        && !isset($body['execution']['ACTOR_ID']),'Only payer decisions and public status returned');
    [$status]=$request('sifUsoc.php',['action'=>'cancellation_execution_status','request_id'=>'foreign']);
    $check($status===409,'Status cannot use a different actor');
    $page='http://'.$address.'/alumnes-usoc-financament.php?id_insc=12&idpag=';
    $check(str_contains(file_get_contents($page.'13'),'value="cancel-test"'),'Same actor and enrollment can recover in another tab');
    $check(!str_contains(file_get_contents($page.'14'),'cancel-test'),'Payment mismatch suppresses recovery');
    file_put_contents($root.'/app/hint',json_encode([12=>['actor'=>'another','idpag'=>13,'request_id'=>'cancel-test']]));
    $check(!str_contains(file_get_contents($page.'13'),'cancel-test'),'Actor mismatch suppresses recovery');
    [$status, $body] = $request('sifUsoc.php', ['action'=>'course_change_execution_status','request_id'=>'change-test']);
    $check($status === 200 && $body['fixture_method'] === 'courseChangeExecutionStatus', 'Status dispatch');
} finally {
    if (is_resource($process)) { proc_terminate($process); proc_close($process); }
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($files as $file) {
        if ($file->isDir()) rmdir($file->getPathname()); else unlink($file->getPathname());
    }
    rmdir($root);
}
echo "UC-013 intranet boundary: {$passed} passed, 0 failed\n";
