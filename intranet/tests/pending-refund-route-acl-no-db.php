<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/IntranetPaymentLinkAuthorization.php';
require dirname(__DIR__).'/app/PendingRefundRoute.php';

// Both URLs are aliases for one catalog row. Missing/duplicate/unknown fail closed.
foreach ([PendingRefundRoute::LEGACY, PendingRefundRoute::FACTURACIO] as $route) {
    if (PendingRefundRoute::unique([$route]) !== $route) throw new RuntimeException('FAC044 route mismatch');
}
foreach ([[], [PendingRefundRoute::LEGACY, PendingRefundRoute::FACTURACIO],
    [PendingRefundRoute::LEGACY, PendingRefundRoute::LEGACY], ['/other/']] as $routes) {
    try { PendingRefundRoute::unique($routes); throw new LogicException('Ambiguous FAC044 allowed'); }
    catch (RuntimeException $error) { if ($error->getCode() !== 403) throw $error; }
}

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
if (!str_contains($normalized,'$route = $acl->pendingRefundRoute();')
    || !str_contains($normalized,"assertUsernameRoute(\$actor,\$route,'READ')")
    || !str_contains($normalized,"assertUsernameRoute(\$actor,\$route,'WRITE')")) {
    throw new RuntimeException('Normalized ACL missing a permission');
}
// Creation/review isn't an effective return. Keep both route permissions
// and direct gate; do not make a second UC028 role list decide who can open.
$page=file_get_contents(dirname(__DIR__).'/app/pages/gestio-devolucions.php');
$worker=file_get_contents(dirname(__DIR__).'/scripts/sync-pending-refund-intake.php');
$consumer=file_get_contents(dirname(__DIR__).'/app/PendingRefundAutomaticIntake.php');
if (preg_match('/list_direct_requests|preview_direct_request|create_direct_request|data-direct/',$page)
    || !str_contains($worker,"getenv('INTRA_PENDING_REFUNDS_DIRECT_INTAKE_DEV')!=='1'")
    || !str_contains($worker,'PendingRefundInbox::writable($actor,$roles)')
    || !str_contains($worker,"array_merge(\$roles,['FAC044_READ','FAC044_WRITE'])")
    || !str_contains($consumer,"'review_token'")) {
    throw new RuntimeException('FAC044 automatic intake must use the existing route ACL');
}
$api=file_get_contents(dirname(__DIR__,2).'/sif/public/api/payments/pending-refunds.php');
$direct=explode('} elseif ($transferRecovery)',explode('} elseif ($direct) {',$api,2)[1],2)[0];
if (str_contains($direct,'write_roles') || str_contains($direct,'RECONCILE_DEV')
    || !str_contains($direct,'DIRECT_INTAKE_DEV') || !str_contains($direct,'previewDirectRequest')
    || !str_contains($direct,'listDirectRequests') || !str_contains($direct,'review_token')
    || !str_contains($api,"!in_array('FAC044_READ',\$identity['roles'],true)")
    || !str_contains($api,"getenv('SIF_PENDING_REFUNDS_WRITE_DEV')!=='1'")) {
    throw new RuntimeException('FAC044 direct route authorization/regression');
}
// CUR010 handoff is an authenticated owner-to-owner path, not a browser action.
if (!str_contains($source,'function reconcileCourseCancellationChild')
    || !str_contains($source,'!self::writable($actor,$roles)')
    || str_contains($page,'reconcile_course_cancellation_child')
    || !str_contains($api,"'reconcile_course_cancellation_child'")
    || !str_contains($api,'->reconcileCourseCancellationChild(')
    || substr_count($api,'!$courseCancellation &&')!==2) {
    throw new RuntimeException('CUR010 owner boundary or transaction ownership broken');
}
echo "PASS FAC044 route ACL policy (no DB)\n";
