'use strict';
const {sourcePath} = require('./support/source-tree.cjs');
// UC106 contract-only regression. Run: node web/tests/uc106_verified_binding_contract_test.cjs
// Static source checks; actual PHP/MySQL and Moodle authorization require other tests.
const fs = require('node:fs');
const path = require('node:path');
const assert = require('node:assert/strict');
const root = path.resolve(__dirname, '../..');
const read = p => fs.readFileSync(sourcePath(path.join(root,p)),'utf8');
const a=read('web/inc/Uc106VerifiedCampusAccess.php');
const session=read('intranet-alumne/inc/CampusPaymentSession.php');
const courseShell=read('intranet-alumne/inc/Uc106StudentShellAuth.php');
const shellModeTest=read('intranet-alumne/tests/uc106_student_shell_mode_test.php');
const sessionBoundaryTest=read('intranet-alumne/tests/uc106_campus_session_boundary_test.php');
const cssAssetsContract=read('intranet-alumne/tests/uc106_css_assets_contract_test.cjs');
const canonicalGeneralCss=read('intranet-alumne/css/general.css');
const canonicalVariablesCss=read('intranet-alumne/css/variables.css');
const page=read('intranet-alumne/pagaments-cursos.php');
const pay=read('intranet-alumne/ajax/cursos/obtenirUrlPagament.php');
const confirm=read('intranet-alumne/ajax/cursos/obtenirUrlConfirmacio.php');
const sql=read('web/database/migrations/2026_10_17_uc106_verified_campus_binding.sql');
const diagnostic=read('web/database/diagnostics/UC106_VERIFIED_BINDING_PREFLIGHT_READ_ONLY.sql');
const manifest=JSON.parse(read('intranet-alumne/config/uc106-channel-module.json'));
const portalFixture=read('intranet-alumne/tests/course_payment_runtime_test.php');
const legacyLayout=read('intranet-alumne/meus-cursos.php');
const layoutTest=read('intranet-alumne/tests/course_payment_canonical_layout_test.py');
const preflight=read('intranet-alumne/scripts/uc106-runtime-preflight.php');
const preflightTest=read('intranet-alumne/tests/uc106_runtime_preflight_test.php');
const pathTest=read('intranet-alumne/tests/uc106_runtime_layout_test.php');
const scriptGateTest=read('intranet-alumne/tests/uc106_confirmation_script_gate_test.php');
let pass=0;
function ok(value,label){assert.ok(value,label);++pass;}
const existing=read('web/inc/ExistingCoursePaymentAccess.php');
ok(a.includes('return ExistingCoursePaymentAccess::courses($db, self::username($principal))'),
    'courses use existing original WEB.USUARI reader');
ok(a.includes('return ExistingCoursePaymentAccess::link('),
    'token issuer delegates to existing original-owner guard');
ok(existing.includes("WHERE i.IDPAG = ? AND i.USUARI = ?"),
    'course token SQL binds IDPAG and WEB.USUARI');
ok(existing.includes("self::ownerMatches($row['USUARI'] ?? null, $username)"),
    'SQL matches are checked literally in PHP');
ok(a.includes('WHERE i.ID = ? AND i.USUARI = ?'),
    'UC107 confirmation requires same existing enrollment and WEB owner');
ok(a.includes('NOT EXISTS (SELECT 1 FROM inscripcions other'),
    'UC107 still denies IDPAG shared with inactive sibling');
ok(a.includes("bind_param('ss', $id, $username)")
   && !a.includes("bind_param('d',"),
    'UC107 confirmation uses two bound strings, not float coercion');
ok(a.includes('FOR UPDATE'), 'V2 confirmation optionally locks original WEB row');
ok(a.includes('(string) $owner !== $username'),
    'V2 confirmation rechecks literal persisted WEB owner');
ok(a.includes("(string) (int) $username !== $username"),
    'noncanonical Moodle account keys never authorize via numeric coercion');
ok(a.includes("(string) (int) $moodleId !== $moodleId"),
    'Moodle account ID validated separately, not used for WEB owner');
ok(!a.includes('JOIN uc106_campus_enrollment_binding')
   && !a.includes('VERIFIED_BY'), 'no manual verification table lookup');
ok(sql.includes('SUPERADA / OBSOLETA') && !/^\s*CREATE\s+TABLE/m.test(sql),
    'old additive manual binding migration is inoperative historical record');
ok(!/\b(?:INSERT\s+INTO|DELETE\s+FROM|UPDATE\s+[A-Za-z_]\w*\s+SET)\b/i.test(a),
    'reader remains SELECT-only with optional FOR UPDATE');
ok(session.includes('public static function principal()'),'live Moodle principal');
ok(session.includes("self::open()"),'principal reauthenticates');
ok(session.includes("'user_id' => $id"),'principal uses Moodle id, not WEB.USUARI');
ok(session.includes("'origin' => $CFG->wwwroot"),'origin from Moodle config');
ok(page.includes('Uc106VerifiedCampusAccess::courses($db, $principal)'),'page calls automatic original-owner reader');
ok(!page.includes('ExistingCoursePaymentAccess::courses($db, $username)'),'server session principal is resolved centrally');
ok(pay.includes('Uc106VerifiedCampusAccess::link($db, $principal, $idpag)'),'AJAX token issuance uses authenticated original owner');
ok(!pay.includes('ExistingCoursePaymentAccess::link($db, $username, $idpag)'),'token issuer only from authenticated principal');
ok(confirm.includes('Uc106VerifiedCampusAccess::assertBoundEnrollment($db,$principal,$rawId)'),
   'UC107 preflight checks same original enrollment owner');
ok(sql.includes('NO APLICAR') && sql.includes('-- [OBSOLETE] CREATE TABLE'),
   'manual linkage migration is preserved as inert comments');
ok(!/^\s*(?:CREATE|ALTER|INSERT|DROP)\b/m.test(sql),
   'UC106 owner resolution requires no executable migration or backfill');
ok(manifest.portal_identity_contract?.obsolete_migration_status==='DO_NOT_APPLY_HISTORICAL_ONLY',
   'runtime release manifest explicitly supersedes old DDL');
ok(diagnostic.startsWith('-- SUPERADA PER DEC-UC106-IDENTITAT-AUTOMATICA'),
   'obsolete human binding diagnostic explicitly superseded');
const obsoleteStatements=diagnostic.split('\n').filter(line=>!/\s*--/.test(line)).join('\n').trim();
ok(obsoleteStatements==='', 'no executable manual binding preflight remains');
const collisionDiagnostic=read('web/database/diagnostics/UC106_LEGACY_ACCOUNT_COLLISIONS_READ_ONLY.sql');
const statements=collisionDiagnostic.split('\n').filter(line=>!/\s*--/.test(line)).join('\n')
    .split(';').map(s=>s.trim()).filter(Boolean);
ok(statements.length===3,'three approved original-owner aggregate inspections');
ok(statements.every(s=>/^SELECT\b/i.test(s)),'original-owner diagnostics SELECT-only');
ok(manifest.private_shared_web_files.includes('inc/Uc106VerifiedCampusAccess.php'),'portal private runtime dependency');
ok(manifest.portal_identity_contract?.requires_verified_binding_per_enrollment===false
   && manifest.portal_identity_contract?.manual_secretary_linking_or_verification===false,
    'no manual VERIFIED record or Secretary linking');
ok(manifest.portal_identity_contract?.method==='AUTOMATIC_ORIGINAL_MOODLE_USERNAME_EQUALS_WEB_USUARI'
   && manifest.portal_identity_contract?.physical_schema_status==='EXISTING_INSCRIPCIONS_ONLY_NO_NEW_UC106_BINDING_TABLE',
    'manifest records approved original mapping without DDL');
ok(manifest.layout_deltas.every(x=>x.applied===true),
   'previous two screens remain integrated');
ok(portalFixture.includes("'USUARI'=>12345678"), 'runtime models numeric original WEB owner');
ok(portalFixture.includes("'FIXTURE_USERNAME'=>'12345678'"),
   'Moodle username is the exact original WEB.USUARI');
ok(portalFixture.includes("['FIXTURE_USERNAME'=>'other'],401,false,0"),
   'noncanonical other username rejected');
ok(portalFixture.includes("['FIXTURE_MOODLE_ID'=>'20'],200,true,1"),
   'Moodle user.id never substitutes original owner');
ok(portalFixture.includes("['FIXTURE_NO_BINDING_TABLE'=>'1'],200,true,1"),
   'no manual binding table migration required');
ok(portalFixture.includes("['USUARI'=>87654321]"), 'different WEB owner denied');
ok(page.includes('UC107 uses a signed live Moodle principal.'),
   'UC107 uses signed login but WEB.USUARI remains the owner');
ok(portalFixture.includes("function sesskey(){return 'fixture-sesskey';}"),
   'isolated V2 page CSRF mock');
ok(portalFixture.includes("Original numeric WEB owner must see UC107 recovery"),
   'original WEB owner can recover the same V2 confirmation');
ok(portalFixture.includes("Paid original enrollment must retain V2 recovery"),
   'paid course V2 recovery stays visible');
ok(portalFixture.includes("Other Moodle username cannot view original WEB enrollment"),
   'unrelated Moodle username hidden even if user.id is unchanged');
ok(legacyLayout.includes('data-uc106-navigation="1"'),'UC106 static fallback navigation exists on legacy page');
ok(legacyLayout.includes('href="/intranet-alumnes/pagaments-cursos.php"'),'static route is same-origin and environment neutral');
ok(legacyLayout.split('data-uc106-navigation="1"').length===2,'static nav present only once');
ok(legacyLayout.indexOf('data-uc106-navigation="1"')>legacyLayout.indexOf('else {'),'static link in authenticated legacy layout');
ok(legacyLayout.includes('js/course-payment.js?ver=uc106-2'),'existing typed CURS adapter retained');
ok(layoutTest.includes('uc106_static_navigation'),'legacy exact-layout fixture includes reviewed additive nav');
ok(layoutTest.includes('uc107_recovery_markup'),'layout parity retains post-#1034 gated UC107 script');
ok(layoutTest.includes('enabled_env["UC107_CONFIRMATION_RECOVERY_ENABLED"] = "1"'),'UC107 gated script render has isolated on/off fixture');
ok(legacyLayout.includes("($CFG->wwwroot ?? null) === 'https://campus.prisma.cat'"),'Moodle origin must be confirmed to load hardcoded legacy scripts');
ok(legacyLayout.includes("($_SERVER['HTTP_HOST'] ?? null) === 'campus.prisma.cat'"),'Host must also be confirmed before legacy script inclusion');
ok(legacyLayout.includes('if ($uc106LegacyCampusScriptsAllowed):'),'legacy scripts fail closed unless confirmed production');
ok(legacyLayout.includes("$uc106RuntimeEnv === 'production'"),'SIF_ENV must permit historical production before legacy JS');
ok(layoutTest.includes('SIF_ENV=development must never emit production legacy JS'),'test excludes PROD scripts even for spoofed prod origin in DEV');
ok(layoutTest.includes('Non-production host triggered a hard-coded PROD campus script'),'cross-environment AJAX regression prepared');
ok(legacyLayout.includes('/js/meus-cursos.js?ver=5.2"></script>\n\t\t<?php endif; ?>\n\t\t<script defer src="/intranet-alumnes/js/course-payment.js'),
    'new UC106 payment adapter must not inherit production-only legacy JS guard');
ok(page.includes('<?php if ($recoveryEnabled): ?><script defer src="js/course-confirmation.js"></script><?php endif; ?>'),
    'UC107 browser script only present when session-backed recovery UI is enabled');
ok(portalFixture.includes("str_contains($stdout,'js/course-confirmation.js')"),
    'isolated portal runtime checks client absent with flag OFF');
ok(portalFixture.includes("!str_contains($out,'js/course-confirmation.js')"),
    'isolated portal runtime checks client present with flag ON');
ok(preflight.includes('legacy_shell_matches_session_config'),
    'offline preflight checks canonical legacy and modern Moodle config identity');
ok(preflight.includes('LEGACY_PRODUCTION_JS'),
    'offline preflight checks production-only inherited scripts');
ok(preflightTest.includes('missing ../config.php'),
    'policy fixtures refuse missing legacy Moodle bootstrap');
ok(pathTest.includes('private root resolves into public portal'),
    'real-path fixture catches symlinks into public portal');
ok(scriptGateTest.includes('missing Moodle sesskey API hides UC107 JS'),
    'PHP isolated render protects optional UC107 JS from missing CSRF');
ok(session.includes("in_array($environment, ['development', 'test', 'preproduction', 'production'], true)"),
    'runtime strictly validates SIF_ENV even when URL generator trims its input');
ok(session.includes("($environment === 'production') !== ($origin === 'https://campus.prisma.cat')"),
    'runtime rejects PROD campus crossing into nonproduction PAY or reverse');
ok(session.includes("getenv('SIF_ENV') !== $environment"),
    'Moodle config cannot silently switch selected PAY environment after bootstrap');
ok(session.includes("str_contains($parts['host'], '..')"),
    'malformed Moodle origin rejected before bootstrap');
ok(sessionBoundaryTest.includes("Trimmed production SIF_ENV must not reach a nonproduction campus"),
    'native PHP test covers whitespace-normalized production bypass');
ok(sessionBoundaryTest.includes("Invalid campus origin is rejected before Moodle bootstrap"),
    'native PHP test covers hostile URL components');
ok(preflight.includes("trim($portalSecret) !== ''"), 'private release preflight refuses whitespace-only UC107 scoped HMAC');
ok(preflightTest.includes('UC107 all-whitespace HMAC must not pass'), 'synthetic PHP regression covers the scoped-key guard');
ok(manifest.legacy_style_assets?.status==='PROMOTED_TO_MAIN_BY_PR1054_NOT_DEPLOYED',
    'reviewed CSS/JPEG are integrated code but not physically deployed');
ok(manifest.portal_public_files.includes('css/variables.css')
   && manifest.portal_public_files.includes('img/sidebar.jpg'),
    'release inventory includes imported CSS variables and sidebar image');
ok(manifest.portal_public_files.filter(x=>x.startsWith('css/')).length===8,
    'exactly the seven student-linked styles plus variables.css');
ok(canonicalGeneralCss.includes("url('/intranet-alumnes/img/sidebar.jpg')"),
    'canonical CSS fetches the sidebar same-origin');
ok(!canonicalGeneralCss.includes('https://campus.prisma.cat'),
    'CSS cannot fetch its sidebar image from production in DEV/PRE');
ok(canonicalVariablesCss.includes('--blauPrisma:'),
    'pinned CSS variable dependency present');
ok(cssAssetsContract.includes('crypto.createHash') && cssAssetsContract.includes('original/intranet-alumne/css/'),
    'native Node asset test verifies pinned Git blobs against original');
ok(cssAssetsContract.includes("image.equals(originalImage)"),
    'native Node asset test verifies binary image matches the reviewed original');
ok(legacyLayout.includes("['development', 'test', 'preproduction']"),
    'nonproduction student shell selects approved environment literals');
ok(legacyLayout.includes('Uc106StudentShellAuth::authenticated($uc106ModernStatus)'),
    'nonproduction shell requires a current Moodle principal with typed status');
ok(legacyLayout.includes('is_file($uc106AuthHelper) && is_readable($uc106AuthHelper)')
   && legacyLayout.includes('$uc106ModernStatus = 503;'),
   'missing standalone helper fails closed before require rather than a PHP fatal');
ok(read('intranet-alumne/tests/uc106_shell_http_native_test.py')
   .includes('missing helper no login loop'),
   'native PHP shell fixture exercises missing helper with safe 503');
ok(legacyLayout.includes('catch (Throwable $error)')
   && legacyLayout.includes('$uc106ModernStatus = 503;'),
   'corrupt PHP helper cannot escape safe 503 denial');
ok(read('intranet-alumne/tests/uc106_shell_http_native_test.py')
   .includes('malformed helper Secretary recovery'),
   'native PHP fixture verifies malformed helper does not leak parser errors');
ok(courseShell.includes('authenticated(?int &$status = null)')
   && courseShell.includes("$status = (int) $error->getCode() === 401 ? 401 : 503;"),
   'Moodle denial is 401; missing service/config is 503 without internal errors');
ok(legacyLayout.includes("http_response_code(503);")
   && legacyLayout.includes("exit('No es poden consultar els cursos. Contacta amb secretaria.');"),
   'unavailable Moodle shell has safe recovery without login loops');
ok(shellModeTest.includes("'Denied Moodle principal returns 401'")
   && shellModeTest.includes("'Unavailable campus returns 503, not 401'"),
   'native PHP fixture differentiates authentication and infrastructure failures');
ok(legacyLayout.includes("($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET'")
   && legacyLayout.includes("http_response_code(405);"),
   'non-GET standalone requests are denied before bootstrapping Moodle');
ok(shellModeTest.includes("['POST', 'PUT', 'DELETE', 'HEAD']")
   && shellModeTest.includes('does not execute Moodle bootstrap'),
   'real PHP fixture models method refusals before Moodle config');
ok(layoutTest.includes('A POST/PUT must not bootstrap'),
   'exact original-to-canonical layout reconstruction covers method guard');
ok(session.includes("str_starts_with($path, $portalRoot . '/')"),
   'Moodle bootstrap runtime cannot execute PHP resolving into the public portal');
ok(sessionBoundaryTest.includes('Symlink resolving into public portal rejected before bootstrap'),
   'negative PHP fixture covers public config symlink');
ok(page.includes('Per recuperar un comprovant segur, contacta amb secretaria.'),
   'UC107 disabled recovery copy directs to Secretary instead of promising autoservice');
ok(legacyLayout.includes("require __DIR__ . '/../config.php';")
   && legacyLayout.includes("include __DIR__ . '/inc/comprovarSessio.php';"),
    'production preserves the original session gate using anchored paths');
ok(legacyLayout.includes("Unknown, padded or mis-cased environments fail closed"),
    'unknown SIF_ENV cannot implicitly select legacy authentication');
ok(courseShell.includes('CampusPaymentSession::principal()')
   && courseShell.includes('catch (Throwable $error)'),
    'modern entry delegates to live Moodle principal and fails closed');
ok(courseShell.includes('str_starts_with($codeRoot, $portalRoot'),
    'modern private codeRoot cannot resolve within the public portal');
ok(shellModeTest.includes('legacy-session-loaded')
   && shellModeTest.includes('UC106 student shell:'),
    'native fixture covers modern and original session channels');
ok(preflight.includes('Only production executes the serialized legacy Moodle shell'),
    'offline preflight knows legacy dependencies are conditional');
ok(layoutTest.includes('modern_shell_auth') && layoutTest.includes('SHELL_TOP'),
    'byte-exact legacy layout source test reconstructs reviewed shell delta');
ok(manifest.version===13
   && manifest.portal_public_files.includes('inc/Uc106StudentShellAuth.php'),
    'channel manifest includes revised standalone Moodle authorization adapter');
ok(manifest.runtime_campus_environment_boundary?.standalone_http?.method==='GET_ONLY'
    && manifest.runtime_campus_environment_boundary.standalone_http.method_refusal_status===405,
    'versioned runtime manifest records GET-only portal boundary');
ok(manifest.runtime_campus_environment_boundary?.standalone_http?.moodle_principal_refusal_status===401
    && manifest.runtime_campus_environment_boundary.standalone_http.unknown_environment_status===503,
    'versioned runtime manifest distinguishes unauthorized principal vs unavailable service');
ok(manifest.runtime_campus_environment_boundary.status==='IN_MAIN_PR1054_NOT_DEPLOYED'
    && manifest.runtime_campus_environment_boundary.standalone_http.implemented_in==='IN_MAIN_PR1082_NOT_DEPLOYED',
    'historical UC106 merges are reflected without claiming deployment');
ok(manifest.portal_entrypoint_private_boundary?.files?.length===3
    && manifest.portal_entrypoint_private_boundary.runtime_host_verified===false,
    'three new endpoint guards still need hosting verification');
const secretary = read('intranet/enllac-pagament-curs.php');
const secretaryNative = read('intranet/tests/uc106_secretary_entrypoint_boundary_test.py');
ok(manifest.secretary_entrypoint_private_boundary?.entrypoint==='intranet/enllac-pagament-curs.php'
   && manifest.secretary_entrypoint_private_boundary.host_verified===false,
   'Secretary gate is code-only and cannot imply deployment');
ok(secretary.indexOf("($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET'")
    < secretary.indexOf("LegacyInvoiceReadContext::open('/alumnes/mostrar-alumne/')")
   && secretary.indexOf("LegacyInvoiceReadContext::open('/alumnes/mostrar-alumne/')")
    < secretary.indexOf("require_once $codeRoot . '/inc/ExistingCoursePaymentAccess.php'"),
   'Secretary must authorize before loading private WEB payment bridge');
ok(secretary.includes("$codeRoot === $intranetRoot")
   && secretary.includes("str_starts_with($codeRoot, $intranetRoot . '/')"),
   'Secretary rejects private code inside intranet public root and symlink aliases');
ok(secretaryNative.includes('denied principal before private WEB code')
   && secretaryNative.includes('public/missing WEB root blocked')
   && secretaryNative.includes('private WEB helper safe 503'),
   'native Secretary fixture tests authorization order and damaged dependencies');
const studentPage = read('intranet-alumne/pagaments-cursos.php');
const studentToken = read('intranet-alumne/ajax/cursos/obtenirUrlPagament.php');
const studentContext = read('intranet-alumne/ajax/cursos/contextPagament.php');
const privateTargets = [secretary, studentPage, studentToken];
for (const [i, source] of privateTargets.entries()) {
  ok(source.includes("realpath($codeRoot . '/' . $dependency)")
     && source.includes("$target === " + (i === 0 ? '$intranetRoot' : '$portalRoot'))
     && source.includes("str_starts_with($target, " + (i === 0 ? '$intranetRoot' : '$portalRoot') + " . '/')")
     && source.indexOf('str_starts_with($target,') < source.indexOf("require_once $codeRoot . '/inc/"),
    'private required PHP file-level symlinks rejected before loading in route #' + i);
}
ok(studentContext.includes("$payUrlsTarget = realpath($root . '/inc/PrismaPayUrls.php')")
   && studentContext.indexOf('str_starts_with($payUrlsTarget,')
     < studentContext.indexOf("require_once $root . '/inc/PrismaPayUrls.php'"),
  'campus context refuses symlink of URL helper into public student portal');
const secretaryCliPreflight = read('intranet/scripts/uc106-secretary-preflight.php');
const secretaryCliTest = read('intranet/tests/uc106-secretary-preflight-no-db.php');
const secretaryFilesystemTest = read('intranet/tests/uc106-secretary-preflight-filesystem-no-db.php');
ok(manifest.private_php_target_realpath_guard?.applies_to?.length===4
    && manifest.private_php_target_realpath_guard.fallback_to_legacy_checkout===false,
   'all four token consumers enforce private-file target policy without fallback');
ok(manifest.secretary_cli_release_preflight?.no_operational_acceptance===true
    && manifest.secretary_cli_release_preflight.status==='IMPLEMENTED_SOURCE_NOT_EXECUTED_ON_REAL_HOST',
   'Secretary CLI check cannot be mistaken for deployment approval');
ok(secretaryCliPreflight.includes("READ_ONLY_LOCAL_CONFIGURATION_NO_HOST_ACCEPTANCE")
   && secretaryCliPreflight.includes("private_file_outside_public:")
   && !secretaryCliPreflight.includes('mysqli_connect('),
  'CLI-only inspection never authenticates a real student or connects a database');
ok(secretaryCliTest.includes('full synthetic contract can pass')
   && secretaryFilesystemTest.includes('public PHP symlink rejected')
   && secretaryFilesystemTest.includes('report includes no server paths'),
  'native pure and real filesystem PHP fixtures are versioned');
ok(read('intranet/tests/uc106_secretary_entrypoint_boundary_test.py')
   .includes('public PHP symlink target was not executed')
   && read('intranet-alumne/tests/uc106_portal_entrypoint_boundary_test.py')
   .includes('public PHP target not executed'),
   'native real-route fixtures reject public PHP targets with a sentinel');
console.log('UC106 original automatic Moodle owner static: '+pass+' PASS / 0 FAIL (no PHP/MySQL/HTTP)');
