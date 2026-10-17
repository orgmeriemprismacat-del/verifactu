<?php
declare(strict_types=1);
/**
 * Full inspectHost() filesystem-path checks with a synthetic campus layout.
 * No Moodle/config execution, MySQL connections, external requests or secrets.
 * php -n intentionally has no mysqli/ctype: ok=false remains expected.
 */
$script = dirname(__DIR__) . '/scripts/uc106-runtime-preflight.php';
$base = sys_get_temp_dir() . '/uc106-runtime-layout-' . bin2hex(random_bytes(8));
$campus = $base . '/campus';
$portal = $campus . '/intranet-alumnes';
$private = $base . '/private-web';
foreach ([$base,$campus,$portal,$portal.'/scripts',$portal.'/inc',
          $portal.'/ajax',$portal.'/ajax/cursos',$portal.'/js',
          $portal.'/css',$portal.'/img',
          $private,$private.'/inc'] as $dir) {
    if (!mkdir($dir,0700)) throw new RuntimeException('Cannot create synthetic folder');
}
$write = static function (string $path, string $content = "fixture-only\n"): void {
    if (file_put_contents($path,$content) !== strlen($content)) {
        throw new RuntimeException('Cannot build synthetic file');
    }
};
$pass = 0;
$assert = static function (bool $ok,string $label) use (&$pass): void {
    if (!$ok) throw new RuntimeException('UC106 path fixture: '.$label);
    ++$pass;
};
$portalFiles = [
    'meus-cursos.php','pagaments-cursos.php','inc/CampusPaymentSession.php',
    'inc/comprovarSessio.php','inc/Uc106StudentShellAuth.php',
    'ajax/cursos/contextPagament.php',
    'ajax/cursos/obtenirUrlPagament.php','js/course-payment.js',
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
try {
    $write($portal.'/scripts/uc106-runtime-preflight.php',file_get_contents($script));
    $write($campus.'/config.php','<?php // synthetic Moodle bootstrap, never executed' . "\n");
    foreach ($portalFiles as $file) $write($portal.'/'.$file);
    foreach ($privateFiles as $file) $write($private.'/'.$file);
    $env = [
        'SIF_ENV'=>'development', 'WEB_DB_HOST'=>'127.0.0.1', 'WEB_DB_NAME'=>'web_dev',
        'WEB_DB_USER'=>'fixture-user', 'WEB_DB_PASSWORD'=>'fixture-password',
        'UC014_COURSE_CHECKOUT_HMAC_SECRET'=>str_repeat('fixture-secret.',3),
        'UC107_CONFIRMATION_RECOVERY_ENABLED'=>'0',
        'PRISMA_CAMPUS_CONFIG_FILE'=>$campus.'/config.php',
        'PRISMA_COURSE_ACCESS_CODE_ROOT'=>$private,
        'PRISMA_CAMPUS_EXPECTED_ORIGIN'=>'https://campus-dev.example.test',
    ];
    $inspect = static function (array $changes = []) use ($portal,$env): array {
        $p = proc_open([PHP_BINARY,'-n',$portal.'/scripts/uc106-runtime-preflight.php'],
            [1=>['pipe','w'],2=>['pipe','w']],$pipes,null,array_replace(getenv(),$env,$changes));
        if (!is_resource($p)) throw new RuntimeException('No child process');
        $out = stream_get_contents($pipes[1]);
        $err = stream_get_contents($pipes[2]);
        fclose($pipes[1]); fclose($pipes[2]); $code = proc_close($p);
        if ($err !== '' || $code !== 2) {
            throw new RuntimeException('Unexpected CLI exit (no extensions deliberately): '.$code.' '.$err);
        }
        $value=json_decode($out,true,12,JSON_THROW_ON_ERROR);
        if (!is_array($value)) throw new RuntimeException('Bad JSON');
        return $value;
    };
    $checks = $inspect();
    $assert($checks['scope']==='OFFLINE_CONFIG_ONLY' && !$checks['ok'],
        'without real PHP extensions, CLI never pretends ready');
    foreach (['portal_file:inc/Uc106StudentShellAuth.php',
             'private_root_outside_portal_root','campus_config_outside_portal',
             'portal_file:meus-cursos.php','portal_file:pagaments-cursos.php'] as $key) {
        $assert($checks['checks'][$key] === true,'consistent campus path '.$key);
    }
    $serialized=json_encode($checks,JSON_THROW_ON_ERROR);
    $assert(!str_contains($serialized,'fixture-password')
         && !str_contains($serialized,$env['UC014_COURSE_CHECKOUT_HMAC_SECRET']),
         'no secrets in CLI response');
    $other=$base.'/other-config.php';
    $write($other,'<?php // separate instance' . "\n");
    $prodEnv=['SIF_ENV'=>'production','WEB_DB_NAME'=>'gestio',
        'PRISMA_CAMPUS_EXPECTED_ORIGIN'=>'https://campus.prisma.cat'];
    $mismatch=$inspect(array_replace($prodEnv,['PRISMA_CAMPUS_CONFIG_FILE'=>$other]));
    $assert($mismatch['checks']['campus_config_readable']===true,
        'other file may be readable but not the canonical Moodle shell');
    $assert($mismatch['checks']['legacy_shell_matches_session_config']===false,
        'two different session config paths fail closed');
    unlink($portal.'/inc/comprovarSessio.php');
    $missing=$inspect($prodEnv);
    $assert($missing['checks']['legacy_shell_file:inc/comprovarSessio.php']===false,
        'canonical legacy auth include missing');
    $write($portal.'/inc/comprovarSessio.php');
    unlink($campus.'/config.php');
    $missing=$inspect($prodEnv);
    $assert($missing['checks']['legacy_shell_bootstrap_readable']===false,
        'missing ../config.php cannot be ignored');
    $assert($missing['checks']['campus_config_readable']===false,
        'modern CampusPaymentSession config also missing');
    $write($campus.'/config.php');
    if (!symlink($portal,$base.'/portal-symlink')) throw new RuntimeException('Fixture symlink failed');
    $notPrivate=$inspect(['PRISMA_COURSE_ACCESS_CODE_ROOT'=>$base.'/portal-symlink']);
    $assert($notPrivate['checks']['private_root_outside_portal_root']===false,
        'external symlink resolving to public portal is rejected');
    unlink($base.'/portal-symlink');
    if (!symlink($portal,$portal.'/public-alias')) throw new RuntimeException('Fixture public alias failed');
    $notPrivate=$inspect(['PRISMA_COURSE_ACCESS_CODE_ROOT'=>$portal.'/public-alias']);
    $assert($notPrivate['checks']['private_root_outside_portal_root']===false,
        'private root resolves into public portal, reject symlink');
    unlink($portal.'/public-alias');
    $production=$inspect([
        'SIF_ENV'=>'production','WEB_DB_NAME'=>'gestio',
        'PRISMA_CAMPUS_EXPECTED_ORIGIN'=>'https://campus.prisma.cat',
    ]);
    $assert($production['checks']['production_legacy_js:js/general.js']===false,
        'PROD with missing general JS fails readiness');
    $assert($production['checks']['production_legacy_js:js/meus-cursos.js']===false,
        'PROD with missing course JS fails readiness');
    $write($portal.'/js/general.js'); $write($portal.'/js/meus-cursos.js');
    $production=$inspect([
        'SIF_ENV'=>'production','WEB_DB_NAME'=>'gestio',
        'PRISMA_CAMPUS_EXPECTED_ORIGIN'=>'https://campus.prisma.cat',
    ]);
    $assert($production['checks']['production_legacy_js:js/general.js']===true,
        'installed PROD general JS visible');
    $assert($production['checks']['production_legacy_js:js/meus-cursos.js']===true,
        'installed PROD courses JS visible');
    unlink($portal.'/css/variables.css');
    $cssMissing=$inspect();
    $assert($cssMissing['checks']['portal_file:css/variables.css']===false,
        'imported CSS variables required for the canonical page');
    $write($portal.'/css/variables.css');
    unlink($portal.'/img/sidebar.jpg');
    $imageMissing=$inspect();
    $assert($imageMissing['checks']['portal_file:img/sidebar.jpg']===false,
        'same-origin background required in the release');
    $write($portal.'/img/sidebar.jpg');
    $assert($production['checks']['campus_environment_isolation']===true,
        'known PROD campus origin consistent');
    $dev=$inspect();
    $assert(!array_key_exists('legacy_shell_file:inc/comprovarSessio.php',$dev['checks']),
        'DEV requires only modern shell auth and no legacy serialized include');
    $assert($dev['checks']['portal_file:inc/Uc106StudentShellAuth.php']===true,
        'DEV requires the staged standalone Moodle principal adapter');
    $assert(!array_key_exists('production_legacy_js:js/general.js',$dev['checks']),
        'non-production never requires legacy PROD-only JS');
    echo "UC106 real filesystem preflight: $pass PASS / 0 FAIL (temp fixtures, no services)\n";
} finally {
    $items = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($base,FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($items as $item) {
        if ($item->isDir() && !$item->isLink()) rmdir($item->getPathname());
        else unlink($item->getPathname());
    }
    rmdir($base);
}
