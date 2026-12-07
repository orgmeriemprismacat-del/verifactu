<?php

declare(strict_types=1);

// Execute the real access adapter with an isolated shared-context double.
// No bootstrap, session storage, SQL, HTTP or SIF request is performed.
$root = dirname(__DIR__);
$dir = sys_get_temp_dir() . '/uc009-access-' . bin2hex(random_bytes(8));
if (!mkdir($dir, 0700)) throw new RuntimeException('Cannot create access fixture');
$originalRoles = getenv('SIF_AEAT_READ_ROLES');
$passed = 0;
try {
    foreach (['SifAeatAccess.php', 'SifAuthenticatedActor.php'] as $file) {
        if (!copy($root . '/' . $file, $dir . '/' . $file)) throw new RuntimeException('Cannot copy access source');
    }
    file_put_contents($dir . '/LegacyInvoiceReadContext.php', <<<'PHP'
<?php
final class AccessFixtureUser {
    public function __construct(private string $id, private array $roles) {}
    public function getUsuari() { return $this->id; }
    public function getRols() { return $this->roles; }
}
final class LegacyInvoiceReadContext {
    public static int $status = 0;
    public static string $page = '';
    public static array $roles = [' viewer '];
    public static array $persisted = [];
    public static function open(string $page): array {
        self::$page = $page;
        if (self::$status) throw new RuntimeException('Synthetic shared-context denial', self::$status);
        return [new AccessFixtureUser('staff-test', self::$roles), (object) ['fixture' => true]];
    }
    public static function persist($user, $intranet): void { self::$persisted = [$user, $intranet]; }
}
PHP
    );
    require $dir . '/SifAeatAccess.php';
    $check = static function (bool $ok, string $label) use (&$passed): void {
        if (!$ok) throw new RuntimeException($label);
        ++$passed;
    };
    $denied = static function (int $expected) use ($check): void {
        try { SifAeatAccess::open(); } catch (RuntimeException $error) {
            $check($error->getCode() === $expected, 'Wrong denial status');
            return;
        }
        throw new RuntimeException('Unexpected access approval');
    };

    putenv('SIF_AEAT_READ_ROLES');
    $denied(403);
    putenv('SIF_AEAT_READ_ROLES= viewer ,ADMIN');
    $context = SifAeatAccess::open();
    $check($context['actor_id'] === 'staff-test', 'Actor not derived from shared context');
    $check($context['roles'] === ['VIEWER'], 'Roles not normalized');
    $check(LegacyInvoiceReadContext::$page === '/sif-registres-aeat.php', 'Wrong menu policy route');
    SifAeatAccess::persist($context);
    $check(LegacyInvoiceReadContext::$persisted === [$context['user'], $context['intranet']], 'Wrong persisted context');

    LegacyInvoiceReadContext::$roles = ['OTHER'];
    $denied(403);
    LegacyInvoiceReadContext::$roles = [];
    $denied(401);
    LegacyInvoiceReadContext::$roles = ['VIEWER'];
    foreach ([401, 403, 503] as $status) {
        LegacyInvoiceReadContext::$status = $status;
        $denied($status);
    }
    LegacyInvoiceReadContext::$status = 0;
    putenv('SIF_AEAT_READ_ROLES= , ');
    $denied(403);

    // The adapter must never inspect a second serialized session representation.
    $_SESSION = ['usuari' => 'not-a-serialized-user'];
    putenv('SIF_AEAT_READ_ROLES=VIEWER');
    $check(SifAeatAccess::open()['actor_id'] === 'staff-test', 'Read stale serialized session');
    echo "UC-009 access adapter: {$passed} PASS / 0 FAIL; shared context doubled, no session/SQL/HTTP\n";
} finally {
    $originalRoles === false ? putenv('SIF_AEAT_READ_ROLES') : putenv('SIF_AEAT_READ_ROLES=' . $originalRoles);
    foreach (['SifAeatAccess.php', 'SifAuthenticatedActor.php', 'LegacyInvoiceReadContext.php'] as $file) {
        if (is_file($dir . '/' . $file)) unlink($dir . '/' . $file);
    }
    rmdir($dir);
}
