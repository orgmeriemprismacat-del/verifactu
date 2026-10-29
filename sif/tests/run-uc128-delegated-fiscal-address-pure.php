<?php
declare(strict_types=1);

// Real GRUP/PACK/REGAL policy calls. No DB, HTTP, payment or postal provider.
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\GroupBillingConfirmationPolicy as Group;
use Prisma\Sif\Service\PackBillingConfirmationPolicy as Pack;
use Prisma\Sif\Service\GiftBillingConfirmationPolicy as Gift;

$billing = [
    'name' => 'Empresa fiscal', 'nif' => 'B12345678',
    'address' => 'Carrer Fiscal 10', 'cp' => '08001', 'city' => 'Barcelona',
    'province' => 'Barcelona', 'country' => 'ES', 'email' => 'fiscal@example.invalid',
];
$input = ['billing' => $billing, 'payer' => [
    'name' => 'Persona pagadora', 'document' => '12345678Z',
    'source' => 'PAY_CHECKOUT_DECLARED',
], 'confirmed_at' => gmdate('Y-m-d\TH:i:s\Z')];
$snapshot = ['pack' => ['ID_PACK' => 7], 'items' => [
    ['inscription' => ['ID' => 12, 'IDPAG' => 41]],
    ['inscription' => ['ID' => 11, 'IDPAG' => 41]],
]];
$gift = ['gift' => ['ID' => 9, 'IMPORT' => '90.00', 'CODI' => 'SYNTHETIC-GIFT']];
$variants = [
    'GRUP' => [Group::class, 'group_scope',
        ['idpag' => 41, 'amount' => '90.00', 'inscription_ids' => [11, 12]],
        static fn (array $raw): array => Group::normalize($raw, $snapshot, 41, '90.00')],
    'PACK' => [Pack::class, 'pack_scope', Pack::scope($snapshot, 41, 7, '90.00'),
        static fn (array $raw): array => Pack::normalize($raw, $snapshot, 41, 7, '90.00')],
    'REGAL' => [Gift::class, 'gift_scope',
        ['gift_id' => 9, 'amount' => '90.00', 'code_sha256' => hash('sha256', 'SYNTHETIC-GIFT')],
        static fn (array $raw): array => Gift::normalize($raw, $gift)],
];
$passed = 0;
function check(bool $ok, string $label): void {
    global $passed;
    if (!$ok) throw new RuntimeException($label);
    $passed++;
}
function rejects(callable $action, int $status, string $label): void {
    try { $action(); } catch (SifException $error) {
        check($error->getCode() === $status, $label . ': wrong status');
        return;
    }
    throw new RuntimeException($label . ': accepted');
}
foreach ($variants as $name => [$policy, $key, $scope, $normalize]) {
    $raw = $input + [$key => $scope];
    foreach (["\u{00A0}\u{00A0}", "\u{200B}\u{200B}",
              "\u{E000}\u{E000}", "\u{0378}\u{0378}"] as $badPayerName) {
        $bad = $raw;
        $bad['payer']['name'] = $badPayerName;
        rejects(static fn () => $normalize($bad), 422,
            "$name rejects invisible-only declared payer name");
    }
    // All delegated channels must inherit the same Unicode text lengths,
    // without interpreting UTF-8 byte length as AEAT/form character length.
    $longProvince = $raw;
    $longProvince['billing']['province'] = str_repeat('À', 100);
    check($normalize($longProvince)['billing']['province'] === $longProvince['billing']['province'],
        "$name accepts 100 accented fiscal-province characters");
    $tooLongProvince = $raw;
    $tooLongProvince['billing']['province'] = str_repeat('À', 101);
    rejects(static fn () => $normalize($tooLongProvince), 422,
        "$name rejects 101 accented fiscal-province characters");
    $longReceiver = $raw;
    $longReceiver['billing']['name'] = str_repeat('À', 150);
    check($normalize($longReceiver)['billing']['name'] === $longReceiver['billing']['name'],
        "$name accepts 150 Unicode fiscal recipient-name characters");
    $tooLongReceiver = $raw;
    $tooLongReceiver['billing']['name'] = str_repeat('À', 151);
    rejects(static fn () => $normalize($tooLongReceiver), 422,
        "$name rejects 151 Unicode fiscal recipient-name characters");
    $shortPayer = $raw;
    $shortPayer['payer']['name'] = 'À';
    rejects(static fn () => $normalize($shortPayer), 422,
        "$name rejects a single accented payer-name character");
    $longPayer = $raw;
    $longPayer['payer']['name'] = str_repeat('À', 150);
    check($normalize($longPayer)['payer']['name'] === $longPayer['payer']['name'],
        "$name accepts 150 Unicode payer-name characters");
    $tooLongPayer = $raw;
    $tooLongPayer['payer']['name'] = str_repeat('À', 151);
    rejects(static fn () => $normalize($tooLongPayer), 422,
        "$name rejects 151 Unicode payer-name characters");
    foreach (["Persona\u{200B}Pagadora", "Persona\u{202E}Pagadora",
              "Persona\u{FFFE}Pagadora"] as $spoofedPayer) {
        $invalid = $raw;
        $invalid['payer']['name'] = $spoofedPayer;
        rejects(static fn () => $normalize($invalid), 422,
            "$name rejects embedded invisible/XML-invalid payer");
    }
    foreach (["Bar\u{200B}celona", "Bar\u{202E}celona"] as $mixedFormat) {
        foreach (['province', 'name'] as $field) {
            $bad = $raw;
            $bad['billing'][$field] = $mixedFormat;
            rejects(static fn () => $normalize($bad), 422,
                "$name rejects embedded format in confirmed fiscal $field");
        }
    }
    $confirmed = $normalize($raw);
    check($confirmed['billing'] === $billing && $confirmed['payer'] === $input['payer']
        && $confirmed[$key] === $scope, "$name preserves recipient, separate payer and scope");
    foreach (['', '   ', null, "\u{00A0}", "\u{2003}", "\u{202F}", "\xFF"] as $province) {
        $bad = $raw;
        $bad['billing']['province'] = $province;
        rejects(static fn () => $normalize($bad), 422, "$name rejects missing ES province");
    }
        // Delegates must reject format-only Unicode at the common SIF boundary.
    foreach (["\u{200B}", "\u{202E}", "\u{FEFF}"] as $formatOnly) {
        foreach (['province', 'name', 'address', 'cp', 'city'] as $field) {
            $bad = $raw;
            $bad['billing'][$field] = $formatOnly;
            rejects(static fn () => $normalize($bad), 422,
                "$name rejects invisible-only fiscal $field");
        }
    }
    // Operator/checkout parity: reject private-use and unassigned-only fiscal text.
    foreach (["\u{E000}", "\u{0378}"] as $nonVisible) {
        foreach (['province', 'name', 'address', 'cp', 'city'] as $field) {
            $bad = $raw;
            $bad['billing'][$field] = $nonVisible;
            rejects(static fn () => $normalize($bad), 422,
                "$name rejects Unicode category C-only fiscal $field");
        }
    }
    foreach (['name', 'address', 'cp', 'city'] as $requiredField) {
        $bad = $raw;
        $bad['billing'][$requiredField] = "\u{00A0}\u{00A0}";
        rejects(static fn () => $normalize($bad), 422, "$name rejects blank $requiredField");
    }
    $bad = $raw;
    $bad['billing']['cp'] = '';
    rejects(static fn () => $normalize($bad), 422, "$name rejects missing postcode");
    $frozen = ['confirmed_billing' => $billing, 'declared_payer' => $input['payer'],
        'confirmed_' . $key => $scope, 'billing_confirmed_at' => $input['confirmed_at']];
    $policy::assertSameFrozen($frozen, $confirmed);
    check(true, "$name reuses identical frozen consent");
    $changed = $confirmed;
    $changed['billing']['province'] = 'Girona';
    rejects(static fn () => $policy::assertSameFrozen($frozen, $changed), 409,
        "$name cannot change frozen fiscal province");
    $changed = $raw;
    $changed[$key]['amount'] = '91.00';
    rejects(static fn () => $normalize($changed), 409, "$name cannot switch commercial scope");
}
echo "UC128 delegated SIF policies: {$passed}/177 PASS\n";
