<?php

declare(strict_types=1);

// UC-087/069: executable isolated validation of the REAL consent boundary.
// No database, PHP extensions, HMAC, emitter credentials or fiscal writes.
require dirname(__DIR__) . '/src/Exception/SifException.php';
require dirname(__DIR__) . '/src/Service/InvoiceBeforePaymentFiscalConfirmation.php';

use Prisma\Sif\Service\InvoiceBeforePaymentFiscalConfirmation as Confirmation;

$method = new ReflectionMethod(Confirmation::class, 'meaningfulXmlText');
$allowed = [
    'ordinary fiscal name' => 'Escola Sintètica',
    'accents' => 'Société Côte d’Azur',
    'Arabic' => 'جامعة المثال',
    'Cyrillic' => 'Университет',
    'combining mark' => "A\u{0301}ngel",
    'escaped ampersand' => 'A & B',
    'escaped angle brackets' => 'Carrer <Pont>',
    'numeric postal' => '08001',
    'legitimate region' => 'Île-de-France',
    'tab inside text' => "A\tB",
];
$denied = [
    'null' => null,
    'array' => [],
    'blank' => '',
    'ASCII whitespace' => " \t ",
    'NBSP only' => "\u{00A0}",
    'format-only' => "\u{200B}",
    'format embedded' => "A\u{202E}B",
    'NUL embedded' => "A\x00B",
    'U+0001 embedded' => "A\x01B",
    'U+000B embedded' => "A\x0BB",
    'U+FFFE embedded' => "A\u{FFFE}B",
    'U+FFFF embedded' => "A\u{FFFF}B",
    'invalid UTF8' => "A\xC3\x28B",
    'UTF8 surrogate' => "A\xED\xA0\x80B",
];
$passed = 0;
foreach ($allowed as $label => $value) {
    if ($method->invoke(null, $value) !== true) {
        throw new RuntimeException('Valid fiscal text rejected: '.$label);
    }
    ++$passed;
}
foreach ($denied as $label => $value) {
    if ($method->invoke(null, $value) !== false) {
        throw new RuntimeException('XML-invalid fiscal text accepted: '.$label);
    }
    ++$passed;
}
if ($passed !== 24) throw new RuntimeException('UC087 operator XML regression count changed');
echo "UC087 operator recipient XML text: {$passed}/24 PASS\n";
