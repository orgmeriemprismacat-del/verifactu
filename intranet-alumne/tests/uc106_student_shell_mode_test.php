<?php
declare(strict_types=1);

/** Real student shell + Moodle principal, synthetic config and legacy session. */
$root = dirname(__DIR__, 2);
$tmp = sys_get_temp_dir() . '/uc106-shell-' . bin2hex(random_bytes(8));
$campus = $tmp . '/campus';
$portal = $campus . '/intranet-alumnes';
$private = $tmp . '/private';
foreach ([$tmp, $campus, $portal, "$portal/inc", $private, "$private/inc"] as $dir) {
    if (!mkdir($dir, 0700)) throw new RuntimeException('Fixture directory');
}
$copy = static function (string $src, string $dest): void {
    if (!copy($src, $dest)) throw new RuntimeException('Fixture copy');
};
try {
    $copy("$root/intranet-alumne/meus-cursos.php", "$portal/meus-cursos.php");
    foreach (['Uc106StudentShellAuth.php','CampusPaymentSession.php'] as $p) {
        $copy("$root/intranet-alumne/inc/$p", "$portal/inc/$p");
    }
    $copy("$root/web/inc/PrismaPayUrls.php", "$private/inc/PrismaPayUrls.php");
    file_put_contents("$campus/config.php", <<<'MOODLE'
<?php
$CFG = (object)['wwwroot'=>getenv('FIXTURE_ORIGIN')];
$USER = (object)['id'=>(int)getenv('FIXTURE_ID'),
    'username'=>'student.one', 'suspended'=>getenv('FIXTURE_SUSPENDED')==='1'];
function isloggedin(): bool { return getenv('FIXTURE_AUTH')==='1'; }
function isguestuser(): bool { return getenv('FIXTURE_GUEST')==='1'; }
MOODLE
);
    file_put_contents("$portal/inc/comprovarSessio.php", <<<'LEGACY'
<?php
$configOk = getenv('FIXTURE_LEGACY_AUTH') === '1';
echo '<!-- legacy-session-loaded -->';
LEGACY
);
    file_put_contents("$tmp/run.php", <<<'RUN'
<?php
$_SERVER['HTTP_HOST']=(string)getenv('FIXTURE_HTTP_HOST');
$_SERVER['REQUEST_METHOD']=(string)(getenv('FIXTURE_REQUEST_METHOD') ?: 'GET');
register_shutdown_function(static function (): void {
    $status = http_response_code();
    echo '<!-- fixture-status:' . (is_int($status) ? $status : 200) . ' -->';
    echo '<!-- fixture-moodle-boot:' . (isset($GLOBALS['CFG']) ? 'yes' : 'no') . ' -->';
});
require getenv('FIXTURE_PAGE');
RUN
);
    $env = ['FIXTURE_PAGE'=>"$portal/meus-cursos.php",
        'PRISMA_COURSE_ACCESS_CODE_ROOT'=>$private,
        'PRISMA_CAMPUS_CONFIG_FILE'=>"$campus/config.php",
        'SIF_ENV'=>'development',
        'PRISMA_CAMPUS_EXPECTED_ORIGIN'=>'https://campus-dev.example.test',
        'FIXTURE_ORIGIN'=>'https://campus-dev.example.test',
        'FIXTURE_HTTP_HOST'=>'campus-dev.example.test',
        'FIXTURE_REQUEST_METHOD'=>'GET',
        'FIXTURE_ID'=>'19', 'FIXTURE_AUTH'=>'1','FIXTURE_GUEST'=>'0',
        'FIXTURE_SUSPENDED'=>'0','FIXTURE_LEGACY_AUTH'=>'1',
        'UC107_CONFIRMATION_RECOVERY_ENABLED'=>'0'];
    $render = static function (array $delta=[]) use ($env,$tmp): string {
        $proc = proc_open([PHP_BINARY,'-n',"$tmp/run.php"],
            [1=>['pipe','w'],2=>['pipe','w']],$pipes,null,array_replace(getenv(),$env,$delta));
        if (!is_resource($proc)) throw new RuntimeException('Fixture process');
        $out=stream_get_contents($pipes[1]); $err=stream_get_contents($pipes[2]);
        fclose($pipes[1]);fclose($pipes[2]);$code=proc_close($proc);
        if ($code!==0 || $err!=='') throw new RuntimeException('PHP fixture error: '.$err.' STDOUT: '.substr($out, 0, 650));
        return $out;
    };
    $pass=0;
    $check=static function(bool $ok,string $label)use(&$pass):void {
        if (!$ok) throw new RuntimeException('UC106 shell failed: '.$label);
        ++$pass;
    };
    foreach (['development'=>'campus-dev.example.test',
              'preproduction'=>'campus-pre.example.test',
              'test'=>'campus-test.example.test'] as $envName=>$host) {
        $html=$render(['SIF_ENV'=>$envName,
            'PRISMA_CAMPUS_EXPECTED_ORIGIN'=>'https://'.$host,
            'FIXTURE_ORIGIN'=>'https://'.$host,'FIXTURE_HTTP_HOST'=>$host]);
        $check(str_contains($html,'href="/intranet-alumnes/pagaments-cursos.php"'),
            $envName.' auth navigation');
        $check(!str_contains($html,'legacy-session-loaded'),$envName.' no legacy code');
        $check(!str_contains($html,'js/meus-cursos.js?ver=5.2'),
            $envName.' no PROD AJAX');
        $check(str_contains($html,'js/course-payment.js?ver=uc106-2'),
            $envName.' typed payment adapter');
    }
    // A non-GET request must be rejected before the Moodle bootstrap.
    // Production keeps its historical handler, not this standalone policy.
    foreach (['POST', 'PUT', 'DELETE', 'HEAD'] as $method) {
        $deniedHtml = $render(['FIXTURE_REQUEST_METHOD' => $method]);
        $check(str_contains($deniedHtml, '<!-- fixture-status:405 -->'),
            $method . ' standalone shell returns 405');
        $check(str_contains($deniedHtml, '<!-- fixture-moodle-boot:no -->'),
            $method . ' does not execute Moodle bootstrap');
        $check(!str_contains($deniedHtml, 'href="/intranet-alumnes/pagaments-cursos.php"'),
            $method . ' exposes no payment navigation');
        $check(!str_contains($deniedHtml, 'legacy-session-loaded'),
            $method . ' cannot fall back to legacy session');
        $check(str_contains($deniedHtml, 'Mètode no permès.'),
            $method . ' gets a safe 405 response instead of a login redirect');
        $check(!str_contains($deniedHtml, 'window.location.href = "/login"'),
            $method . ' is not misreported as a login problem');
    }
    $prod=['SIF_ENV'=>'production',
        'PRISMA_CAMPUS_EXPECTED_ORIGIN'=>'https://campus.prisma.cat',
        'FIXTURE_ORIGIN'=>'https://campus.prisma.cat',
        'FIXTURE_HTTP_HOST'=>'campus.prisma.cat'];
    $html=$render($prod);
    $check(str_contains($html,'legacy-session-loaded'),'legacy PROD auth retained');
    $check(str_contains($html,'js/meus-cursos.js?ver=5.2'),'PROD old UI retained');
    $check(str_contains($html,'href="/intranet-alumnes/pagaments-cursos.php"'),
        'PROD new payment navigation retained');
    $html=$render(array_replace($prod,['FIXTURE_LEGACY_AUTH'=>'0']));
    $check(str_contains($html,'window.location.href = "/login"'),
        'Unauthenticated PROD redirects');
    $check(!str_contains($html,'href="/intranet-alumnes/pagaments-cursos.php"'),
        'Unauthenticated PROD no payment navigation');
    foreach ([['FIXTURE_AUTH'=>'0'],['FIXTURE_GUEST'=>'1'],
              ['FIXTURE_SUSPENDED'=>'1'],['FIXTURE_ID'=>'0']] as $delta) {
        $html=$render($delta);
        $check(!str_contains($html,'href="/intranet-alumnes/pagaments-cursos.php"'),
            'Denied Moodle student sees no payment navigation');
        $check(str_contains($html,'<!-- fixture-status:401 -->'),
            'Denied Moodle principal returns 401');
        $check(str_contains($html,'window.location.href = "/login"'),
            'Denied Moodle principal receives same-origin login route');
        $check(!str_contains($html,'legacy-session-loaded'),
            'Denied Moodle principal never falls back to legacy session');
    }
    // A missing root/config, host mismatch or cross-environment origin is
    // service unavailable: a login redirect would trap legitimate students.
    foreach ([['FIXTURE_HTTP_HOST'=>'campus-pre.example.test'],
        ['PRISMA_CAMPUS_CONFIG_FILE'=>"$tmp/absent.php"],
        ['PRISMA_COURSE_ACCESS_CODE_ROOT'=>"$tmp/absent"],
        ['PRISMA_COURSE_ACCESS_CODE_ROOT'=>$portal],
        ['PRISMA_CAMPUS_EXPECTED_ORIGIN'=>'https://campus.prisma.cat']]
        as $delta) {
        $html=$render($delta);
        $check(!str_contains($html,'href="/intranet-alumnes/pagaments-cursos.php"'),
            'Unavailable campus never presents a payment navigation');
        $check(str_contains($html,'<!-- fixture-status:503 -->'),
            'Unavailable campus returns 503, not 401');
        $check(str_contains($html,'Contacta amb secretaria.'),
            'Unavailable campus shows generic Secretary recovery');
        $check(!str_contains($html,'window.location.href = "/login"'),
            'Unavailable campus must not cause an endless login loop');
        $check(!str_contains($html,'legacy-session-loaded'),
            'Unavailable campus never loads legacy session');
    }
    foreach ([' production','production ','LOCAL','local','DEVELOPMENT'] as $unknown) {
        $html=$render(['SIF_ENV'=>$unknown]);
        $check(!str_contains($html,'href="/intranet-alumnes/pagaments-cursos.php"'),
            'Unknown or padded SIF_ENV rejects course navigation');
        $check(!str_contains($html,'legacy-session-loaded'),
            'Unknown or padded SIF_ENV skips production legacy auth');
        $check(str_contains($html,'<!-- fixture-status:503 -->'),
            'Unknown or padded SIF_ENV returns service unavailable');
        $check(str_contains($html,'Contacta amb secretaria.')
            && !str_contains($html,'window.location.href = "/login"'),
            'Unknown environment avoids misleading login fallback');
    }
    $html=$render(array_replace($prod,['SIF_ENV'=>'']));
    $check(str_contains($html,'legacy-session-loaded'),
        'Historically unset PROD SIF_ENV preserves old session shell');
    echo "UC106 student shell: $pass PASS / 0 FAIL (native PHP, synthetic Moodle)\n";
} finally {
    foreach (["$tmp/run.php","$campus/config.php","$portal/meus-cursos.php",
        "$portal/inc/Uc106StudentShellAuth.php","$portal/inc/CampusPaymentSession.php",
        "$portal/inc/comprovarSessio.php","$private/inc/PrismaPayUrls.php"] as $file) {
        if (is_file($file)) unlink($file);
    }
    foreach (["$portal/inc","$private/inc",$portal,$private,$campus,$tmp] as $dir) {
        if (is_dir($dir)) rmdir($dir);
    }
}
