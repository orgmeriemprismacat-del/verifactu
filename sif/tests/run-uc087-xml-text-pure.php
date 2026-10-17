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
    'embedded zero-width in name' => "Jo\u{200B}an",
    'embedded bidi override in name' => "Jo\u{202E}an",
    'embedded BOM in address' => "Carrer\u{FEFF} 12",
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
// A province abroad is optional, but a SUPPLIED value must be XML-safe.
// These cases are run against the same pure predicate the factory invokes.
$optionalAllowed = [
    'null foreign province' => null,
    'empty foreign province' => '',
    'accented foreign province' => 'Île-de-France',
];
$optionalBlocked = [
    'NBSP-only supplied province' => "\u{00A0}",
    'zero-width supplied province' => "\u{200B}",
    'XML NUL in supplied province' => "Par\x00is",
    'XML U+FFFE in supplied province' => "Par\u{FFFE}is",
];
foreach ($optionalAllowed as $label => $value) {
    if (!Guard::isAbsentOrMeaningful($value)) {
        throw new RuntimeException('UC087 rejected optional province: ' . $label);
    }
    ++$passes;
}
foreach ($optionalBlocked as $label => $value) {
    if (Guard::isAbsentOrMeaningful($value)) {
        throw new RuntimeException('UC087 admitted malformed optional province: ' . $label);
    }
    ++$passes;
}
if ($passes !== 35) {
    throw new RuntimeException('UC087 XML text test count changed');
}
echo "UC087 XML text guard: {$passes}/35 PASS, 0 FAIL\n";
