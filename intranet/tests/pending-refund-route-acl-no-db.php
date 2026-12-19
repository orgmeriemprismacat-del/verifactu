<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/IntranetPaymentLinkAuthorization.php';

// Arbitrary numeric IDs for the fixture; never a department-to-ID assignment.
foreach ([
    [['19'],'19','19',true],
    [['19'],'19','20',false],
    [['20'],'19','20',false],
    [['19','20'],'19','20',true],
    [[], '19','19',false],
    [['GESTIO','SECRETARIA'],'19','20',false],
    [['19'],'','19',false],
    [['19'],'19','',false],
    [['19'],'119','19',false],
    [['19'],'19','119',false],
] as [$roles,$read,$write,$expected]) {
    if (IntranetPaymentLinkAuthorization::canWrite($roles,$read,$write)!==$expected) {
        throw new RuntimeException('FAC044 route ACL mismatch');
    }
}
// Check the normalized branch really requests both permissions, without
// falling back to legacy or granting access from a role label. MySQL/lab
// integration with current catalog and revocation remains a separate test.
$source=file_get_contents(dirname(__DIR__).'/app/PendingRefundInbox.php');
$normalized=explode('$db = new ConnexioIntranet()',explode('if (getenv(\'INTRA_RBAC_NORMALIZED_READ_WRITE_ENABLED\'))',$source,2)[1],2)[0];
if (!str_contains($normalized,"assertUsernameRoute(\$actor,self::PAGE,'READ')")
    || !str_contains($normalized,"assertUsernameRoute(\$actor,self::PAGE,'WRITE')")) {
    throw new RuntimeException('Normalized ACL missing a permission');
}
echo "PASS FAC044 route ACL policy (no DB)\n";
