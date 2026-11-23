<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') { http_response_code(404); exit(2); }
require dirname(__DIR__).'/app/IntranetDiscountValidationView.php';
require dirname(__DIR__).'/app/IntranetUsocValidationFailureDiagnostic.php';

$checks=0;
$check=static function(bool $condition,string $description) use (&$checks):void {
    if (!$condition) throw new RuntimeException('FAIL '.$description);
    ++$checks;
};

$html=IntranetDiscountValidationView::render([
    'actor_scope'=>str_repeat('a',64),'layout'=>'original',
    'can_write'=>true,'documentary_read'=>true,'documentary_write'=>true,'novice_read'=>true,
]);
$check(!str_contains($html,'validation-layout-switch')
    && !str_contains($html,'Vista original')
    && !str_contains($html,'Vista alternativa'), 'single visible presentation');
$check(str_contains($html,'data-validation-kind="novices"')
    && str_contains($html,'data-validation-kind="discounts"'), 'both original queues remain');
$check(str_contains($html,'data-layout="original"'), 'canonical layout retained');
$check(str_contains($html,'data-can-write="1"'), 'rendering does not revoke WRITE');

$redirect=file_get_contents(dirname(__DIR__).'/app/pages/alumnes-validar-descomptes-alternatiu.php');
$check(is_string($redirect) && str_contains($redirect,"Location: /alumnes/validar-descomptes/")
    && !str_contains($redirect,'$discountValidationLayout'), 'bookmarked alternative redirects to canonical');
$ajaxMenu=file_get_contents(dirname(__DIR__).'/app/ajax/menu.php');
$check(is_string($ajaxMenu) && !str_contains($ajaxMenu,'Validar descomptes · alternativa'),
    'legacy AJAX menu has no alternative entry');
$homeMenu=file_get_contents(dirname(__DIR__).'/app/IntranetDevHome.php');
$check(is_string($homeMenu) && !str_contains($homeMenu,'sidebar-normal">Validar descomptes · alternativa'),
    'authenticated shared menu has no alternative entry');

$css=file_get_contents(dirname(__DIR__).'/public/css/validar-descomptes-taules.css');
$check(is_string($css)
    && str_contains($css,'#validar-descomptes table.table { font-size:.98rem;')
    && str_contains($css,'.validation-document-header')
    && str_contains($css,'.validation-document-toolbar'), 'readable table and PrisMa document modal styles');

$js=file_get_contents(dirname(__DIR__).'/public/js/validar-descomptes-taules.js');
$check(is_string($js)
    && !str_contains($js,'Justificant obert al visor. Revisa’l abans de prémer ENVIA.')
    && str_contains($js,"show(row.status, '');"),
    'successful documentary viewer does not repeat message under ENVIA');
$check(str_contains($js,'Conservem el mateix reintent')
    && !str_contains($js,'No tens permís per completar aquesta acció.'),
    '403 message no longer incorrectly concludes the user lacks edit role');

$reason=[IntranetUsocValidationFailureDiagnostic::class,'reason'];
foreach([
    ['INTRA_DISCOUNTS_ROUTE_PERMISSION_DENIED',403,'APARTATS_PERMISSION_DENIED'],
    ['Token de sessio no valid',403,'USOC_CSRF_INVALID'],
    ['INTRA_DISCOUNTS_SESSION_REQUIRED',401,'SESSION_UNVERIFIED'],
    ['UC019_UPSTREAM_HTTP_403',403,'USOC_UPSTREAM_HTTP_403'],
    ['UC019_UPSTREAM_HTTP_409',409,'USOC_UPSTREAM_HTTP_409'],
    ['SECRET_USER_TOKEN',403,'AUTHORIZATION_UNCLASSIFIED'],
] as [$message,$code,$expected]) {
    $check($reason(new RuntimeException($message,$code))===$expected,
        'fixed private diagnostic code '.$expected);
}
// Only exact known PAY error messages may become fixed-category private diagnostics.
foreach ([
    ['UC-019 secretary validation is not enabled', 'USOC_UPSTREAM_503_FEATURE_DISABLED'],
    ['UC-019 secretary databases are not the DEV pair', 'USOC_UPSTREAM_503_DATABASE_TARGET_MISMATCH'],
    ['Intranet discount authorization is unavailable.', 'USOC_UPSTREAM_503_INTRA_ACL_UNAVAILABLE'],
    ['Intranet discount authorization lookup failed.', 'USOC_UPSTREAM_503_INTRA_ACL_QUERY_FAILED'],
    ['Intranet discount policy lookup failed.', 'USOC_UPSTREAM_503_INTRA_ACL_QUERY_FAILED'],
    ['Intranet discount policy lookup inconsistent.', 'USOC_UPSTREAM_503_INTRA_ACL_QUERY_INCONSISTENT'],
    ['Intranet database identity unreadable.', 'USOC_UPSTREAM_503_INTRA_DATABASE_UNAVAILABLE'],
    ['WEB enrollment engine preflight is unavailable', 'USOC_UPSTREAM_503_WEB_ENGINE_UNAVAILABLE'],
    ['USOC authoritative offer source is unavailable', 'USOC_UPSTREAM_503_OFFER_SOURCE_UNAVAILABLE'],
    ['password=private; id_insc=9999', 'USOC_UPSTREAM_HTTP_503_UNCLASSIFIED'],
    [null, 'USOC_UPSTREAM_HTTP_503_UNCLASSIFIED'],
    [['error' => 'secret'], 'USOC_UPSTREAM_HTTP_503_UNCLASSIFIED'],
] as [$remote, $expected]) {
    $check($reason(new RuntimeException('UC019_UPSTREAM_HTTP_503', 503), $remote) === $expected,
        'safe upstream 503 classification '.$expected);
}
// INTRA reports HTTP 503 to the browser for an upstream HTTP 500.
foreach ([
    [500, 'UC-019 WEB writer DSN not configured', 'USOC_UPSTREAM_500_WEB_WRITER_DSN_MISSING'],
    [500, 'Legacy DB DSN not configured', 'USOC_UPSTREAM_500_WEB_READER_DSN_MISSING'],
    [500, 'SQLSTATE secret connection details', 'USOC_UPSTREAM_HTTP_500_UNCLASSIFIED'],
    [500, null, 'USOC_UPSTREAM_HTTP_500_UNCLASSIFIED'],
    [503, 'UC-019 WEB writer DSN not configured', 'USOC_UPSTREAM_HTTP_503_UNCLASSIFIED'],
    [502, null, 'USOC_UPSTREAM_HTTP_502'],
    [504, null, 'USOC_UPSTREAM_HTTP_504'],
    [0, null, 'USOC_UPSTREAM_HTTP_OTHER'],
] as [$upstreamHttp, $upstreamError, $expected]) {
    $check($reason(new RuntimeException('UC019_UPSTREAM_HTTP_503', 503), $upstreamError, $upstreamHttp)
        === $expected, 'upstream actual HTTP status is preserved safely: '.$expected);
}

$check($reason(new RuntimeException('UC019_UPSTREAM_HTTP_409', 409), 'UC-019 secretary validation is not enabled')
    === 'USOC_UPSTREAM_HTTP_409', 'other upstream status is not reclassified');
$check($reason(new RuntimeException('UC019_UPSTREAM_HTTP_503', 503), str_repeat('A', 513))
    === 'USOC_UPSTREAM_HTTP_503_UNCLASSIFIED', 'oversized upstream message never logged');

$controller=file_get_contents(dirname(__DIR__).'/app/ajax/alumnes/sendMsgValidatCurosDescomptes.php');
$check(is_string($controller)
    && str_contains($controller,'IntranetUsocValidationFailureDiagnostic::report(')
    && str_contains($controller,'$usocDiagnosticPhase = \'SECTION_ACL\';')
    && str_contains($controller,'$usocDiagnosticPhase = \'CSRF\';')
    && str_contains($controller,'UC019_UPSTREAM_HTTP_')
    && str_contains($controller,'$requestId')
    && str_contains($controller, '$usocDiagnosticUpstreamHttp = $upstreamStatus;')
    && str_contains($controller, '$upstreamStatus >= 500 && $upstreamStatus <= 599')
    && str_contains($controller, '$usocDiagnosticUpstreamError, $usocDiagnosticUpstreamHttp'),
    'USOC preserves retry identity and passes only the private error to its classifier');

echo 'INTRA discounts single view + USOC diagnostics: '.$checks." PASS / 0 FAIL (offline).\n";
