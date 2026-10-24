<?php
declare(strict_types=1);

/** Pure contract regression: no DB, HTTP, real secrets, Moodle or server writes. */
require dirname(__DIR__) . '/scripts/uc106-runtime-preflight.php';

$portalFiles = [
    'meus-cursos.php','pagaments-cursos.php','inc/CampusPaymentSession.php',
    'inc/Uc106StudentShellAuth.php',
    'ajax/cursos/contextPagament.php','ajax/cursos/obtenirUrlPagament.php',
    'js/course-payment.js',
    'css/variables.css',
    'css/general.css',
    'css/forms.css',
    'css/table.css',
    'css/table-responsive.css',
    'css/alerts.css',
    'css/modals.css',
    'css/meus-cursos.css',
    'img/sidebar.jpg',
];
$privateFiles = [
    'CourseCheckoutToken.php','inc/ExistingCoursePaymentAccess.php',
    'inc/PrismaPayUrls.php','inc/WebDatabaseConfig.php',
    'inc/Uc106VerifiedCampusAccess.php',
];
$paths = [
    'campus_config' => true,
    'config_outside_portal' => true,
    'legacy_bootstrap' => true,
    'legacy_config_consistent' => true,
    'portal:inc/comprovarSessio.php' => true,
    'private_root' => true,
    'private_outside_portal' => true,
];
foreach ($portalFiles as $p) $paths['portal:' . $p] = true;
foreach ($privateFiles as $p) $paths['private:' . $p] = true;
$extensions = ['mysqli'=>true,'ctype'=>true,'curl'=>true];
$env = [
    'SIF_ENV'=>'development',
    'PRISMA_CAMPUS_EXPECTED_ORIGIN'=>'https://campus-dev.example.test',
    'WEB_DB_HOST'=>'127.0.0.1', 'WEB_DB_NAME'=>'web_dev',
    'WEB_DB_USER'=>'uc106_ro_fixture', 'WEB_DB_PASSWORD'=>'fixture-db-secret',
    'WEB_DB_PORT'=>'3306',
    'UC014_COURSE_CHECKOUT_HMAC_SECRET'=>str_repeat('fixture-token-key',3),
    'UC107_CONFIRMATION_RECOVERY_ENABLED'=>'0',
];
$tests = 0;
$check = static function (bool $condition, string $label) use (&$tests): void {
    if (!$condition) throw new RuntimeException('UC106 FAIL ' . $label);
    ++$tests;
};
$audit = static fn (array $e, array $p, array $x): array => Uc106RuntimePreflight::assess($e,$p,$x);
$good = $audit($env,$paths,$extensions);
$check($good['ok'] === true,'fully configured synthetic development');
$check(count($good['checks']) === 34,'required checks counted');
$check(in_array('uc106_real_username_web_owner_correspondence_and_collisions',$good['not_verified'],true),
    'live original Moodle username–WEB owner identity still unverified');
$check(!str_contains(json_encode($good,JSON_THROW_ON_ERROR),$env['WEB_DB_PASSWORD']),
    'no DB password in result');
$check(!str_contains(json_encode($good,JSON_THROW_ON_ERROR),$env['UC014_COURSE_CHECKOUT_HMAC_SECRET']),
    'no HMAC in result');
$deny = static function (array $envDelta, array $pathDelta, array $extensionDelta,
    string $key, string $label) use ($env,$paths,$extensions,$audit,$check): void {
    $check(($audit(array_replace($env,$envDelta),array_replace($paths,$pathDelta),
        array_replace($extensions,$extensionDelta))['checks'][$key] ?? true) === false, $label);
};
foreach ([
    ['SIF_ENV'=>''], ['SIF_ENV'=>'local'], ['SIF_ENV'=>'DEVELOPMENT'],
] as $delta) $deny($delta,[],[],'known_environment','unsupported environment fails');
foreach ([
    ['PRISMA_CAMPUS_EXPECTED_ORIGIN'=>'http://campus-dev.example.test'],
    ['PRISMA_CAMPUS_EXPECTED_ORIGIN'=>'https://campus-dev.example.test:443'],
    ['PRISMA_CAMPUS_EXPECTED_ORIGIN'=>'https://campus-dev.example.test/'],
    ['PRISMA_CAMPUS_EXPECTED_ORIGIN'=>'https://user@campus-dev.example.test'],
    ['PRISMA_CAMPUS_EXPECTED_ORIGIN'=>'https://campus-dev.example.test?mode=1'],
    ['PRISMA_CAMPUS_EXPECTED_ORIGIN'=>'https://campus..example.test'],
] as $delta) $deny($delta,[],[],'campus_https_origin','strict HTTPS origin');
$deny(['PRISMA_CAMPUS_EXPECTED_ORIGIN'=>'https://campus.prisma.cat'],[],[],
    'campus_environment_isolation','DEV cannot point at PROD Moodle');
$deny(['SIF_ENV'=>'production','WEB_DB_NAME'=>'gestio'],[],[],
    'campus_environment_isolation','PROD cannot point at DEV Moodle');
$prod = array_replace($env,['SIF_ENV'=>'production',
    'PRISMA_CAMPUS_EXPECTED_ORIGIN'=>'https://campus.prisma.cat','WEB_DB_NAME'=>'gestio']);
// Production's legacy JS is deliberately still used and must be installed
// before a complete portal shell can be described as ready.
$prodPaths = array_replace($paths,[
    'portal:js/general.js'=>true,
    'portal:js/meus-cursos.js'=>true,
]);
$check($audit($prod,$prodPaths,$extensions)['ok'] === true,
    'PROD before WEB database migration with inherited JS installed');
$deny($prod,['portal:js/general.js'=>false],[],
    'production_legacy_js:js/general.js','PROD legacy general.js must exist');
$deny($prod,['portal:js/meus-cursos.js'=>false],[],
    'production_legacy_js:js/meus-cursos.js','PROD legacy page Ajax script must exist');
$check($audit($env,$paths,$extensions)['ok']===true,
    'DEV deliberately requires no PROD-only legacy Javascript');
$check($audit(array_replace($prod,['WEB_DB_NAME'=>'web']),$prodPaths,$extensions)['ok'] === true,
    'PROD after separately authorized WEB DB cutover');
$pre = array_replace($env,['SIF_ENV'=>'preproduction','WEB_DB_NAME'=>'web_pre']);
$check($audit($pre,$paths,$extensions)['ok'] === true,'WEB PRE separate schema');
$testEnv = array_replace($env,['SIF_ENV'=>'test','WEB_DB_NAME'=>'sif_legacy_test_uc106']);
$check($audit($testEnv,$paths,$extensions)['ok'] === true,'synthetic loopback TEST');
$deny(['SIF_ENV'=>'test','WEB_DB_NAME'=>'gestio'],[],[],
    'web_db_environment','test cannot use PROD WEB DB');
$deny(['WEB_DB_NAME'=>'gestio'],[],[],'web_db_environment','DEV cannot use PROD WEB DB');
foreach ([
    ['WEB_DB_HOST'=>''], ['WEB_DB_USER'=>''], ['WEB_DB_PASSWORD'=>''],
    ['WEB_DB_HOST'=>" \t"], ['WEB_DB_USER'=>'  '], ['WEB_DB_PASSWORD'=>" \n "],
    ['WEB_DB_PORT'=>'0'],['WEB_DB_PORT'=>'65536'],['WEB_DB_PORT'=>'3306foo'],
] as $delta) $deny($delta,[],[],'web_db_connection_fields','invalid WEB connection field');
$check($audit(array_replace($env,['WEB_DB_PORT'=>'']),$paths,$extensions)['ok'],
    'implicit canonical port 3306 allowed');
$deny(['UC014_COURSE_CHECKOUT_HMAC_SECRET'=>str_repeat(' ',33)],[],[],
    'course_hmac_present','all-whitespace HMAC cannot be a configured secret');
$deny(['UC014_COURSE_CHECKOUT_HMAC_SECRET'=>'too-short'],[],[],
    'course_hmac_present','payment HMAC minimum length');
$deny($prod,['legacy_bootstrap'=>false],[], 'legacy_shell_bootstrap_readable',
    'meus-cursos.php cannot require missing ../config.php');
$deny($prod,['legacy_config_consistent'=>false],[], 'legacy_shell_matches_session_config',
    'Moodle legacy page and modern endpoint must use same resolved config.php');
$deny($prod,['portal:inc/comprovarSessio.php'=>false],[],
    'legacy_shell_file:inc/comprovarSessio.php', 'legacy page requires authentication include');
$check($audit($env, array_replace($paths,['legacy_bootstrap'=>false,
    'legacy_config_consistent'=>false,'portal:inc/comprovarSessio.php'=>false]), $extensions)['ok'],
    'Nonproduction does not require serialized legacy shell files');
$deny([],['portal:inc/Uc106StudentShellAuth.php'=>false],[],
    'portal_file:inc/Uc106StudentShellAuth.php','Modern shell auth adapter required');
$deny([],['campus_config'=>false],[], 'campus_config_readable','missing Moodle config');
$deny([],['config_outside_portal'=>false],[],
    'campus_config_outside_portal','Moodle config not placed inside HTTP portal');
$deny([],['private_outside_portal'=>false],[], 'private_root_outside_portal_root',
    'WEB private code cannot be inside public campus');
$deny([],['portal:pagaments-cursos.php'=>false],[],
    'portal_file:pagaments-cursos.php','missing portal page');
$deny([],['portal:css/general.css'=>false],[],
    'portal_file:css/general.css','stylesheet required by original courses page');
$deny([],['portal:css/variables.css'=>false],[],
    'portal_file:css/variables.css','general.css variable import must exist');
$deny([],['portal:img/sidebar.jpg'=>false],[],
    'portal_file:img/sidebar.jpg','same-origin sidebar image required');
$deny([],['private:inc/Uc106VerifiedCampusAccess.php'=>false],[],
    'private_file:inc/Uc106VerifiedCampusAccess.php','missing verified reader');
$deny([],[],['mysqli'=>false],'php_mysqli','mysqli extension absent');
$deny([],[],['ctype'=>false],'php_ctype','ctype extension absent');
$deny(['UC107_CONFIRMATION_RECOVERY_ENABLED'=>'yes'],[],[],
    'uc107_flag_recognized','UC107 flag must be exact');
$uc107Paths = $paths + [
    'portal:ajax/cursos/obtenirUrlConfirmacio.php'=>true,
    'portal:js/course-confirmation.js'=>true,
    'private:inc/Uc107RecoveryPrivateClient.php'=>true,
    'private:inc/Uc107RecoverySignedProtocol.php'=>true,
];
$uc107 = array_replace($env,[
    'UC107_CONFIRMATION_RECOVERY_ENABLED'=>'1',
    'UC107_RECOVERY_PORTAL_HMAC_SECRET'=>str_repeat('fixture-v2-portal-key',3),
]);
$check($audit($uc107,$uc107Paths,$extensions)['ok']===true,
    'UC107 enabled after separately authorized flag with scoped secret');
$deny(array_replace($uc107,['UC107_RECOVERY_PORTAL_HMAC_SECRET'=>'weak']),
    $uc107Paths,[],'uc107_scoped_secret','UC107 scoped secret quality');
$deny(array_replace($uc107,['UC107_RECOVERY_PORTAL_HMAC_SECRET'=>str_repeat(' ',64)]),
    $uc107Paths,[],'uc107_scoped_secret','UC107 all-whitespace HMAC must not pass');
$deny(array_replace($uc107,['UC107_RECOVERY_PORTAL_HMAC_SECRET'=>$env['UC014_COURSE_CHECKOUT_HMAC_SECRET']]),
    $uc107Paths,[],'uc107_scoped_secret','cross-purpose HMAC reuse denied');
$deny(array_replace($uc107,['UC107_RECOVERY_SECRETARY_HMAC_SECRET'=>'inappropriate']),
    $uc107Paths,[],'uc107_no_other_channel_secret','no secretary HMAC on portal');
$deny(array_replace($uc107,['UC107_CONFIRMATION_RECOVERY_MASTER_KEY'=>'inappropriate']),
    $uc107Paths,[],'uc107_no_web_master_secret','no WEB master key on portal');
$deny($uc107,$uc107Paths,['curl'=>false],'uc107_php_curl','UC107 requires curl');
$deny($uc107,array_replace($uc107Paths,['portal:js/course-confirmation.js'=>false]),[],
    'uc107_portal_file:js/course-confirmation.js','UC107 JS must exist when enabled');
$deny(array_replace($uc107,['SIF_ENV'=>'test','WEB_DB_NAME'=>'sif_legacy_test_uc106']),$uc107Paths,[],
    'uc107_web_environment_supported','cannot invent WEB TEST hostname');
$off = array_replace($uc107,['UC107_CONFIRMATION_RECOVERY_ENABLED'=>'0',
    'UC107_RECOVERY_PORTAL_HMAC_SECRET'=>'']);
$check($audit($off,$paths,$extensions)['ok']===true,
    'recovery OFF does not require WEB V2 connector');
$check($good['scope']==='OFFLINE_CONFIG_ONLY','never a hosting/E2E approval');
echo "UC106 offline private configuration preflight: $tests PASS / 0 FAIL; no I/O\n";
