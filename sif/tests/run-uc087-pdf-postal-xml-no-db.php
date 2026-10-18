<?php

declare(strict_types=1);

// UC-087 / UC-078: the actual PDF renderer's read-only postal guard.
// No PDF/QR engine instance, PDO, filesystem writes or environment flags.
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\VerifactuFiscalPdfRenderer as PdfRenderer;

$renderer = (new ReflectionClass(PdfRenderer::class))->newInstanceWithoutConstructor();
$guard = new ReflectionMethod(PdfRenderer::class, 'assertRecipientDocumentRequirements');
$checks = 0;
$valid = static function (string $label, string $type, array $billing) use ($guard, $renderer, &$checks): void {
    $guard->invoke($renderer, $type, $billing);
    ++$checks;
    echo "PASS PDF recipient: {$label}\n";
};
$invalid = static function (string $label, string $type, array $billing) use ($guard, $renderer, &$checks): void {
    try {
        $guard->invoke($renderer, $type, $billing);
    } catch (SifException $error) {
        if ($error->getCode() !== 409) throw $error;
        ++$checks;
        echo "PASS PDF reject: {$label}\n";
        return;
    }
    throw new RuntimeException('PDF accepted XML-invalid recipient: '.$label);
};
$base = [
    'name' => 'Client Example', 'nif' => '12345678Z',
    'address' => 'Carrer Àngel 12', 'cp' => '08001', 'city' => 'Barcelona',
    'province' => 'Barcelona', 'country' => 'ES',
];
$valid('ES complete address', 'F1', $base);
$accented = $base;
$accented['name'] = 'Société & Associats';
$accented['address'] = 'Carrer <Pont>';
$valid('escapable and accented text', 'F1', $accented);
$foreign = $base;
$foreign['country'] = 'FR';
unset($foreign['province']);
$valid('foreign province absent', 'F1', $foreign);
$foreign['province'] = null;
$valid('foreign province null', 'F1', $foreign);
$foreign['province'] = '';
$valid('foreign province blank', 'F1', $foreign);
$foreign['province'] = 'Île-de-France';
$valid('foreign province accented', 'F1', $foreign);
$valid('F2 postal exception', 'F2', []);

foreach (['name', 'address', 'cp', 'city', 'country'] as $field) {
    foreach ([
        'missing' => null,
        'invisible' => "\u{00A0}",
        'U+FFFE' => "A\u{FFFE}B",
        'U+FFFF' => "A\u{FFFF}B",
    ] as $label => $wrong) {
        $data = $base;
        if ($label === 'missing') unset($data[$field]);
        else $data[$field] = $wrong;
        $invalid($field . ': ' . $label, 'F1', $data);
    }
}
foreach ([
    'missing' => null, 'invisible' => "\u{200B}",
    'U+FFFE' => "Bar\u{FFFE}celona",
] as $label => $wrong) {
    $data = $base;
    if ($label === 'missing') unset($data['province']);
    else $data['province'] = $wrong;
    $invalid('ES province '.$label, 'F1', $data);
}
foreach (["\u{200B}", "Par\u{FFFE}is", "Par\u{FFFF}is"] as $index => $bad) {
    $data = $foreign;
    $data['province'] = $bad;
    $invalid('foreign supplied province '.$index, 'F1', $data);
}
// Regression: the original PDF guard accepted Cf format controls embedded
// inside otherwise visible text. Match the canonical frozen XML text guard.
foreach ([
    'name' => "Cli\u{200B}ent",
    'address' => "Carrer\u{202E} 12",
    'city' => "Bar\u{FEFF}celona",
    'province' => "Bar\u{200D}celona",
] as $field => $spoofed) {
    $data = $base;
    $data[$field] = $spoofed;
    $invalid('embedded Cf in ' . $field, 'F1', $data);
}
$foreignCf = $foreign;
$foreignCf['province'] = "Par\u{202E}is";
$invalid('embedded Cf in optional foreign province', 'F1', $foreignCf);
if ($checks !== 38) throw new RuntimeException('UC087 PDF postal fixture count changed');
echo "UC087 PDF recipient XML no-DB: {$checks}/38 PASS\n";
