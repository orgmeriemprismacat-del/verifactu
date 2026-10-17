<?php
declare(strict_types=1);

/**
 * UC106 + UC107: render the actual student payment page with synthetic
 * Moodle/WEB dependencies to verify that OFF means no UC107 browser client.
 * No MySQL, Moodle, HTTP, HMAC or real student data. php -n compatible.
 */
$source = dirname(__DIR__) . '/pagaments-cursos.php';
$root = sys_get_temp_dir() . '/uc106-v2-client-' . bin2hex(random_bytes(8));
$portal = $root . '/portal';
$private = $root . '/private';
foreach ([$root, $portal, $portal . '/inc', $private, $private . '/inc'] as $path) {
    if (!mkdir($path, 0700)) throw new RuntimeException('Cannot create isolated fixture');
}
$write = static function (string $path, string $content): void {
    if (file_put_contents($path, $content) !== strlen($content)) {
        throw new RuntimeException('Cannot create isolated fixture');
    }
};
$pass = 0;
$check = static function (bool $condition, string $label) use (&$pass): void {
    if (!$condition) throw new RuntimeException('UC106 fixture failed: ' . $label);
    ++$pass;
};
try {
    $write($portal . '/pagaments-cursos.php', file_get_contents($source));
    $write($portal . '/inc/CampusPaymentSession.php', <<<'STUB'
<?php
final class CampusPaymentSession {
    public static function principal(): array {
        if (getenv('FIXTURE_AUTH') !== '1') throw new RuntimeException('DENIED', 401);
        return ['origin' => 'https://campus-dev.example.test',
            'user_id' => '19', 'username' => 'learner.19'];
    }
}
STUB
);
    // Unreachable placeholder files test the genuine PHP page's dependency check.
    foreach (['CourseCheckoutToken.php', 'inc/ExistingCoursePaymentAccess.php',
              'inc/PrismaPayUrls.php', 'inc/WebDatabaseConfig.php'] as $path) {
        $write($private . '/' . $path, "<?php\n");
    }
    $write($private . '/inc/Uc106VerifiedCampusAccess.php', <<<'STUB'
<?php
class FixtureCourseDatabase { public function close(): void {} }
final class ExistingCoursePaymentAccess {
    public static function connect(): FixtureCourseDatabase { return new FixtureCourseDatabase(); }
    public static function assertPayable(array $row): void {
        if (getenv('FIXTURE_PAID') === '1') throw new RuntimeException('ALREADY_PAID');
    }
    public static function idpag(string $id): string { return $id; }
    public static function balanceState(array $row): string {
        return getenv('FIXTURE_PAID') === '1' ? 'NO_PENDING_AMOUNT' : 'PENDING';
    }
}
final class PrismaPayUrls {
    public static function base(): string { return 'https://pay-dev.prisma.cat'; }
}
final class Uc106VerifiedCampusAccess {
    public static function courses(FixtureCourseDatabase $db, array $principal): array {
        if (getenv('FIXTURE_NO_COURSE') === '1') return [];
        return [['ID'=>'101','IDPAG'=>'201','CURS'=>'Curs verificat',
            'MES'=>'10','ANY'=>'2026','INSC CURS'=>'0',
            'TIPUS_INSC'=>'I','IDPAG_UNIQUE'=>'1']];
    }
}
STUB
);
    $write($root . '/run.php', <<<'STUB'
<?php
if (getenv('FIXTURE_HAVE_SESSKEY') === '1') {
    function sesskey(): string { return (string)getenv('FIXTURE_SESSKEY'); }
}
$_SERVER['REQUEST_METHOD'] = getenv('FIXTURE_METHOD') ?: 'GET';
require getenv('FIXTURE_PAGE');
STUB
);
    $env = [
        'PRISMA_COURSE_ACCESS_CODE_ROOT' => $private,
        'FIXTURE_PAGE' => $portal . '/pagaments-cursos.php',
        'FIXTURE_AUTH' => '1', 'FIXTURE_HAVE_SESSKEY' => '1',
        'FIXTURE_SESSKEY' => 'fixture-session-key',
        'FIXTURE_METHOD' => 'GET', 'FIXTURE_PAID' => '0',
        'UC107_CONFIRMATION_RECOVERY_ENABLED' => '0',
    ];
    $render = static function (array $changes = []) use ($root, $env): array {
        $child = array_replace($env, $changes);
        // Replace env for the subprocess; no production host or real DB state.
        $proc = proc_open([PHP_BINARY, '-n', $root . '/run.php'],
            [1=>['pipe','w'], 2=>['pipe','w']], $pipes, null,
            array_replace(getenv(), $child));
        if (!is_resource($proc)) throw new RuntimeException('Unable to start fixture');
        $out = stream_get_contents($pipes[1]);
        $err = stream_get_contents($pipes[2]);
        fclose($pipes[1]); fclose($pipes[2]);
        $exit = proc_close($proc);
        if ($exit !== 0 || $err !== '') {
            throw new RuntimeException('Synthetic page crashed: ' . $err);
        }
        return [$out, $err];
    };
    [$html] = $render();
    $check(str_contains($html,'js/course-payment.js'),'OFF retains UC106 payment client');
    $check(!str_contains($html,'js/course-confirmation.js'),'OFF must not load UC107 client');
    $check(!str_contains($html,'data-uc107-confirmation="1"'),'OFF must not expose UC107 control');
    $check(str_contains($html,'data-idpag="201"'),'OFF retains existing unpaid enrollment');
    $check(str_contains($html,'data-uc107-sesskey=""'),'OFF does not emit CSRF value');
    $check(str_contains($html,'Per recuperar un comprovant segur, contacta amb secretaria.'),
        'OFF instructs Secretary recovery, never promises a disabled portal option');
    $check(!str_contains($html,'Pots continuar el pagament o recuperar el comprovant segur'),
        'OFF hides the self-service confirmation promise');
    [$html] = $render(['UC107_CONFIRMATION_RECOVERY_ENABLED'=>'1']);
    $check(str_contains($html,'js/course-confirmation.js'),'ON can load UC107 client');
    $check(str_contains($html,'data-uc107-confirmation="1"'),'ON offers verified original enrollment');
    $check(str_contains($html,'data-uc107-sesskey="fixture-session-key"'),'ON receives session CSRF');
    $check(str_contains($html,'data-idpag="201"'),'ON keeps payment option');
    $check(str_contains($html,'Pots continuar el pagament o recuperar el comprovant segur'),
        'ON advertises the authorized recovery option');
    [$html] = $render(['UC107_CONFIRMATION_RECOVERY_ENABLED'=>'1',
        'FIXTURE_HAVE_SESSKEY'=>'0']);
    $check(!str_contains($html,'js/course-confirmation.js'),'missing Moodle sesskey API hides UC107 JS');
    $check(!str_contains($html,'data-uc107-confirmation="1"'),'missing sesskey hides UC107 button');
    $check(str_contains($html,'Per recuperar un comprovant segur, contacta amb secretaria.'),
        'missing sesskey also uses the Secretary recovery message');
    [$html] = $render(['UC107_CONFIRMATION_RECOVERY_ENABLED'=>'1',
        'FIXTURE_SESSKEY'=>'']);
    $check(!str_contains($html,'js/course-confirmation.js'),'empty sesskey hides UC107 JS');
    $check(!str_contains($html,'data-uc107-confirmation="1"'),'empty sesskey hides UC107 button');
    [$html] = $render(['UC107_CONFIRMATION_RECOVERY_ENABLED'=>'1','FIXTURE_PAID'=>'1']);
    $check(str_contains($html,'js/course-confirmation.js'),'paid course still recovers UC107');
    $check(str_contains($html,'data-uc107-confirmation="1"'),'paid original ID still confirms');
    $check(!str_contains($html,'data-idpag="201"'),'paid course never offers new payment');
    [$html] = $render(['UC107_CONFIRMATION_RECOVERY_ENABLED'=>'1','FIXTURE_NO_COURSE'=>'1']);
    $check(!str_contains($html,'data-uc107-confirmation="1"'),'no attested course no UC107 control');
    $check(str_contains($html,'No hi ha matrícules vinculades'),'absent verified binding fail-closed');
    [$html] = $render(['UC107_CONFIRMATION_RECOVERY_ENABLED'=>'1','FIXTURE_AUTH'=>'0']);
    $check(!str_contains($html,'js/course-confirmation.js'),'unauthenticated page never loads UC107');
    $check(!str_contains($html,'data-idpag="201"'),'unauthenticated page never exposes IDPAG');
    [$html] = $render(['UC107_CONFIRMATION_RECOVERY_ENABLED'=>'1','FIXTURE_METHOD'=>'POST']);
    $check(!str_contains($html,'js/course-confirmation.js'),'non-GET page cannot render UC107');
    $check(!str_contains($html,'data-idpag="201"'),'non-GET page cannot render payment');
    echo "UC106 UC107 conditional script render: $pass PASS / 0 FAIL (synthetic PHP, no Moodle/DB/HTTP)\n";
} finally {
    foreach (glob($root . '/portal/inc/*') ?: [] as $file) unlink($file);
    foreach (glob($root . '/private/inc/*') ?: [] as $file) unlink($file);
    foreach (glob($root . '/private/*') ?: [] as $file) if (is_file($file)) unlink($file);
    foreach (glob($root . '/portal/*') ?: [] as $file) if (is_file($file)) unlink($file);
    unlink($root . '/run.php');
    rmdir($root . '/portal/inc');
    rmdir($root . '/private/inc');
    rmdir($root . '/portal');
    rmdir($root . '/private');
    rmdir($root);
}
