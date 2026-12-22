<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/FinalDebtClaimEndpoint.php';
header('Cache-Control: private, no-store, max-age=0');
header('Referrer-Policy: same-origin');
$user=$intranet=null;$editable=false;$token='';
try {
    FinalDebtClaimEndpoint::assertRuntime();
    [$user,$intranet]=LegacyInvoiceReadContext::open(FinalDebtClaimEndpoint::PAGE);
    try {
        LegacyInvoiceMutationAuthorization::assertCanEdit($user,$intranet,FinalDebtClaimEndpoint::PAGE);
        $token=IntranetMutationCsrf::token(ClaimLegacyMutationGuard::CSRF_SCOPE);
        $editable=true;
    } catch(RuntimeException $ignored) {}
} catch(Throwable $e) {
    $code=(int)$e->getCode(); http_response_code(in_array($code,[401,403,503],true)?$code:503);
    echo 'No es pot obrir la reclamació final amb aquesta sessió o configuració.'; return;
} finally { LegacyInvoiceReadContext::persist($user,$intranet); }
require dirname(__DIR__,2).'/templates/facturacio/reclamacio-final.php';
