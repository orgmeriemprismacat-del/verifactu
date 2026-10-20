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
    echo "UC087 PACK signed SIF boundary: {$checks} pure checks PASS (no DB)\n";
} finally {
    putenv($previousFlag === false
        ? 'SIF_UC087_IDOTRO_ISSUANCE_ENABLED'
        : 'SIF_UC087_IDOTRO_ISSUANCE_ENABLED=' . $previousFlag);
}
