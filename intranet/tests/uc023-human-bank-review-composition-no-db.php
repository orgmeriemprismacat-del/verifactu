<?php
declare(strict_types=1);

// Static-only release-fence audit; not a native execution of HMAC/MySQL/SMTP.
if (PHP_SAPI !== 'cli') exit(2);
$root=dirname(__DIR__,2);
$read=static function (string $path) use ($root): string {
    $full=$root.'/'.$path;
    if (!is_file($full) || is_link($full)) throw new RuntimeException('Missing or unsafe '.$path);
    return (string)file_get_contents($full);
};
$endpoint=$read('intranet/app/ajax/alumnes/uc023HumanBankReview.php');
$journal=$read('intranet/Uc023BankReviewSessionJournal.php');
$page=$read('intranet/alumnes-pagaments.php');
$mount=$read('intranet/public/js/uc023-passar-pagaments-page-mount.js');
$ui=$read('intranet/public/js/uc023-human-bank-review.js');
$target=$read('sif/public/api/payments/human-bank-review.php');
$pre503=strpos($endpoint,'http_response_code(503);');
$firstRequire=strpos($endpoint,"require_once \$root.'/Uc002PaymentAccess.php';");
$target503=strpos($target,'http_response_code(503);');
$targetRequire=strpos($target,"require dirname(__DIR__, 3) . '/src/autoload.php';");
$journalReserve=strpos($endpoint,'Uc023BankReviewSessionJournal::reserve(');
$beforeDispatch=strpos($endpoint,'session_write_close()');
$dispatch=strpos($endpoint,'$dispatchStarted=true;');
$tests=[
 'Intranet review HTTP is 503 predispatch'=>$pre503!==false
     && $firstRequire!==false && $pre503<$firstRequire,
 'SIF review HTTP is 503 predispatch'=>$target503!==false
     && $targetRequire!==false && $target503<$targetRequire,
 'Bank audit is not a generic money writer'=>
     str_contains($endpoint,'PassarPagamentsUc023ConsumerAdapter')
     && !str_contains($endpoint,'issueInvoiceWithPayment')
     && !str_contains($endpoint,'registerPayment('),
 'Current payment ACL plus CSRF plus same origin'=>
     str_contains($endpoint,'Uc002PaymentAccess::open(true)')
     && str_contains($endpoint,'IntranetMutationCsrf::assertValid')
     && str_contains($endpoint,'LegacyInvoiceMutationAuthorization::assertSameOrigin'),
 'No browser UUID_OPERATION or IDPAG admitted'=>
     str_contains($endpoint,"'uuid_operation','idpag','command_id'")
     && str_contains($endpoint,'Uc023WebEnrollmentIdpagReader')
     && str_contains($endpoint,'resolveUc023EnrollmentScope'),
 'Journal is persisted before first HMAC attempt'=>
     $journalReserve!==false && $beforeDispatch!==false && $dispatch!==false
     && $journalReserve<$beforeDispatch && $beforeDispatch<$dispatch,
 'Session replay never issues a new key'=>
     str_contains($journal,'Revisió bancària anterior pendent de conciliació')
     && str_contains($journal,"'DISPATCH_UNCONFIRMED'"),
 'Browser one-shot review and no payment route'=>
     str_contains($ui,"endpoint='/ajax/alumnes/uc023HumanBankReview.php'")
     && str_contains($ui,'locked=true;')
     && !str_contains($ui,'/api/payments/register.php'),
 'Staged UI composition behind main hard 503'=>
     str_contains($mount,'PrismaUc023HumanBankReview')
     && str_contains($page,'http_response_code(503);')
     && str_contains($page,'uc023-human-bank-review.js')
];
foreach ($tests as $label=>$ok) {
    if (!$ok) {fwrite(STDERR,'FAIL '.$label.PHP_EOL);exit(1);}
    echo 'PASS '.$label.PHP_EOL;
}
echo count($tests).'/'.count($tests).' static checks, no payment/HTTP/MySQL acceptance',PHP_EOL;
