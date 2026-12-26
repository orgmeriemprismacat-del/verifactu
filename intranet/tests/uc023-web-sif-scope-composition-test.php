<?php
declare(strict_types=1);

// Static release-fence checks only. Does not execute SIF, WEB, HMAC or MySQL.
if (PHP_SAPI !== 'cli') exit(2);
$root=dirname(__DIR__,2);
$read=static function(string $path) use ($root): string {
    $full=$root.'/'.$path;
    if (!is_file($full) || is_link($full)) throw new RuntimeException('Missing/unsafe '.$path);
    return (string)file_get_contents($full);
};
$web=$read('intranet/Uc023WebEnrollmentIdpagReader.php');
$sif=$read('sif/src/Service/Uc023CommercialScopeReadModel.php');
$pay=$read('sif/public/api/payments/uc023-frozen-scope.php');
$intra=$read('intranet/app/ajax/alumnes/uc023ScopePreview.php');
$client=$read('intranet/SifInternalApiClient.php');
$page=$read('intranet/alumnes-pagaments.php');
$js=$read('intranet/public/js/uc023-scope-preview.js');
$workspace=$read('intranet/public/js/alumnes-pagaments.js');
$tests=[
    'WEB bridge uses one prepared IDPAG SELECT'=>
        str_contains($web,'SELECT ID, IDPAG FROM inscripcions WHERE ID = ? LIMIT 2')
        && !str_contains($web,'UPDATE inscripcions'),
    'SIF resolves exact immutable event uniquely'=>
        str_contains($sif,'UC023 enrollment has no unique frozen payment operation')
        && str_contains($sif,'CourseCommercialReceiptScope')
        && str_contains($sif,'requires_locked_revalidation'),
    'SIF HTTP boundary is hard 503'=>
        strpos($pay,'http_response_code(503);')!==false
        && strpos($pay,'http_response_code(503);') <
           strpos($pay,"require dirname(__DIR__, 3) . '/src/autoload.php';"),
    'Intranet HTTP boundary is hard 503'=>
        strpos($intra,'http_response_code(503);')!==false
        && strpos($intra,'http_response_code(503);') <
           strpos($intra, 'require_once $root . ' . "'/Uc002PaymentAccess.php';"),
    'Intranet recomputes current edit ACL/CSRF before WEB/HMAC'=>
        str_contains($intra,'Uc002PaymentAccess::open(true)')
        && str_contains($intra,'IntranetMutationCsrf::assertValid')
        && str_contains($intra,'LegacyInvoiceMutationAuthorization::assertSameOrigin()'),
    'SIF signed path dedicated to inspection not payment'=>
        str_contains($client,'resolveUc023EnrollmentScope')
        && str_contains($client,"'action'=>'RESOLVE_ENROLLMENT'"),
    'SIF workspace forwards enrollment candidates ONLY on full read'=>
        str_contains($workspace,"readIntegrity && flowVariant === 'CURS'")
        && str_contains($workspace,"new window.CustomEvent('prisma:uc023-sif-enrollments'"),
    'Preview browser never invokes money dispatch'=>
        str_contains($js,'payment_authorized !== false')
        && !str_contains($js,'registerPayment(')
        && !str_contains($js,'issueInvoice(')
        && str_contains($js,"credentials:'same-origin'"),
    'Staged page retains unconditional release 503'=>
        strpos($page,'http_response_code(503);')!==false
        && strpos($page,'http_response_code(503);') <
           strpos($page,"require_once __DIR__ . '/Uc002PaymentAccess.php';"),
];
foreach ($tests as $label=>$pass) {
    if (!$pass) {fwrite(STDERR,'FAIL '.$label.PHP_EOL);exit(1);}
    echo 'PASS '.$label.PHP_EOL;
}
echo count($tests).'/'.count($tests).' static checks, NO DB/HTTP/SMTP or fiscal GO'.PHP_EOL;
