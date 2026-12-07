<?php

declare(strict_types=1);

/**
 * UC-069 preparation seam: real preparation/confirmation/hash code,
 * synthetic repository, assembler and builder doubles, no PDO driver.
 * NOT an integration or fiscal issuance test.
 */
namespace Prisma\Sif\Repository {
    final class InvoiceBeforePaymentSelectionRepository
    {
        public function loadByIds(\PDO $db, array $ids): array
        {
            if ($ids !== [11]) throw new \RuntimeException('Unexpected enrollment');
            return [['ID' => 11]];
        }
    }
    final class InvoiceBeforePaymentBillingPartyRepository
    {
        public function loadByEntityId(\PDO $db, int $id): array
        {
            if ($id !== 7) throw new \RuntimeException('Unexpected entity');
            return [
                'entity_id' => 7,
                'name' => 'Escola Sintètica',
                'nif' => 'B12345678',
                'address' => 'Carrer de Prova 1',
                'cp' => '08001',
                'city' => 'Barcelona',
                'province' => null,
                'country' => 'ES',
                'email' => 'responsable@example.test',
            ];
        }
    }
}
namespace Prisma\Sif\Service {
    final class InvoiceBeforePaymentServerPayloadAssembler
    {
        public function buildInput(array $selection, array $billing, array $context = []): array
        {
            return [
                'idempotency_key' => 'INTRANET|FACTURA_ABANS_COBRAR|SEL:uc069-synthetic',
                'source_channel' => 'INTRANET',
                'uc004_invoice_before_payment' => 1,
                'billing' => $billing,
                'totals' => ['total' => '80.00', 'iva_regim' => 'EXEMPT', 'exemption_reason' => 'E1'],
                'lines' => [['concept' => 'Curs de prova', 'total' => '80.00']],
                'uc004_context' => ['billing_entity_id' => 7, 'inscription_ids' => [11]],
            ];
        }
    }
    final class InvoiceBeforePaymentPayloadBuilder
    {
        public function build(array $input): array { return $input; }
    }
}
namespace {
    require __DIR__ . '/bootstrap.php';
    $recipientSource = getenv('UC069_RECIPIENT_SRC');
    if (is_string($recipientSource) && $recipientSource !== '') {
        spl_autoload_register(static function (string $class) use ($recipientSource): void {
            $prefix = 'Prisma\\Sif\\';
            if (!str_starts_with($class, $prefix)) return;
            $path = $recipientSource . '/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
            if (is_file($path)) require $path;
        });
    }

    use Prisma\Sif\Exception\SifException;
    use Prisma\Sif\Repository\InvoiceBeforePaymentBillingPartyRepository;
    use Prisma\Sif\Repository\InvoiceBeforePaymentSelectionRepository;
    use Prisma\Sif\Service\InvoiceBeforePaymentFiscalConfirmation;
    use Prisma\Sif\Service\InvoiceBeforePaymentLegacyPreparationService;
    use Prisma\Sif\Service\InvoiceBeforePaymentPayloadBuilder;
    use Prisma\Sif\Service\InvoiceBeforePaymentServerPayloadAssembler;
    use Prisma\Sif\Service\PayloadIdempotencyValidator;

    $pdo = new class extends PDO { public function __construct() {} };
    $prep = new InvoiceBeforePaymentLegacyPreparationService(
        new InvoiceBeforePaymentSelectionRepository(),
        new InvoiceBeforePaymentBillingPartyRepository(),
        new InvoiceBeforePaymentServerPayloadAssembler(),
        new InvoiceBeforePaymentPayloadBuilder(),
        new PayloadIdempotencyValidator()
    );
    $actor = ['actor_role' => 'FACTURACIO', 'request_id' => 'synthetic-uc069'];
    $pass = 0;
    $fail = 0;
    $check = static function (string $label, callable $fn) use (&$pass, &$fail): void {
        try {
            $fn();
            $pass++;
            echo '[PASS] ' . $label . PHP_EOL;
        } catch (\Throwable $e) {
            $fail++;
            fwrite(STDERR, '[FAIL] ' . $label . ': ' . $e->getMessage() . PHP_EOL);
        }
    };
    $expect = static function (callable $fn, int $code): void {
        try { $fn(); }
        catch (SifException $e) { if ($e->getCode() === $code) return; throw $e; }
        throw new RuntimeException('Expected rejection HTTP ' . $code);
    };
    $plain = $prep->prepare($pdo, $pdo, [11], 7);
    $explicit = $prep->prepare($pdo, $pdo, [11], 7, ['billing_country' => 'ES', 'billing_province' => ' Barcelona ']);
    $normalized = $prep->prepare($pdo, $pdo, [11], 7, ['billing_country' => 'ES', 'billing_province' => 'Barcelona']);
    $changed = $prep->prepare($pdo, $pdo, [11], 7, ['billing_country' => 'ES', 'billing_province' => 'Girona']);

    $check('Legacy province is absent, not inferred', static function () use ($plain): void {
        if ($plain['billing']['province'] !== null || $plain['payload']['billing']['province'] !== null) {
            throw new RuntimeException('A province was invented from legacy');
        }
    });
    $check('Missing province cannot be confirmed for ES', static function () use ($plain, $actor, $expect): void {
        $expect(static fn () => InvoiceBeforePaymentFiscalConfirmation::fromPreview(
            $plain, $plain['fingerprint'], 'operator-synthetic', $actor
        ), 422);
    });
    $check('Confirmed province is normalized in billing and payload', static function () use ($explicit): void {
        if ($explicit['billing']['province'] !== 'Barcelona'
            || $explicit['payload']['billing']['province'] !== 'Barcelona') {
            throw new RuntimeException('Province not passed to fiscal payload');
        }
    });
    $check('Provenance is frozen in the commercial snapshot', static function () use ($explicit): void {
        if (($explicit['payload']['uc004_context']['billing_province_source'] ?? '') !== 'OPERATOR_DECLARED') {
            throw new RuntimeException('Declared source missing');
        }
    });
    $check('Equivalent normalized declarations share a fingerprint', static function () use ($explicit, $normalized): void {
        if (!hash_equals($explicit['fingerprint'], $normalized['fingerprint'])) {
            throw new RuntimeException('Normalization changed idempotency');
        }
    });
    $check('Different province invalidates the preview fingerprint', static function () use ($explicit, $changed): void {
        if (hash_equals($explicit['fingerprint'], $changed['fingerprint'])) {
            throw new RuntimeException('Province omitted from fingerprint');
        }
    });
    $check('Old preview rejected after an operator province change', static function () use ($changed, $explicit, $actor, $expect): void {
        $expect(static fn () => InvoiceBeforePaymentFiscalConfirmation::fromPreview(
            $changed, $explicit['fingerprint'], 'operator-synthetic', $actor
        ), 409);
    });
    $check('Fresh preview accepts verified operator decision', static function () use ($changed, $actor): void {
        $receipt = InvoiceBeforePaymentFiscalConfirmation::fromPreview(
            $changed, $changed['fingerprint'], 'operator-synthetic', $actor
        );
        if ($receipt['snapshot']['billing']['province'] !== 'Girona'
            || $receipt['snapshot']['uc004_context']['billing_province_source'] !== 'OPERATOR_DECLARED') {
            throw new RuntimeException('Frozen province or provenance incorrect');
        }
    });
    $check('Invalid province is rejected before fiscal snapshot preparation', static function () use ($prep, $pdo, $expect): void {
        foreach ([null, '', ' ', 11, '<script>'] as $bad) {
            $expect(static fn () => $prep->prepare($pdo, $pdo, [11], 7, ['billing_country' => 'ES', 'billing_province' => $bad]), 422);
        }
    });

    $check('Country is declared, retained and fingerprinted independently of legacy ES', static function () use ($prep, $pdo, $explicit): void {
        $fr = $prep->prepare($pdo, $pdo, [11], 7, [
            'billing_country' => ' fr ', 'billing_id_type' => 'NIF',
        ]);
        if ($fr['payload']['billing']['country'] !== 'FR' || $fr['billing']['country'] !== 'FR'
            || $fr['payload']['billing']['id_type'] !== 'NIF'
            || $fr['payload']['uc004_context']['billing_country_source'] !== 'OPERATOR_DECLARED'
            || $fr['fingerprint'] === $explicit['fingerprint']) throw new RuntimeException('Declared country lost or inferred');
    });
    $check('Legacy ES default cannot be signed as a country confirmation', static function () use ($prep, $pdo, $actor, $expect): void {
        $unconfirmed = $prep->prepare($pdo, $pdo, [11], 7, ['billing_province' => 'Girona']);
        $expect(static fn () => InvoiceBeforePaymentFiscalConfirmation::fromPreview(
            $unconfirmed, $unconfirmed['fingerprint'], 'operator-synthetic', $actor
        ), 422);
    });
    $check('Changed identification declaration invalidates the prior accepted fingerprint', static function () use ($prep, $pdo, $explicit, $actor, $expect): void {
        $changed = $prep->prepare($pdo, $pdo, [11], 7, ['billing_country' => 'ES', 'billing_province' => 'Barcelona', 'billing_id_type' => 'NIF']);
        $expect(static fn () => InvoiceBeforePaymentFiscalConfirmation::fromPreview(
            $changed, $explicit['fingerprint'], 'operator-synthetic', $actor
        ), 409);
    });
    $hasIdentification = class_exists(\Prisma\Sif\Service\FiscalRecipientIdentificationBoundary::class);
    $check($hasIdentification ? 'FR domicile with explicitly declared Spanish NIF is accepted' : 'Non-ES recipient fails closed without UC087 dependency',
        static function () use ($hasIdentification, $prep, $pdo, $actor, $expect): void {
            $fr = $prep->prepare($pdo, $pdo, [11], 7, ['billing_country' => 'FR', 'billing_id_type' => 'NIF']);
            $confirm = static fn () => InvoiceBeforePaymentFiscalConfirmation::fromPreview($fr, $fr['fingerprint'], 'operator-synthetic', $actor);
            if (!$hasIdentification) { $expect($confirm, 409); return; }
            $accepted = $confirm();
            if ($accepted['snapshot']['billing']['country'] !== 'FR' || $accepted['snapshot']['billing']['nif'] !== 'B12345678') {
                throw new RuntimeException('Domicile reclassified document');
            }
        }
    );
    $check('Identification country and type enter the immutable preview', static function () use ($prep, $pdo): void {
        $foreign = $prep->prepare($pdo, $pdo, [11], 7, ['billing_country' => 'FR', 'billing_id_type' => '03', 'billing_id_country' => 'MA']);
        if ($foreign['payload']['billing']['id_type'] !== '03' || $foreign['payload']['billing']['id_country'] !== 'MA'
            || $foreign['billing']['id_country'] !== 'MA'
            || $foreign['payload']['uc004_context']['billing_id_country_source'] !== 'OPERATOR_DECLARED') {
            throw new RuntimeException('Foreign identification lost in assembler/builder');
        }
    });
    $check('Foreign ID remains blocked with issuance flag OFF', static function () use ($prep, $pdo, $actor, $expect): void {
        $prior = getenv('SIF_UC087_IDOTRO_ISSUANCE_ENABLED'); putenv('SIF_UC087_IDOTRO_ISSUANCE_ENABLED');
        try {
            $foreign = $prep->prepare($pdo, $pdo, [11], 7, ['billing_country' => 'FR', 'billing_id_type' => '03', 'billing_id_country' => 'MA']);
            $expect(static fn () => InvoiceBeforePaymentFiscalConfirmation::fromPreview($foreign, $foreign['fingerprint'], 'operator-synthetic', $actor), 409);
        } finally { $prior === false ? putenv('SIF_UC087_IDOTRO_ISSUANCE_ENABLED') : putenv('SIF_UC087_IDOTRO_ISSUANCE_ENABLED=' . $prior); }
    });

    printf("UC-069 preparation seam: %d PASS / %d FAIL\n", $pass, $fail);
    exit($pass === 15 && $fail === 0 ? 0 : 1);
}
