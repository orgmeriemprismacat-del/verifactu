<?php

declare(strict_types=1);

// UC069/UC087: exact AEAT character limits without mbstring, network, database
// or any live invoice. Run with php -n to exercise the fallback path.
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Aeat\FiscalMapper;
use Prisma\Sif\Exception\SifException;

$mapper = new FiscalMapper();
$method = new ReflectionMethod(FiscalMapper::class, 'textLength');
$passed = 0;

$accept = static function (string $name, string $value, int $max) use ($method, $mapper, &$passed): void {
    $method->invoke($mapper, $value, $max, 'UC069 synthetic recipient');
    ++$passed;
    echo "PASS allows {$name}\n";
};
$reject = static function (string $name, string $value, int $max) use ($method, $mapper, &$passed): void {
    try {
        $method->invoke($mapper, $value, $max, 'UC069 synthetic recipient');
    } catch (SifException $e) {
        if ($e->getCode() !== 422) throw $e;
        ++$passed;
        echo "PASS rejects {$name}\n";
        return;
    }
    throw new RuntimeException('AEAT character check accepted ' . $name);
};

$accept('exact 120 accented codepoints', str_repeat('À', 120), 120);
$accept('exact 120 ASCII codepoints', str_repeat('A', 120), 120);
$accept('one accented codepoint', 'À', 1);
$reject('121 accented codepoints', str_repeat('À', 121), 120);
$reject('121 ASCII codepoints', str_repeat('A', 121), 120);
$reject('malformed UTF-8', "\xFF", 120);

echo "{$passed}/6 PASS (FiscalMapper private length boundary, no mbstring or DB)\n";
exit($passed === 6 ? 0 : 1);
