<?php
declare(strict_types=1);
// CLI only; synthetic sessions, no DB, HTTP, credentials or application login.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(2); }
require_once dirname(__DIR__) . '/app/Text.php';
require_once dirname(__DIR__) . '/app/Usuari.php';
require_once dirname(__DIR__) . '/app/SifAuthenticatedActor.php';
error_reporting(E_ALL);
set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
    throw new ErrorException($message, 0, $severity, $file, $line);
});
$previous = getenv('INTRA_RBAC_NORMALIZED_READ_WRITE_ENABLED');
$passed = 0;
$check = static function (bool $ok, string $label) use (&$passed): void {
    if (!$ok) throw new RuntimeException('FAIL ' . $label);
    ++$passed;
};
try {
    putenv('INTRA_RBAC_NORMALIZED_READ_WRITE_ENABLED');
    $property = new ReflectionProperty(Usuari::class, 'rols');
    foreach ([
        [null, 'SECRETARIA', 0], [[], 'SECRETARIA', 0], ['SECRETARIA', 'SECRETARIA', 0],
        [[2 => 'SECRETARIA'], 'SECRETARIA', 0], [['SECRETARIA'], null, 0],
        [['SECRETARIA'], [], 0], [['SECRETARIA'], '', 0], [['SECRETARIA'], 'SECRETARIA', 1],
        [['SECRETARIA'], 'ADMIN', 0], [['SECRETARIA', 'TUTOR'], 'ADMIN|TUTOR', 1],
        [['SECRETARIA', 'TUTOR'], 'ADMIN|COMPTABILITAT', 0], [[7], '7', 1],
        [['SECRETARIA'], 'secretaria', 0], [['SECRETARIA'], 'SECRETARIA|ADMIN', 1],
    ] as $i => [$roles, $page, $expected]) {
        $user = new Usuari();
        $property->setValue($user, $roles);
        $check($user->tePermisVisualitzacio($page) === $expected, 'legacy ACL fixture ' . $i);
    }
    $user = new Usuari();
    $user->setUsuari('synthetic-user');
    $user->setHashPass('synthetic-session-value');
    $user->replaceRols('SECRETARIA|TUTOR|SECRETARIA');
    $bytes = serialize($user);
    $decoded = SifAuthenticatedActor::fromSerializedSession($bytes);
    $check(serialize($decoded) === $bytes, 'session round trip preserves bytes');
    $check($decoded->getRols() === ['SECRETARIA', 'TUTOR'], 'role refresh preserves order and removes duplicates');
    $check($decoded->tePermisVisualitzacio('TUTOR') === 1, 'existing session permission');
    $decoded->replaceRols('SECRETARIA');
    $check($decoded->tePermisVisualitzacio('TUTOR') === 0, 'revoked role stays revoked');
    $check($decoded->tePermisVisualitzacio('SECRETARIA') === 1, 'retained role stays permitted');
    $decoded->replaceRols(null);
    $check($decoded->tePermisVisualitzacio('SECRETARIA') === 0, 'empty role refresh denies');
    $check(array_keys((array) $decoded) === array_map(static fn ($n) => "\0Usuari\0" . $n,
        ['usuari', 'hashPasword', 'nom', 'cognoms', 'departament', 'rols', 'menuExt']),
        'serialized property schema unchanged');
} finally {
    putenv($previous === false ? 'INTRA_RBAC_NORMALIZED_READ_WRITE_ENABLED'
        : 'INTRA_RBAC_NORMALIZED_READ_WRITE_ENABLED=' . $previous);
    restore_error_handler();
}
echo "PHP85 legacy session boundaries: $passed PASS / 0 FAIL (no DB / no network)\n";
