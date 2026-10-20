<?php

declare(strict_types=1);

require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\PackBillingConfirmationPolicy;

$previousFlag = getenv('SIF_UC087_IDOTRO_ISSUANCE_ENABLED');
putenv('SIF_UC087_IDOTRO_ISSUANCE_ENABLED'); // synthetic OFF only
$checks = 0;
function uc087PackCheck(bool $pass, string $label): void
{
    global $checks;
    if (!$pass) throw new RuntimeException('FAIL UC087 PACK signed boundary: ' . $label);
    $checks++;
}
function uc087PackReject(int $code, callable $call, string $label): void
{
    try { $call(); }
    catch (SifException $exception) {
        uc087PackCheck($exception->getCode() === $code, $label);
        return;
    }
    throw new RuntimeException('Expected SIF denial: ' . $label);
}

try {
    $snapshot = [
        'pack' => ['ID_PACK' => 21, 'TITOL' => 'Synthetic Pack'],
        'items' => [
            ['inscription' => ['ID' => 701, 'IDPAG' => 940]],
            ['inscription' => ['ID' => 702, 'IDPAG' => 940]],
        ],
    ];
    $idpag = 940;
    $packId = 21;
    $amount = '120.00';
    $scope = PackBillingConfirmationPolicy::scope($snapshot, $idpag, $packId, $amount);
    $billing = [
        'name' => 'Synthetic recipient',
        'nif' => 'B12345678',
        'address' => 'Carrer Fiscal 12',
        'cp' => '17001',
        'city' => 'Girona',
        'province' => 'Girona',
        'country' => 'ES',
        'email' => 'synthetic@example.invalid',
    ];
    $base = [
        'billing' => $billing,
        'payer' => [
            'name' => 'Synthetic Independent Payer',
            'document' => 'B12345678',
            'source' => 'PAY_CHECKOUT_DECLARED',
        ],
        'confirmed_at' => gmdate('Y-m-d\TH:i:s\Z'),
        'pack_scope' => $scope,
    ];
    foreach (['ASCII' => 'A', 'Unicode' => 'É'] as $label => $character) {
        $valid = $base;
        $valid['billing']['name'] = str_repeat($character, 120);
        $accepted = PackBillingConfirmationPolicy::normalize(
            $valid, $snapshot, $idpag, $packId, $amount
        );
        uc087PackCheck($accepted['billing']['name'] === $valid['billing']['name']
            && $accepted['payer']['name'] === $base['payer']['name'],
            $label . ' AEAT recipient length 120 with independent payer');

        $invalid = $valid;
        $invalid['billing']['name'] = str_repeat($character, 121);
        uc087PackReject(422, static fn() => PackBillingConfirmationPolicy::normalize(
            $invalid, $snapshot, $idpag, $packId, $amount
        ), $label . ' AEAT recipient length 121 rejected at signed SIF ingress');
    }
    $abroad = $base;
    $abroad['billing']['country'] = 'FR';
    $abroad['billing']['id_type'] = 'NIF';
    $accepted = PackBillingConfirmationPolicy::normalize(
        $abroad, $snapshot, $idpag, $packId, $amount
    );
    uc087PackCheck(($accepted['billing']['id_type'] ?? '') === 'NIF'
        && $accepted['billing']['country'] === 'FR',
        'Spanish NIF with a foreign domicile is not converted to IDOtro');

    $foreign = $abroad;
    $foreign['billing']['nif'] = 'P-1234/7';
    $foreign['billing']['id_type'] = '03';
    $foreign['billing']['id_country'] = 'FR';
    uc087PackReject(409, static fn() => PackBillingConfirmationPolicy::normalize(
        $foreign, $snapshot, $idpag, $packId, $amount
    ), 'IDOtro remains disabled before PACK signed intent');

    // A one-F1 confirmation cannot silently discard beneficiary maps when
    // they are placed inside billing or payer instead of top-level JSON.
    foreach ([
        ['recipient_map', 'top-level'],
        ['confirmed_pack_recipients', 'top-level'],
        ['recipient_partitions', 'top-level'],
        ['recipients', 'billing'],
        ['recipient_key', 'billing'],
        ['confirmed_pack_recipients', 'billing'],
        ['recipient_partitions', 'payer'],
        ['fiscal_recipients', 'payer'],
    ] as [$field, $section]) {
        $forged = $base;
        if ($section === 'top-level') $forged[$field] = null;
        else $forged[$section][$field] = ['701' => 'NIF:B12345678'];
        uc087PackReject(409, static fn() => PackBillingConfirmationPolicy::normalize(
            $forged, $snapshot, $idpag, $packId, $amount
        ), 'hidden multi-recipient map ' . $section . '.' . $field);
    }

    // Scope identity must remain exactly canonical, not a PHP-cast alias.
    foreach ([21.0, '021', '21junk', 22, true] as $invalidPackId) {
        $changed = $snapshot;
        $changed['pack']['ID_PACK'] = $invalidPackId;
        uc087PackReject(422, static fn() => PackBillingConfirmationPolicy::scope(
            $changed, $idpag, $packId, $amount
        ), 'PACK_ID not canonical in commercial scope');
    }
    foreach ([940.0, '0940', '940junk', 941, true] as $invalidIdpag) {
        $changed = $snapshot;
        $changed['items'][0]['inscription']['IDPAG'] = $invalidIdpag;
        uc087PackReject(409, static fn() => PackBillingConfirmationPolicy::scope(
            $changed, $idpag, $packId, $amount
        ), 'participant IDPAG not canonical');
    }
    $canonicalText = $snapshot;
    $canonicalText['pack']['ID_PACK'] = '21';
    $canonicalText['items'][0]['inscription']['IDPAG'] = '940';
    uc087PackCheck(is_array(PackBillingConfirmationPolicy::scope(
        $canonicalText, $idpag, $packId, $amount
    )), 'canonical text identifiers remain accepted without numeric aliases');

    echo "UC087 PACK signed SIF boundary: {$checks} pure checks PASS (no DB)\n";
} finally {
    putenv($previousFlag === false
        ? 'SIF_UC087_IDOTRO_ISSUANCE_ENABLED'
        : 'SIF_UC087_IDOTRO_ISSUANCE_ENABLED=' . $previousFlag);
}
