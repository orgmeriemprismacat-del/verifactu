<?php
declare(strict_types=1);

/** UC-016/PACK: check the live transfer-reference selector without SQL/HTTP. */
$webRoot = dirname(__DIR__);
require_once $webRoot . '/Text.php';
require_once $webRoot . '/PagamentGrupAutomatic.php';

$workingDirectory = getcwd();
$oldInclude = get_include_path();
$temp = sys_get_temp_dir() . '/uc016_group_transfer_' . bin2hex(random_bytes(8));
if (!mkdir($temp, 0700)) throw new RuntimeException('UC016_TRANSFER_TEST_SETUP_FAILED');
file_put_contents($temp . '/Template.php', <<<'PHPSTUB'
<?php
class Template {
    public function getTemplate_Web_Pagaments_PagamentAmbTransferencies($vista, $type): string {
        return $type === 'P' ? 'PACK:[CODI]' : 'GROUP:[CODI]-[MES]';
    }
}
PHPSTUB
);
$checks = 0;
$assert = static function (bool $ok, string $label) use (&$checks): void {
    if (!$ok) throw new RuntimeException('UC016_TRANSFER_TEST_FAILED: ' . $label);
    ++$checks;
};
$class = new ReflectionClass(PagamentGrupAutomatic::class);
$make = static function (array $fields) use ($class): object {
    $subject = $class->newInstanceWithoutConstructor();
    foreach ($fields as $name => $value) $class->getProperty($name)->setValue($subject, $value);
    return $subject;
};
$invoke = static function (object $subject): array {
    $warnings = [];
    set_error_handler(static function (int $code, string $message) use (&$warnings): bool {
        $warnings[] = $message;
        return true;
    });
    try {
        $text = (new ReflectionMethod($subject, '__mostrarPagamentTransferencia'))->invoke($subject, 1);
    } finally {
        restore_error_handler();
    }
    return [$text, $warnings];
};
try {
    set_include_path($temp . PATH_SEPARATOR . $oldInclude);
    if (!chdir($temp)) throw new RuntimeException('UC016_TRANSFER_TEST_DIR_FAILED');

    [$pack, $warnings] = $invoke($make(['tipusInsc' => 'P', 'codi' => new Text('PACK-12')]));
    $assert($pack === 'PACK:PACK-12', 'PACK uses its code without nonexistent month');
    $assert($warnings === [], 'PACK transfer has no PHP warnings');

    [$group, $warnings] = $invoke($make([
        'tipusInsc' => 'G', 'curs' => new Text('ABCD'), 'mes' => new Text('03')
    ]));
    $assert($group === 'GROUP:ABCD-03', 'GRUP retains course and month reference');
    $assert($warnings === [], 'GRUP transfer has no PHP warnings');

    try {
        $invoke($make(['tipusInsc' => 'P', 'codi' => null]));
        $missingPackRejected = false;
    } catch (RuntimeException $e) {
        $missingPackRejected = $e->getMessage() === 'PACK_TRANSFER_REFERENCE_NOT_AVAILABLE';
    }
    $assert($missingPackRejected, 'missing PACK reference fails closed');

    try {
        $invoke($make(['tipusInsc' => 'G', 'curs' => new Text('ABCD'), 'mes' => null]));
        $missingGroupRejected = false;
    } catch (Exception $e) {
        $missingGroupRejected = $e->getCode() === 2412;
    }
    $assert($missingGroupRejected, 'missing GRUP month retains existing refusal');

    echo "PASS UC016 GRUP/PACK transfer selector: " . $checks . " assertions, no DB/HTTP\n";
} finally {
    set_include_path($oldInclude);
    if ($workingDirectory !== false) chdir($workingDirectory);
    if (is_file($temp . '/Template.php')) unlink($temp . '/Template.php');
    if (is_dir($temp)) rmdir($temp);
}
