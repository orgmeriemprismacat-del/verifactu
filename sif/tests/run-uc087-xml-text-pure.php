<?php

declare(strict_types=1);

// UC-087: pure XML 1.0 character + meaningful Unicode contract.
// Does not access PDO, AEAT, checkout, flags or real recipient data.
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Service\FiscalTextXmlGuard as Guard;

$allowed = [
    'ordinary' => 'Joan Garcia',
    'accented name' => 'Société Côte d’Azur',
    'Catalan address' => 'Carrer Àngel, 12',
    'Arabic name' => 'محمد أحمد',
    'Cyrillic' => 'София Иванова',
    'combining accents' => "Jo\u{0301}an",
    'XML escapable text' => 'A & B <C>',
    'valid tab inside text' => "A\tB",
    'valid CR inside text' => "A\rB",
    'valid LF inside text' => "A\nB",
    'numeric postal code' => '08001',
];
$blocked = [
    'null' => null,
    'numeric' => 123,
    'empty' => '',
    'whitespace' => " \t ",
    'NBSP only' => "\u{00A0}",
    'em space only' => "\u{2003}",
    'zero-width only' => "\u{200B}",
    'nul embedded' => "Jo\x00an",
    'U+0001 embedded' => "Jo\x01an",
    'vertical tab embedded' => "Jo\x0Ban",
    'U+FFFE embedded' => "Jo\u{FFFE}an",
    'U+FFFF embedded' => "Jo\u{FFFF}an",
    'invalid UTF-8' => "Jo\xC3\x28an",
    'UTF-8 surrogate' => "Jo\xED\xA0\x80an",
];

$passes = 0;
foreach ($allowed as $label => $value) {
    if (!Guard::hasMeaningfulXmlCharacters($value)) {
        throw new RuntimeException('UC087 XML safe text rejected: ' . $label);
    }
    ++$passes;
}
foreach ($blocked as $label => $value) {
    if (Guard::hasMeaningfulXmlCharacters($value)) {
        throw new RuntimeException('UC087 XML unsafe text admitted: ' . $label);
    }
    ++$passes;
}
if ($passes !== 25) {
    throw new RuntimeException('UC087 XML text test count changed');
}
echo "UC087 XML text guard: {$passes}/25 PASS, 0 FAIL\n";
