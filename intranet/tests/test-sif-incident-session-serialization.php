<?php
declare(strict_types=1);
/**
 * Offline regression: safe deserialization of the UC-008 incident actor.
 * Uses synthetic identity classes, never sessions, DB, HTTP or credentials.
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(2); }
final class Text
{
    public function __construct(private string $value) {}
    public function get(): string { return $this->value; }
}
class Usuari
{
    private ?Text $user = null;
    private array $roles = [];
    private mixed $optional = null;
    public function __construct(?string $name = null, array $roles = [])
    {
        if ($name !== null) $this->user = new Text($name);
        $this->roles = $roles;
    }
    public function getUsuari(): ?Text { return $this->user; }
    public function getRols(): array { return $this->roles; }
    public function putOptional(mixed $value): void { $this->optional = $value; }
}
class UntrustedWakeup
{
    public function __wakeup(): void { $GLOBALS['unsafe_wakeup_ran'] = true; }
}
require_once dirname(__DIR__) . '/app/SifAuthenticatedActor.php';
$errors = [];
$checks = 0;
$assert = static function (string $name, bool $ok) use (&$errors, &$checks): void {
    ++$checks;
    if (!$ok) $errors[] = $name;
};
$valid = serialize(new Usuari('auditor_dev', ['3', '7']));
try {
    [$actor, $roles] = SifAuthenticatedActor::fromUser(
        SifAuthenticatedActor::fromSerializedSession($valid)
    );
    $assert('valid_legacy_session', $actor === 'auditor_dev' && $roles === ['3', '7']);
} catch (Throwable) { $assert('valid_legacy_session', false); }
foreach ([
    'non_string' => [],
    'empty' => '',
    'malformed' => 'unserialized-invalid',
    'oversized' => str_repeat('x', 65537),
    'unexpected_root_class' => serialize(new UntrustedWakeup()),
] as $name => $payload) {
    $rejected = false;
    try { SifAuthenticatedActor::fromSerializedSession($payload); }
    catch (RuntimeException $e) { $rejected = $e->getCode() === 401; }
    $assert($name, $rejected);
}
$nested = new Usuari('auditor_dev', ['7']);
$nested->putOptional(new UntrustedWakeup());
$GLOBALS['unsafe_wakeup_ran'] = false;
try {
    $sessionUser = SifAuthenticatedActor::fromSerializedSession(serialize($nested));
    [$name, $roleSet] = SifAuthenticatedActor::fromUser($sessionUser);
    $assert('unexpected_nested_class_is_inert',
        $name === 'auditor_dev' && $roleSet === ['7'] && !$GLOBALS['unsafe_wakeup_ran']);
} catch (Throwable) { $assert('unexpected_nested_class_is_inert', false); }
$assert('unexpected_root_class_has_no_wakeup', !$GLOBALS['unsafe_wakeup_ran']);
try {
    SifAuthenticatedActor::fromUser(
        SifAuthenticatedActor::fromSerializedSession(serialize(new Usuari('no_role')))
    );
    $assert('missing_roles_rejected', false);
} catch (RuntimeException $e) { $assert('missing_roles_rejected', $e->getCode() === 401); }
$controllers = [
    dirname(__DIR__) . '/app/ajax/sif/sifIncidents.php',
    dirname(__DIR__) . '/app/ajax/sif/sifPanelLaunch.php',
];
foreach ($controllers as $path) {
    $source = is_file($path) ? file_get_contents($path) : false;
    $assert('controller_uses_checked_decode_' . basename($path),
        is_string($source)
        && str_contains($source, 'SifAuthenticatedActor::fromSerializedSession($_SESSION[\'usuari\'])')
        && !preg_match('/(?<!:)\bunserialize\s*\(/', $source));
}
echo json_encode([
    'audit' => 'INTRA_UC008_TYPED_SESSION_V1',
    'status' => $errors === [] ? 'PASS' : 'FAIL',
    'checks' => $checks,
    'failed' => $errors,
    'limits' => 'Synthetic class fixture only; not HTTP, auth, CSRF, PHP-FPM or SIF integration.',
], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), "\n";
exit($errors === [] ? 0 : 1);
