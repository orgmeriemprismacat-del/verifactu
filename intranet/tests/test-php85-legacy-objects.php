<?php
declare(strict_types=1);
// CLI: actual canonical classes, synthetic session bytes; no DB, HTTP, SMTP or Google.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(2); }
$root = dirname(__DIR__);
foreach (['Text', 'Date', 'Usuari', 'Intranet', 'IntranetProva'] as $name) {
    require_once $root . '/app/' . $name . '.php';
}
error_reporting(E_ALL);
set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
    if (!(error_reporting() & $severity)) return true;
    throw new ErrorException($message, 0, $severity, $file, $line);
});
final class Php85UntrustedFixture {
    public static bool $called = false;
    public function __unserialize(array $data): void { self::$called = true; }
}
$passed = 0;
$check = static function (bool $ok, string $label) use (&$passed): void {
    if (!$ok) throw new RuntimeException('FAIL ' . $label);
    ++$passed;
};
$oldObject = static fn (string $class, string $property, mixed $value): string =>
    'O:' . strlen($class) . ':"' . $class . '":1:{' . serialize($property) . serialize($value) . '}';
try {
    $user = new Usuari();
    $user->setUsuari('synthetic-user');
    $user->replaceRols('7|3');
    $bytes = serialize($user);
    foreach ([Intranet::class, IntranetProva::class] as $class) {
        $instance = new $class($bytes);
        $embedded = (new ReflectionProperty($class, 'usuari'))->getValue($instance);
        $check($embedded instanceof Usuari && serialize($embedded) === $bytes, 'same session bytes ' . $class);
        $check(!array_key_exists('dept', (array) $instance), 'unused dept omitted from serialized state');
        $instance->setDepartament('Departament de prova');
        $check($instance->dept instanceof Text && $instance->dept->get() === 'Departament de prova', 'declared dept setter');
        $check((unserialize(serialize($instance), ['allowed_classes' => [$class, Usuari::class, Text::class]]))->dept->get() === 'Departament de prova', 'new object round trip');
        $old = unserialize($oldObject($class, 'dept', new Text('Històric')), ['allowed_classes' => [$class, Text::class]]);
        $check($old instanceof $class && $old->dept->get() === 'Històric', 'legacy public dept key');
        foreach ([null, false, [], '', 'broken', 'b:0;', str_repeat('x', 65537), serialize(new Php85UntrustedFixture())] as $bad) {
            try {
                new $class($bad);
                throw new LogicException('Invalid constructor accepted');
            } catch (RuntimeException $error) {
                $check($error->getCode() === 401, 'invalid constructor rejected');
            }
        }
    }
    $check(!Php85UntrustedFixture::$called, 'untrusted class hook never invoked');
    foreach ([new Date('2026-12-11'), new Text('Text de prova')] as $value) {
        $class = get_class($value);
        $check(!array_key_exists('xxx', (array) $value) && $value->getXXX() === null, 'unused placeholder stays absent');
        $value->setXXX('Prova');
        $check($value->getXXX() instanceof Text && $value->getXXX()->get() === 'Prova', 'matching placeholder getter/setter');
        $old = unserialize($oldObject($class, 'xxx', new Text('Històric')), ['allowed_classes' => [$class, Text::class]]);
        $check($old->getXXX()->get() === 'Històric', 'legacy public xxx key');
    }
} finally { restore_error_handler(); }
echo "PHP85 legacy objects: $passed PASS / 0 FAIL (no DB / no network)\n";
