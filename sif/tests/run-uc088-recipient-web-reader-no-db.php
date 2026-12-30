<?php
declare(strict_types=1);
// No HTTP, real DB, payment intents, SMTP, or hosted flag changes.
require_once dirname(__DIR__).'/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;

$open = new ReflectionMethod(ConnectionFactory::class, 'makePayCheckoutWebReader');
$cases = 0;
$check = static function (bool $ok, string $label) use (&$cases): void {
    if (!$ok) throw new LogicException($label);
    ++$cases;
};
$refusal = static function (array $config, string $message) use ($open, $check): void {
    try {
        $open->invoke(null, $config, ['source_channel'=>'INTERNAL_API','request_id'=>'c14551ca-f128-4b9a-b94c-15d980efaba5','roles'=>['PAYMENT_CHANNEL']], 'PACK', 'scope');
    } catch (RuntimeException $error) {
        $check($error->getMessage() === $message, 'Wrong reader decision: '.$error->getMessage());
        return;
    }
    throw new LogicException('Unexpected reader connection; fixture deliberately lacks a DSN');
};

$server = $_SERVER;
$settings = [
    'SIF_ENV'=>'development',
    'SIF_PAYMENT_ACCESS_OTP_ENABLED'=>'1',
    'SIF_PAYMENT_GROUPED_ACCESS_OTP_ENABLED'=>'1',
    'SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_DEV'=>'1',
    'SIF_REDSYS_COURSE_CUTOVER_ENABLED'=>'1',
    'SIF_REDSYS_COURSE_LEGACY_DRAIN_CONFIRMED'=>'1',
    'SIF_AEAT_ENABLED'=>'0',
    'SIF_FISCAL_QR_ENABLED'=>'0',
    'PRISMA_UC130_ENABLED'=>'0',
];
$old=[];
foreach ($settings as $key=>$value) { $old[$key]=getenv($key); putenv($key.'='.$value); }
try {
    $_SERVER=['HTTP_HOST'=>'pay-dev.prisma.cat','HTTPS'=>'on','REQUEST_METHOD'=>'POST'];
    $cfg=['env'=>'development','aeat'=>['send_enabled'=>false],'documents'=>['fiscal_qr_enabled'=>false]];
    // Exact DEV with coherent fence enters the qualified reader, NOT the
    // old SHOW GRANTS reader. Missing credentials fail closed before PDO.
    $refusal($cfg, 'PAY_CHECKOUT_WEB_READER_CONFIG');
    putenv('PRISMA_UC130_ENABLED');
    $refusal($cfg, 'PAY_CHECKOUT_WEB_READER_CONFIG');
    // Keep the correct physical lock authority for UC130. This path
    // deliberately refuses missing reader credentials, no read-only fallback.
    putenv('PRISMA_UC130_ENABLED=1');
    $refusal($cfg, 'Legacy DB DSN not configured');
    putenv('PRISMA_UC130_ENABLED=0');
    // No origin bypass or broad owner/profile elevation.
    $_SERVER['HTTP_HOST']='web-dev.prisma.cat';
    $refusal($cfg, 'PAY_CHECKOUT_WEB_READER_CONTEXT');
    $_SERVER=['HTTP_HOST'=>'pay-dev.prisma.cat','HTTPS'=>'off','REQUEST_METHOD'=>'POST'];
    $refusal($cfg, 'PAY_CHECKOUT_WEB_READER_CONTEXT');
    $_SERVER=['HTTP_HOST'=>'pay-dev.prisma.cat','HTTPS'=>'on','REQUEST_METHOD'=>'POST'];
    $refusal($cfg+['shared_dev_owner'=>'FAC044'], 'PAY_CHECKOUT_WEB_READER_CONTEXT');
    $refusal($cfg+['legacy_db_profile'=>'shared_projection'], 'PAY_CHECKOUT_WEB_READER_CONTEXT');
    putenv('SIF_REDSYS_COURSE_LEGACY_DRAIN_CONFIRMED=0');
    $refusal($cfg, 'Cross-channel fence not qualified; retry original operation');
    putenv('SIF_REDSYS_COURSE_LEGACY_DRAIN_CONFIRMED=1');
    putenv('SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_DEV=0');
    $refusal($cfg, 'Legacy DB DSN not configured');
    putenv('SIF_ENV=preproduction');
    $refusal(['env'=>'preproduction'], 'Legacy DB DSN not configured');
    putenv('SIF_ENV=test');
    $refusal(['env'=>'test'], 'Legacy DB DSN not configured');
    // Both scope and intent share the HMAC/role and status isolation,
    // with the original OTP access proof and UC130 ownership guard intact.
    $source=file_get_contents(dirname(__DIR__).'/src/Http/RecipientScopedCheckoutEndpoint.php');
    $reader=strpos($source,'$legacy = ConnectionFactory::makePayCheckoutWebReader(');
    $hmac=strpos($source,'->authenticate(');
    $role=strpos($source,"if (!in_array('PAYMENT_CHANNEL'");
    $status=strpos($source,"if (".'$action'." === 'status')");
    $proof=strpos($source,'GroupedPaymentAccessOtpService::withCheckoutProof(');
    $owner=strpos($source,'Uc130LegacyCheckoutOwnershipGuard::withLegacyIdpag(');
    $check($reader!==false && $hmac!==false && $role!==false && $status!==false && $proof!==false && $owner!==false
        && $hmac<$role && $role<$status && $status<$reader && $reader<$proof && $proof<$owner, 'Reader must follow authorization and precede existing ownership checks');
    $check(str_contains($source, "return ".'$action'." === 'scope' ? ".'$service'."->preview("), 'Original scope/intent owner not changed');
} finally {
    $_SERVER=$server;
    foreach ($old as $key=>$value) $value===false?putenv($key):putenv($key.'='.$value);
}
echo "UC088 authenticated checkout WEB reader: {$cases} PASS (no DB/network).\n";

