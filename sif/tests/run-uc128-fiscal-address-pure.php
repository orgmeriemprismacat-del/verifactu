<?php
declare(strict_types=1);

/**
 * UC-128 signed PAY -> SIF boundary. No PDO, HTTP, Redsys or secrets.
 * The acceptance of a real order/recipient is covered separately by UC-069/112.
 * Province validation is implemented in UC-128 PR #945, not yet in main. Do not infer a foreign-recipient/AEAT release.
 */
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\CourseBillingConfirmationPolicy;

$billing = [
    'name' => 'Escola de prova', 'nif' => 'B12345678',
    'address' => 'Carrer de Prova 10', 'cp' => '08001',
    'city' => 'Barcelona', 'province' => 'Barcelona',
    'country' => 'ES', 'email' => 'factura@example.org',
];
$payer = [
    'name' => 'Persona pagadora', 'document' => '12345678Z',
    'source' => 'PAY_CHECKOUT_DECLARED',
];
$input = [
    'billing' => $billing,
    'payer' => $payer,
    'confirmed_at' => gmdate('Y-m-d\TH:i:s\Z'),
];
$passed = 0;

function uc128SifCheck(bool $valid, string $name): void
{
    global $passed;
    if (!$valid) throw new RuntimeException('UC128 SIF FAIL: ' . $name);
    $passed++;
}
function uc128SifReject(callable $callback, string $name): void
{
    try {
        $callback();
    } catch (SifException $e) {
        uc128SifCheck(true, $name);
        return;
    }
    throw new RuntimeException('UC128 SIF accepted invalid data: ' . $name);
}
function uc128SifWithBilling(array $input, array $overrides): array
{
    return array_replace($input, ['billing' => array_replace($input['billing'], $overrides)]);
}

foreach (["\u{00A0}\u{00A0}", "\u{200B}\u{200B}", "\u{E000}\u{E000}", "\u{0378}\u{0378}"] as $badPayerName) {
    $invalidPayer = $input;
    $invalidPayer['payer']['name'] = $badPayerName;
    uc128SifReject(static fn () => CourseBillingConfirmationPolicy::normalize($invalidPayer),
        'Invisible-only declared payer is not a valid fiscal checkout declaration');
}

foreach (["Persona\u{200B}Pagadora", "Persona\u{202E}Pagadora",
          "Persona\u{FFFE}Pagadora"] as $spoofedPayer) {
    $malformed = $input;
    $malformed['payer']['name'] = $spoofedPayer;
    uc128SifReject(static fn () => CourseBillingConfirmationPolicy::normalize($malformed),
        'Signed SIF rejects embedded invisible and XML-invalid payer names');
}
$confirmed = CourseBillingConfirmationPolicy::normalize($input);
uc128SifCheck($confirmed['billing'] === $billing && $confirmed['payer'] === $payer,
    'Spanish confirmed receiver and separate payer');
$lower = CourseBillingConfirmationPolicy::normalize(uc128SifWithBilling($input, ['country' => 'es']));
uc128SifCheck($lower['billing']['country'] === 'ES',
    'Normalize lowercase Spanish country before province guard');

uc128SifReject(static fn () => CourseBillingConfirmationPolicy::normalize(
    uc128SifWithBilling($input, ['province' => ''])), 'Reject missing ES province');
uc128SifReject(static fn () => CourseBillingConfirmationPolicy::normalize(
    uc128SifWithBilling($input, ['province' => '   '])), 'Reject blank ES province');
uc128SifReject(static fn () => CourseBillingConfirmationPolicy::normalize(
    uc128SifWithBilling($input, ['province' => null])), 'Reject non-string ES province');

foreach (["\u{00A0}", "\u{2003}", "\u{202F}", "\xFF"] as $blankOrMalformed) {
    uc128SifReject(static fn () => CourseBillingConfirmationPolicy::normalize(
        uc128SifWithBilling($input, ['province' => $blankOrMalformed])),
        'Unicode-whitespace or malformed UTF-8 cannot identify an ES province');
}

// Format-only Unicode is not a visible confirmed fiscal address.
foreach (["\u{200B}", "\u{202E}", "\u{FEFF}"] as $formatOnly) {
    uc128SifReject(static fn () => CourseBillingConfirmationPolicy::normalize(
        uc128SifWithBilling($input, ['province' => $formatOnly])),
        'Reject invisible-only ES province');
    foreach (['name', 'address', 'cp', 'city'] as $field) {
        uc128SifReject(static fn () => CourseBillingConfirmationPolicy::normalize(
            uc128SifWithBilling($input, [$field => $formatOnly])),
            'Reject invisible-only mandatory ' . $field);
    }
}

// UC-069 category parity: valid Unicode private-use and unassigned codepoints
// are not visible names/addresses even though they are not whitespace/Cf.
foreach (["\u{E000}", "\u{0378}"] as $nonVisible) {
    uc128SifReject(static fn () => CourseBillingConfirmationPolicy::normalize(
            uc128SifWithBilling($input, ['province' => $nonVisible])), 'Reject Unicode category C-only ES province');
    foreach (['name', 'address', 'cp', 'city'] as $field) {
        uc128SifReject(static fn () => CourseBillingConfirmationPolicy::normalize(
                uc128SifWithBilling($input, [$field => $nonVisible])), 'Reject Unicode category C-only ' . $field);
    }
}

foreach (['name', 'address', 'cp', 'city'] as $requiredField) {
    uc128SifReject(static fn () => CourseBillingConfirmationPolicy::normalize(
        uc128SifWithBilling($input, [$requiredField => "\u{00A0}\u{00A0}"])),
        'Whitespace cannot satisfy mandatory ' . $requiredField);
}
$human = uc128SifWithBilling($input, ['name' => 'Associació Àgora', 'province' => 'Àlaba / Araba']);
uc128SifCheck(CourseBillingConfirmationPolicy::normalize($human)['billing'] === $human['billing'],
    'Real accented names and fiscal province are preserved');

// SIF must count the same Unicode code points as PAY/HTML/XML, even on php -n.
$unicodeProvince = str_repeat('À', 100);
$unicodeName = str_repeat('À', 150);
uc128SifCheck(CourseBillingConfirmationPolicy::normalize(uc128SifWithBilling(
    $input, ['province' => $unicodeProvince]))['billing']['province'] === $unicodeProvince,
    '100 accented province characters survive signed boundary');
uc128SifReject(static fn () => CourseBillingConfirmationPolicy::normalize(uc128SifWithBilling(
    $input, ['province' => str_repeat('À', 101)])), '101 province codepoints fail');
uc128SifCheck(CourseBillingConfirmationPolicy::normalize(uc128SifWithBilling(
    $input, ['name' => $unicodeName]))['billing']['name'] === $unicodeName,
    '150 accented recipient-name characters survive signed boundary');
uc128SifReject(static fn () => CourseBillingConfirmationPolicy::normalize(uc128SifWithBilling(
    $input, ['name' => str_repeat('À', 151)])), '151 recipient-name codepoints fail');
uc128SifReject(static fn () => CourseBillingConfirmationPolicy::normalize(uc128SifWithBilling(
    $input, ['name' => 'À'])), 'One multibyte recipient name is only one codepoint');
uc128SifCheck(CourseBillingConfirmationPolicy::normalize(uc128SifWithBilling(
    $input, ['name' => 'Àè']))['billing']['name'] === 'Àè',
    'Two accented codepoints satisfy minimum');

// The SIF boundary must refuse mixed visible + bidi/zero-width characters.
foreach (["Bar\u{200B}celona", "Bar\u{202E}celona"] as $mixedFormat) {
    foreach (['province', 'name'] as $field) {
        uc128SifReject(static fn () => CourseBillingConfirmationPolicy::normalize(
            uc128SifWithBilling($input, [$field => $mixedFormat])),
            'Embedded Cf in a confirmed fiscal field is not XML/PDF-safe');
    }
}

// UC-087 #942 currently gates foreign-document identification separately.
// Do not equate optional foreign province with approval to charge a foreign recipient.
// The foreign postal field rule remains part of a later, classified AEAT path.

$noPostcodeHeuristics = CourseBillingConfirmationPolicy::normalize(uc128SifWithBilling($input, [
    'city' => 'Girona', 'cp' => '08001',
]));
uc128SifCheck($noPostcodeHeuristics['billing']['city'] === 'Girona'
    && $noPostcodeHeuristics['billing']['cp'] === '08001',
    'No silent postal normalization before advanced UC128 phase');

uc128SifReject(static fn () => CourseBillingConfirmationPolicy::normalize(
    uc128SifWithBilling($input, ['address' => ''])), 'Missing address still fails');
uc128SifReject(static fn () => CourseBillingConfirmationPolicy::normalize(
    uc128SifWithBilling($input, ['country' => ''])), 'Missing country still fails');
uc128SifReject(static fn () => CourseBillingConfirmationPolicy::normalize(
    uc128SifWithBilling($input, ['province' => '<div>'])), 'Injection province fails');

CourseBillingConfirmationPolicy::assertSameFrozen([
    'confirmed_billing' => $confirmed['billing'],
    'declared_payer' => $confirmed['payer'],
], $confirmed);
uc128SifCheck(true, 'Matching frozen billing and payer reused');

uc128SifReject(static fn () => CourseBillingConfirmationPolicy::assertSameFrozen([
    'confirmed_billing' => array_replace($confirmed['billing'], ['province' => 'Girona']),
    'declared_payer' => $confirmed['payer'],
], $confirmed), 'Changed frozen province cannot reuse intent');

echo "UC128 SIF signed billing minimum: {$passed}/62 PASS\n";
