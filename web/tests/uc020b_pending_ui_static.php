<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit(1);}
$root=dirname(__DIR__,2);
$web=@file_get_contents($root.'/web/js1619773569/mostrarInscripcions.min.js');
$route=@file_get_contents($root.'/web/ajax/requestSensitiveDiscountPendingEnrollment.php');
$legacy=@file_get_contents($root.'/web/ajax/enviarInscripcio.php');
$preview=@file_get_contents($root.'/web/ajax/calcularPreu.php');
if(!is_string($web)||!is_string($route)||!is_string($legacy)||!is_string($preview)){
    fwrite(STDERR,"[FAIL] UC020b WEB pending sources missing\n");exit(1);
}
$checks=[
 'price preview ordinary uses POST'=>str_contains($web, "url: path + \"ajax/calcularPreu.php\",\n\t\t\tmethod: \"POST\""),
 'price preview ACUM1 uses POST'=>str_contains($web, "url: path + 'ajax/calcularPreu.php',\n\t\tmethod: 'POST'"),
 'preview endpoint reads POST and has no SMTP handler'=>str_contains($preview, "\$previewMethod === 'POST' ? \$_POST : \$_GET")
    && str_contains($preview, 'catch(Throwable $e) {')
    && !str_contains($preview, 'echo missatgeError('),
 'parses pending JSON without assuming payment token'=>str_contains($web,'pendingResponse = JSON.parse(pendingRaw)'),
 'accepts pending SIF'=>str_contains($web,"pendingResponse.status === 'PENDING_SIF'"),
 'accepts staged SIF operation'=>str_contains($web,"pendingResponse.status === 'SIF_OPERATION_STAGED'"),
 'requires actual positive WEB id'=>str_contains($web,'Number.isSafeInteger(pendingResponse.idInsc)'),
 'requires no payment'=>str_contains($web,'pendingResponse.paymentEnabled === false'),
 'requires no seat'=>str_contains($web,'pendingResponse.placeReserved === false'),
 'requires no automatic document right'=>str_contains($web,'pendingResponse.sifCaseCreated === false'),
 'requires no notification claim'=>str_contains($web,'pendingResponse.notificationSent === false'),
 'uses text not HTML for public status'=>str_contains($web,"$('#modalSuccessBody').text("),
 'pending response precedes normal V2 token processing'=>
    strpos($web,"pendingResponse.status === 'PENDING_SIF'")!==false
    && strpos($web,'const receiptToken = String(msg).trim();')!==false
    && strpos($web,"pendingResponse.status === 'PENDING_SIF'")
       < strpos($web,'const receiptToken = String(msg).trim();'),
 'pending response precedes UC116 private upload on normal confirmation'=>
    strpos($web,"pendingResponse.status === 'PENDING_SIF'")!==false
    && strpos($web,'await uc116Uploader(')!==false
    && strpos($web,"pendingResponse.status === 'PENDING_SIF'")
       < strpos($web,'await uc116Uploader('),
 'never restores obsolete browser document uploader'=>
    !str_contains($web,'enviarImatgeCarnetInscripcio.php'),
 'preserves main UC116 private upload check'=>str_contains($web,'UC116_DOCUMENT_REQUIRED')
    && str_contains($web,'submitDocumentaryEvidence'),
 'preserves main UC116 MIME allowlist'=>str_contains($web,"!['image/jpeg', 'image/png', 'application/pdf'].includes(evidenceFile.type)"),
 'preserves main UC020c/d stacked promotion UI'=>str_contains($web,'calcularCodiAcumulableUC020(')
    && str_contains($web,'preuPromoPercentatgeCentims(baseCodi, Number(promoDesc))'),
 'keeps UC107 normal token guard'=>str_contains($web,'/^uc107v2\\.'),
 'backend only stages after WEB write'=>strpos($route,'$result = UC020bPendingEnrollmentWriter::fromEnvironment')<strpos($route,'UC020bWebStageClient::fromEnvironment'),
 'staging is independently gated'=>str_contains($route,"WEB_UC020B_SIF_STAGE_DEV_ENABLED"),
 'staging failure cannot roll back committed WEB'=>str_contains($route,'catch (Throwable $stageError)'),
 'legacy sensitive category guard remains'=>str_contains($legacy,'UC020bSensitiveDiscountAdmission::rejectionStatus'),
 'legacy checkout still prohibits IDPAG for category'=>strpos($legacy,'requestSensitiveDiscountPendingEnrollment.php')<strpos($legacy,'$connexio->reserveIdPag()'),
];
$pass=0;$fail=0;
foreach($checks as $name=>$ok){
    if($ok){++$pass;echo '[PASS] '.$name.PHP_EOL;}
    else{++$fail;fwrite(STDERR,'[FAIL] '.$name.PHP_EOL);}
}
echo 'UC020b pending enrollment UI: '.$pass.' PASS / '.$fail.' FAIL'.PHP_EOL;
exit($fail?1:0);
