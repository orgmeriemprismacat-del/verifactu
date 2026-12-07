<?php

declare(strict_types=1);

/** Pure UC-069 contract checks. No MySQL, live fiscal data or network. */
require __DIR__ . '/bootstrap.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\InvoiceBeforePaymentFiscalConfirmationRepository;
use Prisma\Sif\Service\InvoiceBeforePaymentFiscalConfirmation;
use Prisma\Sif\Service\PayloadIdempotencyValidator;

$payload = [
    'idempotency_key' => 'INTRANET|FACTURA_ABANS_COBRAR|SEL:uc069-test',
    'uc004_invoice_before_payment' => 1,
    'source_channel' => 'INTRANET',
    'created_by' => 'operador-test',
    'billing' => [
        'name' => 'Escola Test SL', 'nif' => 'B12345678',
        'address' => 'Carrer Test 1', 'cp' => '08001',
        'city' => 'Barcelona', 'province' => 'Barcelona', 'country' => 'ES',
    ],
    'totals' => ['total' => '80.00', 'iva_regim' => 'EXEMPT', 'exemption_reason' => 'E1'],
    'lines' => [
        ['concept' => 'Curs', 'total' => '80.00', 'iva_regim' => 'EXEMPT', 'exemption_reason' => 'E1'],
    ],
    'relations' => [['source_type' => 'INSCRIPCIO', 'source_id' => 11]],
    'uc004_context' => ['billing_entity_id' => 7, 'inscription_ids' => [11], 'billing_province_source' => 'OPERATOR_DECLARED', 'billing_country_source' => 'OPERATOR_DECLARED'],
];
$hash = (new PayloadIdempotencyValidator())->calculateHash($payload);
$prepared = ['payload' => $payload, 'fingerprint' => $hash];
$actor = ['actor_role' => 'FACTURACIO', 'request_id' => 'request-uc069-001'];
$passed = 0;
$failed = 0;

$check = static function (string $name, callable $case) use (&$passed, &$failed): void {
    try {
        $case();
        echo "[PASS] {$name}\n";
        $passed++;
    } catch (Throwable $error) {
        fwrite(STDERR, "[FAIL] {$name}: {$error->getMessage()}\n");
        $failed++;
    }
};
$mustDeny = static function (callable $case, int $status): void {
    try {
        $case();
    } catch (SifException $error) {
        if ($error->getCode() === $status) {
            return;
        }
        throw $error;
    }
    throw new RuntimeException("Expected SIF denial {$status}");
};

$check('Fiscal confirmation actor rejects malformed Unicode and hidden formatting', static function () use ($prepared, $hash, $actor, $mustDeny): void {
    foreach (["operator\u{200B}test", "operator\u{202E}test", "operator\u{FEFF}test", "operator\xFF"] as $invalid) {
        $mustDeny(static fn () => InvoiceBeforePaymentFiscalConfirmation::fromPreview(
            $prepared, $hash, $invalid, $actor
        ), 403);
    }
    foreach (["FACT\u{200B}URACIO", "FACT\u{202E}URACIO", "FACT\xFF"] as $invalidRole) {
        $bad = $actor;
        $bad['actor_role'] = $invalidRole;
        $mustDeny(static fn () => InvoiceBeforePaymentFiscalConfirmation::fromPreview(
            $prepared, $hash, 'operador-test', $bad
        ), 403);
    }
});

$check('versioned snapshot from authenticated actor', static function () use ($prepared, $hash, $actor): void {
    $receipt = InvoiceBeforePaymentFiscalConfirmation::fromPreview(
        $prepared, $hash, 'operador-test', $actor
    );
    if ($receipt['snapshot_hash'] !== $hash
        || $receipt['actor_id'] !== 'operador-test'
        || $receipt['actor_role'] !== 'FACTURACIO'
        || $receipt['request_id'] !== 'request-uc069-001'
        || $receipt['entity_id'] !== 7
        || $receipt['inscription_ids'] !== [11]
        || $receipt['correlation_id'] !== 'UC004:' . hash('sha256', $receipt['idempotency_key'])) {
        throw new RuntimeException('UC-069 acceptance evidence mismatch');
    }
});
$check('Declared fiscal document requires canonical UC087 guard; preserves provenance when installed',
    static function () use ($prepared, $actor, $mustDeny): void {
    $adjusted = $prepared;
    $adjusted['payload']['billing']['nif'] = 'B12345674';
    $adjusted['payload']['uc004_context']['billing_document_source'] = 'OPERATOR_DECLARED';
    $adjusted['fingerprint'] = (new PayloadIdempotencyValidator())->calculateHash($adjusted['payload']);
    if (!class_exists(\Prisma\Sif\Service\FiscalRecipientIdentificationBoundary::class)) {
        $mustDeny(static fn() => InvoiceBeforePaymentFiscalConfirmation::fromPreview(
            $adjusted, $adjusted['fingerprint'], 'operador-test', $actor
        ), 409);
        return;
    }
    $receipt = InvoiceBeforePaymentFiscalConfirmation::fromPreview(
        $adjusted, $adjusted['fingerprint'], 'operador-test', $actor
    );
    if ($receipt['snapshot']['billing']['nif'] !== 'B12345674'
        || $receipt['snapshot']['uc004_context']['billing_document_source'] !== 'OPERATOR_DECLARED') {
        throw new RuntimeException('Operator fiscal ID acceptance lost provenance');
    }
});
$check('Forged fiscal-document source cannot be accepted', static function () use ($prepared, $actor, $mustDeny): void {
    foreach (['LEGACY_CIF', 'STUDENT', null, false] as $source) {
        $tampered = $prepared;
        $tampered['payload']['billing']['nif'] = 'B12345674';
        $tampered['payload']['uc004_context']['billing_document_source'] = $source;
        $tampered['fingerprint'] = (new PayloadIdempotencyValidator())->calculateHash($tampered['payload']);
        $mustDeny(static fn() => InvoiceBeforePaymentFiscalConfirmation::fromPreview(
            $tampered, $tampered['fingerprint'], 'operador-test', $actor
        ), 422);
    }
});

$check('stale amount or recipient rejected', static function () use ($prepared, $hash, $actor, $mustDeny): void {
    $changed = $prepared;
    $changed['payload']['billing']['nif'] = 'B87654321';
    $mustDeny(static fn () => InvoiceBeforePaymentFiscalConfirmation::fromPreview(
        $changed, $hash, 'operador-test', $actor
    ), 409);
    $changed = $prepared;
    $changed['payload']['totals']['total'] = '90.00';
    $mustDeny(static fn () => InvoiceBeforePaymentFiscalConfirmation::fromPreview(
        $changed, $hash, 'operador-test', $actor
    ), 409);
});
$check('tampered fingerprint rejected', static function () use ($prepared, $hash, $actor, $mustDeny): void {
    $mustDeny(static fn () => InvoiceBeforePaymentFiscalConfirmation::fromPreview(
        $prepared, str_repeat('0', 64), 'operador-test', $actor
    ), 409);
});
$check('missing actor role rejected', static function () use ($prepared, $hash, $mustDeny): void {
    $mustDeny(static fn () => InvoiceBeforePaymentFiscalConfirmation::fromPreview(
        $prepared, $hash, 'operador-test'
    ), 403);
});
$check('XML-invalid visible recipient fields cannot be accepted', static function () use ($prepared, $actor, $mustDeny): void {
    foreach (['name', 'nif', 'address', 'city', 'country'] as $field) {
        foreach (["A\u{FFFE}B", "A\u{FFFF}B", "A\x00B"] as $badText) {
            $invalid = $prepared;
            $invalid['payload']['billing'][$field] = $badText;
            $mustDeny(static fn() => InvoiceBeforePaymentFiscalConfirmation::fromPreview(
                $invalid, $invalid['fingerprint'], 'operador-test', $actor
            ), 422);
        }
    }
});
$check('ES postal fields reject XML noncharacters before fiscal freeze', static function () use ($prepared, $actor, $mustDeny): void {
    foreach (['cp', 'province'] as $field) {
        foreach (["A\u{FFFE}B", "A\u{FFFF}B"] as $badText) {
            $invalid = $prepared;
            $invalid['payload']['billing'][$field] = $badText;
            $mustDeny(static fn() => InvoiceBeforePaymentFiscalConfirmation::fromPreview(
                $invalid, $invalid['fingerprint'], 'operador-test', $actor
            ), 422);
        }
    }
});
$check('foreign full-invoice CP remains required and optional province XML-safe', static function () use ($prepared, $actor, $mustDeny): void {
    foreach ([
        ['cp' => '', 'province' => ''],
        ['cp' => "Par\u{FFFE}is", 'province' => ''],
        ['cp' => '75001', 'province' => "Par\u{FFFF}is"],
        ['cp' => '75001', 'province' => "\u{200B}"],
    ] as $changes) {
        $invalid = $prepared;
        $invalid['payload']['billing'] = array_replace(
            $invalid['payload']['billing'], ['country' => 'FR'], $changes
        );
        $mustDeny(static fn() => InvoiceBeforePaymentFiscalConfirmation::fromPreview(
            $invalid, $invalid['fingerprint'], 'operador-test', $actor
        ), 422);
    }
});
$check('XML-escapable Unicode recipient keeps exact accepted fingerprint', static function () use ($prepared, $actor): void {
    $safe = $prepared;
    $safe['payload']['billing']['name'] = 'Société & Associats';
    $safe['payload']['billing']['address'] = 'Carrer del <Pont>';
    $safe['fingerprint'] = (new PayloadIdempotencyValidator())->calculateHash($safe['payload']);
    $accepted = InvoiceBeforePaymentFiscalConfirmation::fromPreview(
        $safe, $safe['fingerprint'], 'operador-test', $actor
    );
    if ($accepted['snapshot']['billing'] !== $safe['payload']['billing']) {
        throw new RuntimeException('Fiscal XML-escapable content was altered in preview');
    }
});

$check('missing fiscal address rejected', static function () use ($prepared, $hash, $actor, $mustDeny): void {
    foreach (['name', 'address', 'city'] as $field) {
        foreach ([null, "\u{00A0}\u{00A0}", "\u{2003}", "\u{202F}", "\u{200B}", "\u{FEFF}", "\u{202E}"] as $blank) {
            $changed = $prepared;
            $changed['payload']['billing'][$field] = $blank;
            $changed['fingerprint'] = (new PayloadIdempotencyValidator())->calculateHash($changed['payload']);
            $mustDeny(static fn () => InvoiceBeforePaymentFiscalConfirmation::fromPreview(
                $changed, $changed['fingerprint'], 'operador-test', $actor
            ), 422);
        }
    }
});
$check('format controls embedded inside visible fiscal recipient text are rejected', static function () use ($prepared, $actor, $mustDeny): void {
    foreach (['name', 'nif', 'address', 'city', 'cp', 'province'] as $field) {
        foreach (["\u{200B}", "\u{FEFF}", "\u{202E}", "\n"] as $control) {
            $changed = $prepared;
            $changed['payload']['billing'][$field] .= $control;
            $changed['fingerprint'] = (new PayloadIdempotencyValidator())->calculateHash($changed['payload']);
            $mustDeny(static fn () => InvoiceBeforePaymentFiscalConfirmation::fromPreview(
                $changed, $changed['fingerprint'], 'operador-test', $actor
            ), 422);
        }
    }
});
$check('legitimate accented fiscal name and address still freeze', static function () use ($prepared, $actor): void {
    $changed = $prepared;
    $changed['payload']['billing']['name'] = 'Escola Àgora';
    $changed['payload']['billing']['address'] = 'Carrer de l’Àlber 5';
    $changed['payload']['billing']['city'] = 'Girona';
    $changed['fingerprint'] = (new PayloadIdempotencyValidator())->calculateHash($changed['payload']);
    $accepted = InvoiceBeforePaymentFiscalConfirmation::fromPreview(
        $changed, $changed['fingerprint'], 'operador-test', $actor
    );
    if ($accepted['snapshot']['billing']['name'] !== 'Escola Àgora'
        || $accepted['snapshot']['billing']['city'] !== 'Girona') {
        throw new RuntimeException('Valid UTF-8 fiscal recipient was altered');
    }
});
$check('ES recipient without confirmed province rejected', static function () use ($prepared, $actor, $mustDeny): void {
    foreach ([null, '', '  ', "\u{00A0}", "\u{2003}", "\u{202F}", "\u{200B}", "\u{FEFF}", "\u{202E}", 7, []] as $province) {
        $changed = $prepared;
        $changed['payload']['billing']['province'] = $province;
        $changed['fingerprint'] = (new PayloadIdempotencyValidator())->calculateHash($changed['payload']);
        $mustDeny(static fn () => InvoiceBeforePaymentFiscalConfirmation::fromPreview(
            $changed, $changed['fingerprint'], 'operador-test', $actor
        ), 422);
    }
});
$check('ES recipient without postcode rejected', static function () use ($prepared, $actor, $mustDeny): void {
    foreach (['', "\u{00A0}\u{00A0}", "\u{2003}", "\u{202F}", "\u{200B}", "\u{FEFF}", "\u{202E}"] as $blank) {
        $changed = $prepared;
        $changed['payload']['billing']['cp'] = $blank;
        $changed['fingerprint'] = (new PayloadIdempotencyValidator())->calculateHash($changed['payload']);
        $mustDeny(static fn () => InvoiceBeforePaymentFiscalConfirmation::fromPreview(
            $changed, $changed['fingerprint'], 'operador-test', $actor
        ), 422);
    }
});
$check('changing accepted province requires a fresh preview', static function () use ($prepared, $hash, $actor, $mustDeny): void {
    $changed = $prepared;
    $changed['payload']['billing']['province'] = 'Girona';
    $mustDeny(static fn () => InvoiceBeforePaymentFiscalConfirmation::fromPreview(
        $changed, $hash, 'operador-test', $actor
    ), 409);
    $newHash = (new PayloadIdempotencyValidator())->calculateHash($changed['payload']);
    $changed['fingerprint'] = $newHash;
    $accepted = InvoiceBeforePaymentFiscalConfirmation::fromPreview(
        $changed, $newHash, 'operador-test', $actor
    );
    if ($accepted['snapshot']['billing']['province'] !== 'Girona') {
        throw new RuntimeException('Changed province not frozen into confirmation');
    }
});
$check('Unproven province from another record is rejected', static function () use ($prepared, $actor, $mustDeny): void {
    $changed = $prepared;
    unset($changed['payload']['uc004_context']['billing_province_source']);
    $changed['fingerprint'] = (new PayloadIdempotencyValidator())->calculateHash($changed['payload']);
    $mustDeny(static fn () => InvoiceBeforePaymentFiscalConfirmation::fromPreview(
        $changed, $changed['fingerprint'], 'operador-test', $actor
    ), 422);
});
$check('country code must be provided precisely', static function () use ($prepared, $actor, $mustDeny): void {
    foreach (['', 'E', 'ESP', '1S'] as $country) {
        $changed = $prepared;
        $changed['payload']['billing']['country'] = $country;
        $changed['fingerprint'] = (new PayloadIdempotencyValidator())->calculateHash($changed['payload']);
        $mustDeny(static fn () => InvoiceBeforePaymentFiscalConfirmation::fromPreview(
            $changed, $changed['fingerprint'], 'operador-test', $actor
        ), 422);
    }
});
$check('external and non-UC004 callers rejected', static function () use ($prepared, $actor, $mustDeny): void {
    $changed = $prepared;
    $changed['payload']['source_channel'] = 'REDSYS';
    $changed['fingerprint'] = (new PayloadIdempotencyValidator())->calculateHash($changed['payload']);
    $mustDeny(static fn () => InvoiceBeforePaymentFiscalConfirmation::fromPreview(
        $changed, $changed['fingerprint'], 'operador-test', $actor
    ), 422);
});
$check('no audit or version for unidentified invoice', static function () use ($prepared, $hash, $actor, $mustDeny): void {
    $receipt = InvoiceBeforePaymentFiscalConfirmation::fromPreview(
        $prepared, $hash, 'operador-test', $actor
    );
    $fake = new class extends PDO { public function __construct() {} };
    $mustDeny(static fn () => (new InvoiceBeforePaymentFiscalConfirmationRepository())->record(
        $fake, $receipt, ['ok' => false, 'uuid_factura' => 'not-a-uuid']
    ), 409);
});

printf("UC-069 no-db: %d PASS / %d FAIL\n", $passed, $failed);
exit($failed === 0 && $passed === 21 ? 0 : 1);
