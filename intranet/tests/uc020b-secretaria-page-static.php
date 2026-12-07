<?php

declare(strict_types=1);

if(PHP_SAPI!=='cli'){http_response_code(404);exit(1);}
$root=dirname(__DIR__);
$page=@file_get_contents($root.'/app/pages/validar-descomptes-sensibles.php');
$handler=@file_get_contents($root.'/app/ajax/alumnes/manageSensitiveDiscountEvidence.php');
if(!is_string($page)||!is_string($handler)){
    fwrite(STDERR,'[FAIL] Secure UC020b secretary files missing'.PHP_EOL);exit(1);
}
$checks=[
    'page gates DEV before HTML'=>strpos($page,'UC020bSecretaryEvidenceGate::assertEnabled()')<strpos($page,'<!doctype html>'),
    'page revalidates credential session'=>str_contains($page,"require dirname(__DIR__).'/inc/comprovarSessio.php'"),
    'page checks current intake or preview role'=>str_contains($page,"::pageActor((bool)(\$configOk??false))"),
    'page mints session CSRF'=>str_contains($page,"\$_SESSION['csrf_uc020b_evidence']=bin2hex(random_bytes(32))"),
    'nonce CSP limits inline scripts'=>str_contains($page,'script-src \'nonce-$nonce\''),
    'page connects same-origin only'=>str_contains($page,"connect-src 'self'"),
    'page has no GET mutation'=>!str_contains($page,"method:'GET'"),
    'page uses safe DOM textContent'=>str_contains($page,'output.textContent = message'),
    'page never injects HTML'=>!str_contains($page,'.innerHTML'),
    'page has no browser persistence'=>!str_contains($page,'localStorage')&&!str_contains($page,'sessionStorage'),
    'download gated by preview hash'=>str_contains($page,"download.disabled=!previewHash||previewUuid!==uuid.value.trim().toLowerCase()"),
    'content hash validated in browser'=>str_contains($page,"crypto.subtle.digest('SHA-256', buf)"),
    'explicit review checkbox before decision'=>str_contains($page,'downloadedHash!==previewHash || !reviewed.checked'),
    'download object URL revoked'=>str_contains($page,'URL.revokeObjectURL(url)'),
    'handler forces attachment disposition'=>str_contains($handler,'Content-Disposition: attachment'),
    'handler validates downloaded SHA'=>str_contains($handler,'hash_equals($hash,hash(\'sha256\',$bytes))'),
    'preview required to decide'=>str_contains($page,'if(!previewHash || previewUuid!==uuid.value.trim().toLowerCase() || downloadedHash!==previewHash || !reviewed.checked)'),
    'submit keeps one stable requestId'=>str_contains($page,'if(!submitRequestId)submitRequestId=crypto.randomUUID()'),
    'resolve keeps one stable requestId bound to intent'=>str_contains($page,'if(resolveRequestId===null){resolveRequestId=crypto.randomUUID();resolveIntent=intent;}'),
    'no original filename sent'=>!str_contains($page,'payload.append(\'filename\''),
    'handler checks feature gate'=>str_contains($handler,'UC020bSecretaryEvidenceGate::assertEnabled()'),
    'handler checks POST'=>str_contains($handler,"\$_SERVER['REQUEST_METHOD']"),
    'handler uses current session roles'=>str_contains($handler,'UC020bSecretaryEvidenceGate::actor'),
    'handler checks CSRF'=>str_contains($handler,'UC020bSecretaryEvidenceGate::csrf'),
    'handler signs via UC116 client'=>str_contains($handler,'SifInternalDiscountEvidenceClient'),
    'handler strips private output'=>str_contains($handler,'UC020bSecretaryEvidenceGate::publicResult'),
    'handler sends no private exception text'=>!str_contains($handler,'$e->getMessage()'),
    'case intake UI exists'=>str_contains($page,'id="requestCase"')&&str_contains($page,"requestSensitiveDiscountCase.php"),
    'case intake keeps stable request id'=>str_contains($page,'if(!intakeRequestId)intakeRequestId=crypto.randomUUID()'),
    'case intake has no price fields'=>!str_contains($page,"p.append('amount'")&&!str_contains($page,"p.append('price'"),
    'case intake refuses payment'=>str_contains($page,'reply.result.payment_enabled!==false'),
    'handler independently requests case-scoped signed preview'=>str_contains($handler,"'action'=>'preview','uuid_validation'"),
    'handler checks preview before binary download'=>strpos($handler,'$approvedPreview=UC020bSecretaryEvidenceGate::publicResult(')!==false && strpos($handler,'$approvedPreview=UC020bSecretaryEvidenceGate::publicResult(')<strpos($handler,'$reply=$client->call($actor,$roles,$payload);'),
    'handler rejects mismatched preview before decoding document'=>strpos($handler,'UC020bSecretaryEvidenceGate::assertDownloadMatchesPreview(')!==false && strpos($handler,'UC020bSecretaryEvidenceGate::assertDownloadMatchesPreview(')<strpos($handler,'base64_decode($encoded,true)'),
    'handler binds resolve response to submitted decision'=>str_contains($handler,"\$action==='resolve' ? \$payload['decision'] : null"),
    'handler does not activate P05 legacy'=>!str_contains($handler,'Intranet.php'),
    'projection fieldset has a stable case-bound request id'=>str_contains($page,'id="uc020bProjectionPanel"')&&str_contains($page,'id="uc020bProjectionRequestId"'),
    'projection cannot collect raw sensitive category or price'=>!str_contains($page,'id="uc020bProjectionConsentProof"')&&!str_contains($page,'id="uc020bProjectionInternalReason"'),
    'projection phases begin disabled'=>str_contains($page,'id="uc020bProjectionComplete" type="button" disabled')&&!str_contains($page,'id="uc020bProjectionAcknowledge"'),
    'approved amount binding is an explicit disabled action'=>str_contains($page,'id="uc020bProjectionBind" type="button" disabled'),
    'projection JS uses CSP nonce and local path'=>str_contains($page,'src="/js/uc020b-price-projection.js"')&&str_contains($page,'<script nonce="<?= htmlspecialchars($nonce,ENT_QUOTES,\'UTF-8\') ?>" src="/js/uc020b-price-projection.js"'),
];
$pass=0;$fail=0;
foreach($checks as $name=>$ok){if($ok){++$pass;echo '[PASS] '.$name.PHP_EOL;}else{++$fail;fwrite(STDERR,'[FAIL] '.$name.PHP_EOL);}}
echo 'UC020b secretary page static: '.$pass.' PASS / '.$fail.' FAIL'.PHP_EOL;
exit($fail?1:0);
