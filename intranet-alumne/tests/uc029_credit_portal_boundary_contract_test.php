<?php
declare(strict_types=1);
/** UC-029 portal/static boundary regression; no real Moodle authentication. */
$portal = file_get_contents(dirname(__DIR__) . '/ajax/cursos/uc029CreditIdentityProof.php');
$web = file_get_contents(dirname(__DIR__,2) . '/web/public/ajax/uc029CreditIdentityPortalInternal.php');
$sif = file_get_contents(dirname(__DIR__,2) . '/sif/public/api/credits/verify-holder-identity.php');
$issuer = file_get_contents(dirname(__DIR__,2) . '/web/app/inc/Uc029CreditIdentityHandoff.php');
$checks = [
    'live Moodle authenticated principal' => str_contains($portal, 'CampusPaymentSession::principal()'),
    'Moodle sesskey validation' => str_contains($portal, "confirm_sesskey("),
    'no username from POST' => !str_contains($portal, "$" . "_POST['username']"),
    'portal OFF by default' => str_contains($portal, "UC029_IDENTITY_PORTAL_ENABLED"),
    'WEB OFF by default' => str_contains($web, "UC029_IDENTITY_WEB_ENABLED"),
    'SIF OFF by default' => str_contains($sif, "SIF_UC029_IDENTITY_VERIFY_ENABLED"),
    'WEB durable nonce journal' => str_contains($web, 'Uc029CreditIdentityReplay::claimMysql'),
    'WEB HMAC proof before SIF' => str_contains($web, 'Uc029CreditIdentityHandoff::verify'),
    'WEB SIF-only verifier' => str_contains($web, 'Uc029CreditIdentitySifClient'),
    'SIF dedicated HMAC key' => str_contains($sif, "SIF_UC029_WEB_HMAC_SECRET"),
    'SIF dedicated role' => str_contains($sif, 'WEB_CREDIT_IDENTITY_PROOF'),
    'SIF attested holder mapping' => str_contains($sif, 'VerifiedCreditHolderIdentity::verify'),
    'HMAC issuer 90-second expiry' => str_contains($issuer, 'public const TTL = 90'),
    'SIF does not expose NIF in response' => str_contains($sif, 'echo \'{"ok":true,"verified":true}\''),
    'WEB does not create a cookie/session yet' => !str_contains($web, 'setcookie(') && !str_contains($web, 'session_start('),
    'SIF not using student economics API' => !str_contains($sif, 'StudentBalanceSummaryService'),
    'portal never requests a credit debit' => !str_contains($portal, 'registerPayment('),
];
foreach ($checks as $name => $ok) {
    if (!$ok) throw new RuntimeException('UC029 static boundary failed: ' . $name);
}
echo 'UC029 portal/server boundary: ' . count($checks) . " PASS / 0 FAIL (static)\n";
