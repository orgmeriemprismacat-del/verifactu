<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
// The pure invalid-input test never connects to MySQL. Some CI PHP images
// intentionally have no mysqli extension; a harmless type-only stand-in lets
// the validation branch be tested without misreporting this as a DB test.
if (!class_exists('mysqli', false)) {
    class mysqli {}
}

require_once dirname(__DIR__) . '/app/inc/Uc118Uc091GroupHandoff.php';

$context = [
    'request_key' => str_repeat('a', 32),
    'commercial_sha256' => str_repeat('b', 64),
    'course' => 'C01',
    'year' => 2026,
    'month' => '10',
    'price_id' => 33,
    'member_count' => 3,
    'unit_base' => '120.00',
    'unit_group' => '100.00',
];
// Use the REAL UC091 pricing policy, not an invented rule_hash.
$quote = Uc091GroupTierQuotePolicy::resolve(
    33, 3, '120.00', '2026-01-01', null,
    [[
        'ID_PREU'=>'33', 'NUM_ALUMN_MIN'=>'3', 'NUM_ALUMN_MAX'=>'5',
        'PREU'=>'100.00', 'DATAI'=>'2026-01-01', 'DATAF'=>null,
    ]],
    '2026-10-26 10:00:00'
);
$quote['edition'] = ['course_code'=>'C01','year'=>2026,'month'=>'10','id_preu'=>33];
$quote['group_quoted_snapshot_sha256'] = str_repeat('b',64);
$passed=0; $failed=[];
$test=static function(string $name, callable $check) use (&$passed,&$failed):void {
    try { $check(); ++$passed; }
    catch (Throwable $error) { $failed[] = $name . ': ' . $error::class . ' ' . $error->getMessage(); }
};
$reject=static function(callable $check):void {
    try { $check(); } catch (DomainException $error) { return; }
    throw new RuntimeException('Expected domain rejection');
};
$mutate=static function(array $source, string $field, mixed $value):array {
    $source[$field]=$value; return $source;
};

$test('academic-edition-code-with-no-calendar-month-assumption',static function()use($context,$quote):void {
    $academicContext=$context;$academicContext['month']='A1';
    $academicQuote=$quote;$academicQuote['edition']['month']='A1';
    Uc118Uc091GroupHandoff::assertCommercialIdentity($academicContext,$academicQuote);
});
$test('commercial-quote-matches', static fn() =>
    Uc118Uc091GroupHandoff::assertCommercialIdentity($context,$quote)
);
foreach ([
    'wrong-year'=>['edition','year',2027],
    'wrong-month'=>['edition','month','11'],
    'wrong-course'=>['edition','course_code','OTHER'],
    'same-euros-different-id-preu'=>['edition','id_preu',34],
    'pricing-id-preu-changed'=>['pricing','id_preu',34],
    'changed-count'=>['pricing','participant_count',4],
    'changed-source-base'=>['pricing','unit_base_amount','119.00'],
    'changed-source-unit'=>['pricing','unit_group_amount','99.99'],
    'invalid-rule-hash'=>['pricing','rule_hash','malformed'],
    'changed-unit-base'=>['participant','IMPORT_BASE','119.00'],
    'changed-unit-group'=>['participant','TOTAL','99.99'],
    'changed-discount'=>['participant','DESC_IMPORT','19.99'],
] as $label => [$field,$column,$new]) {
    $test($label, static function() use ($reject,$context,$quote,$field,$column,$new):void {
        $different = $quote;
        $different[$field][$column]=$new;
        $reject(static fn()=>Uc118Uc091GroupHandoff::assertCommercialIdentity($context,$different));
    });
}
foreach ([
    'changed-total'=>'301.00',
    'missing-total'=>null,
    'malformed-total'=>'300.001',
] as $label=>$total) {
    $test($label, static function() use ($reject,$context,$quote,$total):void {
        $changed=$quote;
        $changed['group_total']=$total;
        $reject(static fn()=>Uc118Uc091GroupHandoff::assertCommercialIdentity($context,$changed));
    });
}
$test('commercial-sha-changed',static function() use($reject,$context,$quote):void {
    $wrong=$quote;$wrong['group_quoted_snapshot_sha256']=str_repeat('c',64);
    $reject(static fn()=>Uc118Uc091GroupHandoff::assertCommercialIdentity($context,$wrong));
});
$test('course-identity-exceeds-WEB-schema',static function()use($reject,$context,$quote,$mutate):void {
    $reject(static fn()=>Uc118Uc091GroupHandoff::assertCommercialIdentity(
        $mutate($context,'course','12345678901'),$quote));
});
$test('bad-request-key',static function() use($reject,$context,$quote,$mutate):void {
    $reject(static fn()=>Uc118Uc091GroupHandoff::assertCommercialIdentity(
        $mutate($context,'request_key','invalid'),$quote));
});
$test('two-members',static function() use($reject,$context,$quote,$mutate):void {
    $reject(static fn()=>Uc118Uc091GroupHandoff::assertCommercialIdentity(
        $mutate($context,'member_count',2),$quote));
});
$test('too-many-members',static function() use($reject,$context,$quote,$mutate):void {
    $reject(static fn()=>Uc118Uc091GroupHandoff::assertCommercialIdentity(
        $mutate($context,'member_count',501),$quote));
});
$test('bad-quoted-unit',static function() use($reject,$context,$quote,$mutate):void {
    $reject(static fn()=>Uc118Uc091GroupHandoff::assertCommercialIdentity(
        $mutate($context,'unit_group','100.001'),$quote));
});

$secret=str_repeat('s',48);
putenv('UC091_GROUP_QUOTE_HMAC_SECRET='.$secret);
$_SERVER['REQUEST_METHOD']='GET';
// Real synthetic PHP session: the writer must not trust a caller-owned copy.
session_id('test-session');
if (!session_start()) throw new RuntimeException('Test session unavailable');
$session =& $_SESSION;
$session=[];
$token=Uc118Uc091GroupHandoff::present($session,$context,$quote,'test-session',100);
$academic=['2026-11-01','2027-01-31','30',null];
$academicToken=Uc118GroupPresentedQuoteGate::present(
    $session, Uc118GroupPresentedQuoteGate::fingerprint(
        $context['commercial_sha256'],'grup',$academic
    ), 'test-session',100
);
$_SERVER['REQUEST_METHOD']='POST';
$test('signed-two-request-handoff',static function()use($session,$context,$quote,$token,$secret):void{
    $received=Uc118Uc091GroupHandoff::verifyPost(
        $session,$context,$quote,$token,'test-session',101);
    if (($received['quote']['quoted_at']??null)!=='2026-10-26 10:00:00'
        || ($received['presentation_session']['uc091_presented_group_quote_v2']['commercial_sha256']??null)
           !==$context['commercial_sha256']
        || str_contains(json_encode($received['presentation_session'],JSON_THROW_ON_ERROR),$secret)
        || isset($received['quote']['group_payload_sha256'])) {
        throw new RuntimeException('Commercial proof was altered or secret was stored');
    }
});
$verified=Uc118Uc091GroupHandoff::verifyPost(
    $session,$context,$quote,$token,'test-session',101
);
$verified['uc118_consent']=Uc118GroupPresentedQuoteGate::captureAccepted(
    $session,$context,$academic,'grup',$academicToken,'1','test-session',101
);
$test('missing-accepted-academic-proof',static function()use($verified,$context,$reject):void {
    $changed=$verified;unset($changed['uc118_consent']);
    $reject(static fn()=>Uc118Uc091GroupHandoff::assertVerifiedBeforeEffects($changed,$context,102));
});
$test('year-2200-rejected',static function()use($context,$quote,$reject):void {
    $badContext=$context;$badContext['year']=2200;
    $badQuote=$quote;$badQuote['edition']['year']=2200;
    $reject(static fn()=>Uc118Uc091GroupHandoff::assertCommercialIdentity($badContext,$badQuote));
});
$test('internal-ingress-reverifies-prior-GET',static fn()=>
    Uc118Uc091GroupHandoff::assertVerifiedBeforeEffects($verified,$context,102));
$test('internal-ingress-no-boolean-bypass',static fn()=>$reject(static fn()=>
    Uc118Uc091GroupHandoff::assertVerifiedBeforeEffects([], $context,102)));
$test('internal-ingress-rejects-expired-token',static fn()=>$reject(static fn()=>
    Uc118Uc091GroupHandoff::assertVerifiedBeforeEffects($verified,$context,1001)));
$test('internal-ingress-rejects-future-verification',static function()use($verified,$context,$reject):void {
    $changed=$verified;$changed['verified_at']=103;
    $reject(static fn()=>Uc118Uc091GroupHandoff::assertVerifiedBeforeEffects($changed,$context,102));
});
$test('internal-ingress-rejects-tampered-request-key',static function()use($verified,$context,$reject):void {
    $changed=$verified;$changed['request_key']=str_repeat('f',32);
    $reject(static fn()=>Uc118Uc091GroupHandoff::assertVerifiedBeforeEffects($changed,$context,102));
});
$test('internal-ingress-rejects-synthetic-composition',static function()use($verified,$context,$reject):void {
    $changed=$verified;$changed['quote']['group_quoted_snapshot_sha256']=str_repeat('f',64);
    $reject(static fn()=>Uc118Uc091GroupHandoff::assertVerifiedBeforeEffects($changed,$context,102));
});
$test('internal-ingress-rejects-POST-only-payload-before-stage',static function()use($verified,$context,$reject):void {
    $changed=$verified;$changed['quote']['group_payload_sha256']=str_repeat('c',64);
    $reject(static fn()=>Uc118Uc091GroupHandoff::assertVerifiedBeforeEffects($changed,$context,102));
});
$test('internal-ingress-rejects-wrong-session',static function()use($verified,$context,$reject):void {
    $changed=$verified;$changed['session_id']='wrong';
    $reject(static fn()=>Uc118Uc091GroupHandoff::assertVerifiedBeforeEffects($changed,$context,102));
});
$test('handoff-does-not-retain-secret',static function()use($verified,$secret):void {
    if (isset($verified['secret']) ||
        str_contains(json_encode($verified,JSON_THROW_ON_ERROR),$secret)) {
        throw new RuntimeException('HMAC secret was stored in handoff');
    }
});
$test('missing-post-token',static fn()=>$reject(static fn()=>
    Uc118Uc091GroupHandoff::verifyPost($session,$context,$quote,null,'test-session',101)));
$test('invalid-session',static fn()=>$reject(static fn()=>
    Uc118Uc091GroupHandoff::verifyPost($session,$context,$quote,$token,'other-session',101)));
$test('expired-presentation',static fn()=>$reject(static fn()=>
    Uc118Uc091GroupHandoff::verifyPost($session,$context,$quote,$token,'test-session',1001)));
$test('no-prior-get',static fn()=>$reject(static fn()=>
    Uc118Uc091GroupHandoff::verifyPost([],$context,$quote,$token,'test-session',101)));
$test('invalidated-on-edit',static function()use($reject,$session,$context,$quote,$token):void {
    Uc118Uc091GroupHandoff::invalidate($session);
    $reject(static fn()=>Uc118Uc091GroupHandoff::verifyPost(
        $session,$context,$quote,$token,'test-session',101));
});
$test('invalid-final-stage-input-before-database',static function()use($reject):void {
    $db=new mysqli();
    $reject(static fn()=>Uc118Uc091GroupHandoff::stageBeforeCommit(
        $db,[],1,str_repeat('a',32),str_repeat('b',64),[1,2,3]));
});
$test('duplicate-enrollment-ids-rejected-before-DB',static function()use($reject,$verified,$context):void {
    $db=new mysqli();
    $reject(static fn()=>Uc118Uc091GroupHandoff::stageBeforeCommit(
        $db,$verified,101,$context['request_key'],str_repeat('e',64),[101,102,101]
    ));
});
putenv('UC091_GROUP_QUOTE_HMAC_SECRET');
$test('no-signing-secret-fails-closed',static function():void{
    try {Uc118Uc091GroupHandoff::signingSecret();}
    catch(RuntimeException $error){return;}
    throw new RuntimeException('HMAC missing secret was accepted');
});

session_destroy();
echo 'UC118 / UC091 WEB handoff: '.$passed.' PASS / '.count($failed).' FAIL'.PHP_EOL;
foreach($failed as $error){echo 'FAIL '.$error.PHP_EOL;}
exit($failed ? 1 : 0);
