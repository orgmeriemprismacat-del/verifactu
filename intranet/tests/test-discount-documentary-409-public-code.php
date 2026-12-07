<?php
declare(strict_types=1);

// Offline contract: no service, database, private storage or user data needed.
require_once dirname(__DIR__) . '/app/IntranetDiscountDocumentFailureDiagnostic.php';
$cases = [
    'UC116_UPSTREAM_CONFLICT_UC116_CASE_RESOLVED' => 'UC116_CASE_RESOLVED',
    'UC116_UPSTREAM_CONFLICT_UC116_DOCUMENT_ABSENT' => 'UC116_DOCUMENT_ABSENT',
    'UC116_UPSTREAM_CONFLICT_UC116_DOCUMENT_INTEGRITY' => 'UC116_DOCUMENT_INTEGRITY',
    'UC116_UPSTREAM_CONFLICT_UC116_DOCUMENT_CONFLICT' => 'UC116_DOCUMENT_CONFLICT',
    'UC020b private evidence bytes cannot be verified.' => 'UC116_DOCUMENT_INTEGRITY',
    'some internal message containing a database or storage path' => 'UC116_DOCUMENT_CONFLICT',
    'UC116_UPSTREAM_CONFLICT_UC116_DOCUMENT_SECRETS' => 'UC116_DOCUMENT_CONFLICT',
];
$assertions=0;
foreach ($cases as $message=>$expected) {
    $actual=IntranetDiscountDocumentFailureDiagnostic::publicCode(new RuntimeException($message,409));
    if($actual!==$expected) {
        throw new RuntimeException('Wrong stable documentary 409 classification.',1);
    }
    ++$assertions;
}
echo 'PASS documentary 409 public taxonomy: ' . $assertions . " cases\n";
