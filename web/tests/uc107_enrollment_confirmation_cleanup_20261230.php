<?php
declare(strict_types=1);
// No database, credentials, SMTP, TPV or deployment. Source-order regression
// on both public WEB and private PAY copies, plus actual academic token codec.
$root=dirname(__DIR__,2);
function uc107Assert(bool $ok,string $label):void {
    if (!$ok) throw new LogicException($label);
}
function uc107Before(string $s,string $left,string $right):bool {
    $a=strpos($s,$left); $b=strpos($s,$right);
    return $a!==false && $b!==false && $a<$b;
}
foreach(['web/public/ajax/','sif/private/checkout-release/ajax/'] as $base) {
    foreach(['enviarInscripcio.php','enviarInscripcioAfiliat.php'] as $file) {
        $s=file_get_contents($root.'/'.$base.$file);
        uc107Assert(uc107Before($s,'$stmt->num_rows !== 1','Uc107EnrollmentWriteScope::acquire('),$base.$file.' unique key before lock');
        uc107Assert(uc107Before($s,'$stmt->fetch() !== true','$uc107Attempt->begin('),$base.$file.' complete key before replay');
        uc107Assert(uc107Before($s,"throw new RuntimeException('COURSE_INVITATION_KEY_INVALID', 503)",'->reserveIdPag('),$base.$file.' refusal before IDPAG');
    }
    $s=file_get_contents($root.'/'.$base.'enviarInscripcioPack.php');
    uc107Assert(uc107Before($s,'$hashIdInserit = uc015PackConfirmationHash($idInserit, $keyEncr);','->commitTransaction('),$base.' PACK encode before commit');
    uc107Assert(uc107Before($s,'->confirmPersisted((int) $idInserit)','echo $hashIdInserit;'),$base.' PACK ACK before response');
    $smtp=substr($s,strpos($s,"else if ($".'uc107FailureTag'." === 'PACK_SMTP_DEV_CONFIG_UNAVAILABLE'"));
    uc107Assert(uc107Before($smtp,'->releaseNamedLock(','->desconectarBD('),$base.' SMTP refusal release before close');
    uc107Assert(uc107Before($smtp,'$packRequestLockReserved = false;','->desconectarBD('),$base.' SMTP refusal no second unlock');
    uc107Assert(str_contains($s,"UC015_PACK_ACK_UNLOCK_FAILED") && str_contains($s,"UC015_PACK_FINAL_UNLOCK_FAILED"),$base.' cleanup cannot mask reply');
}
foreach(['web/app/DescompteGrup.php','sif/private/checkout-release/DescompteGrup.php'] as $path) {
    $s=file_get_contents($root.'/'.$path);
    uc107Assert(uc107Before($s,'Uc118GroupConfirmationTokenV2::prepareNonce()','->startReceipts('),$path.' nonce preflight');
    uc107Assert(str_contains($s,'$hashIdPag = Uc118GroupConfirmationTokenV2::issue('),$path.' academic token V2');
    uc107Assert(str_contains($s,'$paymentToken = $legacyPaymentToken;'),$path.' independent payment token');
}
require_once $root.'/sif/private/checkout-release/inc/Uc118GroupConfirmationTokenV2.php';
$key=str_repeat('test-key-',8);
$token=Uc118GroupConfirmationTokenV2::issue(123,$key,Uc118GroupConfirmationTokenV2::prepareNonce());
uc107Assert(Uc118GroupConfirmationTokenV2::validEnvelope($token),'academic token can be read');
uc107Assert(!Uc118GroupConfirmationTokenV2::validEnvelope('gt1.PACK.123'),'payment envelope not academic');
$release=$root.'/sif/private/checkout-release/';
$manifest=json_decode(file_get_contents($release.'release-manifest.json'),true,512,JSON_THROW_ON_ERROR);
$hashes=array_column($manifest['files'],'sha256','path');
foreach(['DescompteGrup.php','ajax/enviarInscripcio.php','ajax/enviarInscripcioAfiliat.php','ajax/enviarInscripcioPack.php'] as $path) {
    uc107Assert(hash_file('sha256',$release.$path)===($hashes[$path]??null),'release manifest '.$path);
}
echo "UC107 confirmation and receipt cleanup regression PASS\n";
