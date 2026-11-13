<?php
declare(strict_types=1);

/**
 * Comprovacio offline de la ruta historica de Validar descomptes a INTRA DEV.
 * Sense connexions a BD, permisos nous, peticions HTTP o accions economiques.
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(2); }
$root = dirname(__DIR__);
$problems = [];
$checks = 0;
$check = static function (bool $ok, string $name) use (&$checks, &$problems): void {
    ++$checks;
    if (!$ok) $problems[] = $name;
};
$read = static function (string $path) use ($root): string {
    $absolute = $root . '/' . $path;
    if (!is_file($absolute) || is_link($absolute)) {
        throw new RuntimeException('MISSING_OR_SYMLINK: ' . $path);
    }
    $data = file_get_contents($absolute);
    if (!is_string($data)) throw new RuntimeException('UNREADABLE: ' . $path);
    return $data;
};
try {
    $rewrite = $read('public/.htaccess');
    $menu = $read('app/ajax/menu.php');
    $home = $read('app/IntranetDevHome.php');
    $portal = $read('app/IntranetDevAccess.php');
    $gateway = $read('public/alumnes-validar-descomptes.php');
    $page = $read('app/pages/alumnes-validar-descomptes.php');
    $sectionAccess = $read('app/IntranetDiscountSectionAccess.php');
    $uc116Metadata = $read('app/UC116DiscountSummaryAccess.php');
    $uc116History = $read('app/pages/alumnes-descomptes-historics.php');
    $uc116Post = $read('app/ajax/alumnes/uc116ResumDescompte.php');
    $novicePost = $read('app/ajax/alumnes/sendMsgValidatProfessorNovell.php');
    $uc019Post = $read('app/ajax/alumnes/sendMsgValidatCurosDescomptes.php');
    $uc116EvidencePost = $read('app/ajax/uc116-justificants.php');
    $uc019Js = $read('public/js/uc019-secretaria.js');
    $env = $read('app/IntranetRuntimeEnvironment.php');
    $sensitive = $read('app/pages/validar-descomptes-sensibles.php');
    $uc116 = $read('app/pages/uc116-justificants.php');
    $uc019 = $read('app/UC019SecretaryAccess.php');
    $uc116Gate = $read('app/UC116SecretaryAccess.php');
    $uc020bGate = $read('app/UC020bSecretaryEvidenceGate.php');
    $grantOwner = $read('app/UC020bGrantOwnerAccess.php');
    $grantPage = $read('app/pages/administrar-descomptes-sensibles.php');
    $evidencePost = $read('app/ajax/alumnes/manageSensitiveDiscountEvidence.php');
    $grantPost = $read('app/ajax/alumnes/manageSensitiveDiscountGrants.php');
    $queuePost = $read('app/ajax/alumnes/discountValidationQueue.php');
    $historyPage = $read('app/pages/dades-historic-validacio-descomptes.php');
    $tableView = $read('app/IntranetDiscountValidationView.php');
    $tableScript = $read('public/js/validar-descomptes-taules.js');
    $availability = $read('app/DiscountValidationAvailability.php');

    $url = '/alumnes/validar-descomptes/';
    $check(str_contains($rewrite, 'RewriteRule ^alumnes/validar-descomptes/?$ alumnes-validar-descomptes.php [END,QSA]'), 'REWRITE_MISSING');
    $check(str_contains($menu, "'/alumnes/validar-descomptes/' => '/alumnes/validar-descomptes/'"), 'AJAX_MENU_UNLINKED');
    $check(str_contains($home, "if (\$a['URL'] === '/alumnes/validar-descomptes/') return '/alumnes/validar-descomptes/';"), 'HOME_MENU_UNLINKED');
    $check(str_contains($menu, "\$entry['url'] === '/alumnes/validar-descomptes/'")
        && str_contains($menu, "? 'fact_check'"), 'AJAX_ICON_NOT_FIXED');
    $check(str_contains($home, "rtrim(\$route, '/') === '/alumnes/validar-descomptes'")
        && str_contains($home, '>fact_check</i>'), 'HOME_ICON_NOT_FIXED');
    $check(str_contains($gateway, "IntranetPublicBoundary::enforce(__FILE__)"), 'PUBLIC_BOUNDARY_MISSING');
    $check(str_contains($gateway, "/app/pages/alumnes-validar-descomptes.php"), 'GATEWAY_PRIVATE_TARGET_MISSING');
    $check(str_contains($page, "require dirname(__DIR__) . '/inc/comprovarSessio.php'"), 'SESSION_RECHECK_MISSING');
    $check(str_contains($page, "IntranetDiscountSectionAccess::actor((bool) (\$configOk ?? false), 'READ')"), 'SECTION_RBAC_MISSING');
    $check(str_contains($sectionAccess, "'SELECT ROLS_VISUALITZAR, ROLS_EDITAR FROM apartats WHERE BINARY URL = BINARY ? LIMIT 2'"), 'APARTATS_ONLY_POLICY_MISSING');
    $check(str_contains($sectionAccess, "'WRITE' && !\$allowed(\$writeAcl)"), 'APARTATS_WRITE_PERMISSION_MISSING');
    $check(str_contains($sectionAccess, "!\$allowed(\$readAcl)"), 'APARTATS_READ_PERMISSION_MISSING');
    $check(!str_contains($sectionAccess, 'IntranetRbacAuthorization')
        && !str_contains($sectionAccess, 'LegacyInvoiceReadAuthorization'), 'EXTRA_RBAC_SOURCE_PRESENT');
    $check(str_contains($uc116Metadata, 'IntranetDiscountHistoryAccess::actor($sessionRechecked)'), 'UC116_HISTORY_READ_NO_APARTATS');
    $check(!str_contains($uc116Metadata, 'SECRETARIA\', \'GESTIO\', \'FACTURACIO'), 'UC116_HARDCODED_ROLE_REMAINS');
    $check(str_contains($uc019, "IntranetDiscountSectionAccess::actor(\$configOk, \$permission)"), 'UC019_ROLE_REQUIRES_APARTATS');
    $check(str_contains($uc116Gate, "IntranetDiscountSectionAccess::actor(\$sessionVerified,\$permission)"), 'UC116_ROLE_REQUIRES_APARTATS');
    $check(str_contains($uc020bGate, "IntranetDiscountSectionAccess::actor(\$configOk,\$permission)"), 'UC020B_ROLE_REQUIRES_APARTATS');
    $check(str_contains($uc116History, 'Location: /dades/historic/validacio-descomptes/'), 'UC116_HISTORIC_COMPATIBILITY_ROUTE_MISSING');
    $check(str_contains($uc116Post, "'/dades/historic/validacio-descomptes/'")
        && str_contains($uc116Post, "'/alumnes/mostrar-alumne/'"), 'UC116_POST_PERMISSION_ROUTES_MISSING');
    $check(str_contains($novicePost, "IntranetDiscountSectionAccess::actor(")
        && !str_contains($novicePost, "LegacyInvoiceReadContext::open("), 'UC111_STILL_USES_LEGACY_SESSION_ROLES');
    $check(str_contains($uc019Post, "['list', 'preview'], true) ? 'READ' : 'WRITE'"), 'UC019_READ_WRITE_NOT_SPLIT');
    $check(str_contains($uc116EvidencePost, "\$action==='resolve'?'WRITE':'READ'"), 'UC116_READ_WRITE_NOT_SPLIT');
    $check(str_contains($uc019Js, "const canWrite = document.body.getAttribute('data-uc019-can-write') === '1'"), 'UC019_UI_PERMISSION_HINT_MISSING');
    $check(str_contains($portal, 'data-uc019-can-write=')
        && str_contains($page, 'renderDiscountPortal($shell'), 'UC019_UI_PERMISSION_MARKER_MISSING');
    $check(str_contains($page, 'IntranetDiscountValidationView::render($page)')
        && str_contains($tableView, 'data-role="empty"') && str_contains($tableScript, 'readQueue('), 'PENDING_TABLE_READ_STATE_MISSING');
    $check(!str_contains($page, 'No authorized discount view is available.'), 'OLD_GENERIC_403_REMAINS');
    $check(str_contains($queuePost, 'DiscountValidationAvailability::fromEnvironment($canWrite)')
        && str_contains($availability, "[UC019SecretaryAccess::class, 'assertEnabled']"), 'USOC_QUEUE_GUARD_MISSING');
    $check(str_contains($historyPage, 'IntranetDiscountHistoryAccess::actor(')
        && !str_contains($page, 'uc116-historic-list'), 'RELOCATED_HISTORIC_READ_GUARD_MISSING');
    $check(str_contains($page, 'DiscountValidationAvailability::fromEnvironment($canWrite)')
        && str_contains($availability, "[UC116SecretaryAccess::class, 'assertEnabled']"), 'UC116_REVIEW_GUARD_MISSING');
    $check(str_contains($availability, "[UC020bSecretaryEvidenceGate::class, 'assertEnabled']"), 'UC020B_REVIEW_GUARD_MISSING');
    $check(str_contains($tableScript, '/ajax/alumnes/manageSensitiveDiscountEvidence.php'), 'UC020B_ROW_ACTION_MISSING');
    $check(str_contains($tableScript, '/ajax/uc116-justificants.php'), 'UC116_ROW_BINDING_MISSING');
    $check(str_contains($evidencePost, 'UC020bGrantOwnerAccess::actor('), 'OWNER_CAPABILITY_AUTH_MISSING');
    $check(str_contains($tableScript, 'grant-current-case') && str_contains($grantPost, 'IntranetDiscountSectionAccess::actor('), 'EXPLICIT_OWNER_CASE_ACTION_MISSING');
    $check(str_contains($grantPage, 'UC020bGrantOwnerAccess::actor('), 'GRANT_PAGE_OWNER_GUARD_MISSING');
    $check(str_contains($grantPost, 'UC020bGrantOwnerAccess::actor('), 'GRANT_POST_OWNER_GUARD_MISSING');
    $check(str_contains($evidencePost, "'/app/SifInternalDiscountEvidenceClient.php'"), 'EVIDENCE_CLIENT_NOT_CANONICAL');
    $check(!str_contains($page, '/js/alumnes-validar-descomptes.js'), 'LEGACY_MUTATING_JS_REACTIVATED');
    $check(str_contains($sensitive, 'UC020bSecretaryEvidenceGate::assertEnabled()'), 'SENSITIVE_PAGE_GUARD_MISSING');
    $check(str_contains($uc116, 'UC116SecretaryAccess::assertEnabled()'), 'UC116_PAGE_GUARD_MISSING');
    $check(str_contains($uc116, 'sense exigir una nova acceptació'), 'OLD_REACCEPTANCE_TEXT');
    foreach ([
        'SIF_INTERNAL_API_KEY_ID', 'SIF_INTERNAL_API_SECRET',
        'SIF_UC019_SECRETARIA_DEV_ENABLED', 'SIF_USOC_MANAGE_ROLES',
        'SIF_UC116_SECRETARY_DEV_ENABLED', 'SIF_UC116_SECRETARY_ROLES',
        'SIF_UC020B_SECRETARIA_DEV_ENABLED',
        'SIF_UC020B_SECRETARIA_ACTION_ROLES_JSON',
        'SIF_UC020B_SECRETARIA_PROJECTION_DEV_ENABLED',
        'SIF_UC020B_GRANT_ADMIN_WEB_DEV_ENABLED',
    ] as $key) {
        $check(str_contains($env, "'$key'"), 'PRIVATE_ENV_KEY_MISSING:' . $key);
    }
    $check(str_contains($uc019, "getenv('SIF_ENV') !== 'development'"), 'USOC_NOT_DEV_ONLY');
    $check(str_contains($uc116Gate, "getenv('SIF_ENV')!=='development'"), 'UC116_NOT_DEV_ONLY');
    $check(str_contains($uc020bGate, "getenv('SIF_ENV') !== 'development'"), 'UC020B_NOT_DEV_ONLY');
    foreach (['UC019' => $uc019, 'UC116' => $uc116Gate, 'UC020B' => $uc020bGate,
        'OWNER_GATE' => $grantOwner] as $name => $source) {
        $check(str_contains($source, 'IntranetRuntimeEnvironment::load();'),
            'PRIVATE_CONFIG_NOT_LOADED_BEFORE_GATE:' . $name);
    }

    require_once $root . '/app/IntranetPublicBoundary.php';
    $file = $root . '/public/alumnes-validar-descomptes.php';
    $base = [
        'DOCUMENT_ROOT' => $root . '/public',
        'SCRIPT_FILENAME' => $file,
        'HTTP_HOST' => 'intranet-dev.prisma.cat',
        'REQUEST_URI' => $url,
        'HTTPS' => 'on',
        'SERVER_PORT' => '443',
    ];
    $check(IntranetPublicBoundary::inspect($base, $file) === null, 'ALIAS_BOUNDARY_DENIED');
    $check(IntranetPublicBoundary::inspect(array_replace($base, [
        'REQUEST_URI' => '/alumnes/validar-descomptes'
    ]), $file) === null, 'ALIAS_WITHOUT_TRAILING_SLASH_DENIED');
    $check(IntranetPublicBoundary::inspect(array_replace($base, [
        'REQUEST_URI' => '/alumnes/validar-descomptes/altres'
    ]), $file) === 'PATH_ONLY', 'UNKNOWN_SUBROUTE_ALLOWED');
    $check(IntranetPublicBoundary::inspect(array_replace($base, [
        'HTTP_HOST' => 'intranet-pre.prisma.cat'
    ]), $file) === 'HOST_ONLY', 'OTHER_HOST_ALLOWED');
    $check(IntranetPublicBoundary::inspect(array_replace($base, [
        'DOCUMENT_ROOT' => $root
    ]), $file) === 'PRIVATE_DOCUMENT_ROOT', 'PRIVATE_ROOT_ALLOWED');
    $check(IntranetPublicBoundary::inspect(array_replace($base, [
        'HTTPS' => 'off', 'SERVER_PORT' => '80'
    ]), $file) === 'HTTPS_REQUIRED', 'INSECURE_REQUEST_ALLOWED');
    $alternateGateway = $read('public/alumnes-validar-descomptes-alternatiu.php');
    $alternatePage = $read('app/pages/alumnes-validar-descomptes-alternatiu.php');
    $check(str_contains($rewrite,
        'RewriteRule ^alumnes/validar-descomptes-alternatiu/?$ alumnes-validar-descomptes-alternatiu.php [END,QSA]'),
        'ALTERNATE_REWRITE_MISSING');
    $check(str_contains($alternateGateway, 'IntranetPublicBoundary::enforce(__FILE__)')
        && str_contains($alternateGateway, '/app/pages/alumnes-validar-descomptes-alternatiu.php'),
        'ALTERNATE_BOUNDARY_OR_PRIVATE_TARGET_MISSING');
    $check(str_contains($alternatePage, "$" . "discountValidationLayout = 'alternative'")
        && str_contains($alternatePage, "require __DIR__ . '/alumnes-validar-descomptes.php'"),
        'ALTERNATE_MUST_REUSE_CANONICAL_AUTHORIZED_PAGE');
    $alternateFile = $root . '/public/alumnes-validar-descomptes-alternatiu.php';
    $alternateBase = array_replace($base, ['SCRIPT_FILENAME'=>$alternateFile,
        'REQUEST_URI'=>'/alumnes/validar-descomptes-alternatiu/']);
    $check(IntranetPublicBoundary::inspect($alternateBase, $alternateFile) === null,
        'ALTERNATE_ALIAS_BOUNDARY_DENIED');
    $check(IntranetPublicBoundary::inspect(array_replace($alternateBase,
        ['REQUEST_URI'=>'/alumnes/validar-descomptes-alternatiu']), $alternateFile) === null,
        'ALTERNATE_ALIAS_WITHOUT_TRAILING_SLASH_DENIED');
    $check(IntranetPublicBoundary::inspect(array_replace($alternateBase,
        ['REQUEST_URI'=>'/alumnes-validar-descomptes-alternatiu.php']), $alternateFile) === null,
        'ALTERNATE_FIXED_GATEWAY_DENIED');
    $check(IntranetPublicBoundary::inspect(array_replace($alternateBase,
        ['REQUEST_URI'=>'/alumnes/validar-descomptes-alternatiu/other']), $alternateFile) === 'PATH_ONLY',
        'ALTERNATE_UNKNOWN_SUBROUTE_ALLOWED');
    $check(IntranetPublicBoundary::inspect(array_replace($alternateBase,
        ['HTTP_HOST'=>'intranet-pre.prisma.cat']), $alternateFile) === 'HOST_ONLY',
        'ALTERNATE_OTHER_HOST_ALLOWED');
    $check(IntranetPublicBoundary::inspect(array_replace($alternateBase,
        ['DOCUMENT_ROOT'=>$root]), $alternateFile) === 'PRIVATE_DOCUMENT_ROOT',
        'ALTERNATE_PRIVATE_ROOT_ALLOWED');
    $check(IntranetPublicBoundary::inspect(array_replace($alternateBase,
        ['HTTPS'=>'off','SERVER_PORT'=>'80']), $alternateFile) === 'HTTPS_REQUIRED',
        'ALTERNATE_INSECURE_REQUEST_ALLOWED');
    $check(IntranetPublicBoundary::inspect($alternateBase, $file) === 'SCRIPT_MISMATCH',
        'ALTERNATE_ALIAS_DOES_NOT_BYPASS_SCRIPT_IDENTITY');
} catch (Throwable $error) {
    $problems[] = 'EXCEPTION: ' . $error->getMessage();
}
echo json_encode([
    'audit' => 'INTRA_DEV_DISCOUNT_ENTRY_BOUNDARY',
    'status' => $problems === [] ? 'OFFLINE_PASS_HOST_E2E_PENDING' : 'NO_GO',
    'checks' => $checks,
    'errors' => $problems,
    'host_verified' => false,
    'flags_changed' => false,
], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), "\n";
exit($problems === [] ? 0 : 2);

