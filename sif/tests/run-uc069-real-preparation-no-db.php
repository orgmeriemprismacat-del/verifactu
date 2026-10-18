<?php

declare(strict_types=1);

/** Only source repositories are doubled; assembler/builder/hash/confirmation are real. */
namespace Prisma\Sif\Repository {
    final class InvoiceBeforePaymentSelectionRepository
    {
        public function loadByIds(\PDO $db, array $ids): array
        {
            $rows = [];
            foreach ($ids as $index => $id) $rows[] = [
                'ID' => $id, 'IDPAG' => 100 + $id, 'INSC_CURS' => '1', 'ANY' => 2026,
                'MES' => '10', 'CURS' => 'TEST', 'NOM_CURS' => 'Curs sintètic',
                'NOM' => 'Persona', 'COGNOMS' => (string) $id, 'HORES' => '30',
                'A_PAGAR' => $index === 0 ? '0.10' : '0.20', 'PAGAMENT' => '0.00',
                'FACTURA_RELACIONADA' => null,
            ];
            return $rows;
        }
    }
    final class InvoiceBeforePaymentBillingPartyRepository
    {
        public function loadByEntityId(\PDO $db, int $id, bool $allowMissingFiscalDocument = false): array
        {
            if ($id === 8 && !$allowMissingFiscalDocument) {
                throw \Prisma\Sif\Exception\SifException::conflict('Missing legacy fiscal document');
            }
            return ['entity_id' => $id, 'name' => 'Entitat sintètica',
                'nif' => $id === 8 ? '' : 'B12345678',
                'address' => 'Carrer de prova 1', 'cp' => '08001', 'city' => 'Barcelona',
                'province' => null, 'country' => 'ES', 'email' => 'contact@example.test'];
        }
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
    $assembler = getenv('UC069_ASSEMBLER_FILE');
    if (is_string($assembler) && $assembler !== '') require $assembler;

    use Prisma\Sif\Exception\SifException;
    use Prisma\Sif\Repository\InvoiceBeforePaymentSelectionRepository;
    use Prisma\Sif\Repository\InvoiceBeforePaymentBillingPartyRepository;
    use Prisma\Sif\Service\InvoiceBeforePaymentServerPayloadAssembler;
    use Prisma\Sif\Service\InvoiceBeforePaymentPayloadBuilder;
    use Prisma\Sif\Service\InvoiceBeforePaymentLegacyPreparationService;
    use Prisma\Sif\Service\InvoiceBeforePaymentFiscalConfirmation;
    use Prisma\Sif\Service\PayloadIdempotencyValidator;

    $prep = new InvoiceBeforePaymentLegacyPreparationService(new InvoiceBeforePaymentSelectionRepository(),
        new InvoiceBeforePaymentBillingPartyRepository(), new InvoiceBeforePaymentServerPayloadAssembler(),
        new InvoiceBeforePaymentPayloadBuilder(), new PayloadIdempotencyValidator());
    $pdo = new class extends PDO { public function __construct() {} };
    $es = $prep->prepare($pdo, $pdo, [11, 12], 7, ['billing_country' => 'ES', 'billing_id_type' => 'NIF',
        'billing_province' => 'Girona', 'fiscal_year' => 2026]);
    $fr = $prep->prepare($pdo, $pdo, [11, 12], 7, ['billing_country' => 'FR', 'billing_id_type' => 'NIF', 'fiscal_year' => 2026]);
    $passed = 0;
    $check = static function (string $name, bool $ok) use (&$passed): void {
        if (!$ok) throw new RuntimeException($name); $passed++; echo "[PASS] {$name}\n";
    };
    $check('Real assembler/builder preserve exact 0.10 + 0.20 totals',
        $es['payload']['totals']['total'] === '0.30' && $es['payload']['lines'][0]['total'] === '0.10'
        && $es['payload']['lines'][1]['total'] === '0.20');
    $check('Country correction does not change lines, totals or selection',
        $es['payload']['lines'] === $fr['payload']['lines'] && $es['payload']['totals'] === $fr['payload']['totals']
        && $es['selection'] === $fr['selection']);
    $check('Real builder retains explicit NIF and fiscal domicile',
        $fr['payload']['billing']['id_type'] === 'NIF' && $fr['payload']['billing']['country'] === 'FR'
        && !isset($fr['payload']['billing']['id_country']));
    $check('Same commercial identity requires a fresh fiscal fingerprint',
        $es['payload']['idempotency_key'] === $fr['payload']['idempotency_key'] && $es['fingerprint'] !== $fr['fingerprint']);
    $corrected = $prep->prepare($pdo, $pdo, [11, 12], 7, [
        'billing_country' => 'ES', 'billing_id_type' => 'NIF',
        'billing_province' => 'Girona', 'billing_document' => 'B12345674',
        'fiscal_year' => 2026,
    ]);
    $check('Explicit fiscal ID correction is frozen only for this SIF proposal',
        $corrected['payload']['billing']['nif'] === 'B12345674'
        && $corrected['billing']['nif'] === 'B12345674'
        && ($corrected['payload']['uc004_context']['billing_document_source'] ?? null)
            === 'OPERATOR_DECLARED');
    $check('Changing fiscal ID does not reprice or alter the enrollment selection',
        $corrected['payload']['totals'] === $es['payload']['totals']
        && $corrected['payload']['lines'] === $es['payload']['lines']
        && $corrected['selection'] === $es['selection']);
    $check('Corrected ID requires a fresh operator preview fingerprint',
        $corrected['payload']['idempotency_key'] === $es['payload']['idempotency_key']
        && $corrected['fingerprint'] !== $es['fingerprint']);
    if (class_exists(\Prisma\Sif\Service\FiscalRecipientIdentificationBoundary::class)) {
        $approvedCorrection = InvoiceBeforePaymentFiscalConfirmation::fromPreview(
            $corrected, $corrected['fingerprint'], 'operator-test',
            ['actor_role' => 'FACTURACIO']
        );
        $check('Signed correction and actor acceptance preserve fiscal ID provenance',
            $approvedCorrection['snapshot']['billing']['nif'] === 'B12345674'
            && $approvedCorrection['snapshot']['uc004_context']['billing_document_source']
                === 'OPERATOR_DECLARED');
    } else {
        $rejectedCorrection = false;
        try {
            InvoiceBeforePaymentFiscalConfirmation::fromPreview(
                $corrected, $corrected['fingerprint'], 'operator-test',
                ['actor_role' => 'FACTURACIO']
            );
        } catch (SifException $error) {
            $rejectedCorrection = $error->getCode() === 409;
        }
        $check('Absent UC087 guard blocks new fiscal document even for ES',
            $rejectedCorrection);
    }

    $missingLegacyCorrected = $prep->prepare($pdo, $pdo, [11, 12], 8, [
        'billing_country' => 'ES', 'billing_id_type' => 'NIF',
        'billing_province' => 'Girona', 'billing_document' => 'B12345674',
        'fiscal_year' => 2026,
    ]);
    $check('Missing legacy CIF can be repaired by explicit operator document only',
        $missingLegacyCorrected['payload']['billing']['nif'] === 'B12345674'
        && $missingLegacyCorrected['payload']['uc004_context']['billing_document_source'] === 'OPERATOR_DECLARED'
        && $missingLegacyCorrected['payload']['totals'] === $corrected['payload']['totals']);
    $deniedMissingLegacy = false;
    try {
        $prep->prepare($pdo, $pdo, [11, 12], 8, [
            'billing_country' => 'ES', 'billing_id_type' => 'NIF',
            'billing_province' => 'Girona', 'fiscal_year' => 2026,
        ]);
    } catch (SifException $error) {
        $deniedMissingLegacy = $error->getCode() === 409;
    }
    $check('Missing legacy CIF without explicit correction still fails closed',
        $deniedMissingLegacy);

    $accepted = InvoiceBeforePaymentFiscalConfirmation::fromPreview($es, $es['fingerprint'], 'operator-test', ['actor_role' => 'FACTURACIO']);
    $check('Real assembled ES snapshot is explicitly confirmed', $accepted['snapshot']['billing']['province'] === 'Girona'
        && $accepted['snapshot']['uc004_context']['billing_country_source'] === 'OPERATOR_DECLARED');
    if (class_exists(\Prisma\Sif\Service\FiscalRecipientIdentificationBoundary::class)) {
        $accepted = InvoiceBeforePaymentFiscalConfirmation::fromPreview($fr, $fr['fingerprint'], 'operator-test', ['actor_role' => 'FACTURACIO']);
        $check('Real assembled FR domicile with Spanish NIF passes the owner policy', $accepted['snapshot']['billing']['country'] === 'FR');
    } else {
        $denied = false;
        try { InvoiceBeforePaymentFiscalConfirmation::fromPreview($fr, $fr['fingerprint'], 'operator-test', ['actor_role' => 'FACTURACIO']); }
        catch (SifException $e) { if ($e->getCode() !== 409) throw $e; $denied = true; }
        $check('Missing owner policy blocks foreign domicile', $denied);
    }
    $commands = new \Prisma\Sif\Service\InvoiceBeforePaymentCommandService($pdo, $pdo, $prep);
    $correctedPreview = $commands->preview([11, 12], 8, 'operator-test', [
        'actor_role' => 'FACTURACIO', 'billing_country' => 'ES',
        'billing_id_type' => 'NIF', 'billing_province' => 'Girona',
        'billing_document' => 'B12345674', 'fiscal_year' => 2026,
    ]);
    $withCoreGuard = class_exists(\Prisma\Sif\Service\FiscalRecipientIdentificationBoundary::class);
    $check('Incomplete legacy CIF preview is readable but never bypasses missing UC087 guard',
        $correctedPreview['ok'] === true
        && $correctedPreview['billing']['nif'] === 'B12345674'
        && ($correctedPreview['context']['billing_document_source'] ?? null) === 'OPERATOR_DECLARED'
        && $correctedPreview['fiscal_confirmation_ready'] === $withCoreGuard
        && ($withCoreGuard
            ? $correctedPreview['fiscal_confirmation_error'] === null
            : ($correctedPreview['fiscal_confirmation_error']['code'] ?? null) === 409));
    $ready = $commands->preview([11, 12], 7, 'operator-test', [
        'actor_role' => 'FACTURACIO', 'billing_country' => 'ES', 'billing_id_type' => 'NIF',
        'billing_province' => 'Girona', 'fiscal_year' => 2026,
    ]);
    $check('Real command preview marks a complete authorized proposal ready',
        $ready['fiscal_confirmation_ready'] === true && $ready['fiscal_confirmation_error'] === null);
    $draft = $commands->preview([11, 12], 7, 'operator-test', ['actor_role' => 'FACTURACIO', 'fiscal_year' => 2026]);
    $check('Incomplete draft stays readable without authorization to issue',
        $draft['ok'] === true && $draft['fiscal_confirmation_ready'] === false
        && $draft['fiscal_confirmation_error']['code'] === 422);
    $prior = getenv('SIF_UC087_IDOTRO_ISSUANCE_ENABLED'); putenv('SIF_UC087_IDOTRO_ISSUANCE_ENABLED');
    try {
        $review = $commands->preview([11, 12], 7, 'operator-test', ['actor_role' => 'FACTURACIO',
            'billing_country' => 'FR', 'billing_id_type' => '03', 'billing_id_country' => 'MA', 'fiscal_year' => 2026]);
        $check('Foreign-ID preview reports review required while the flag is OFF',
            $review['ok'] === true && $review['fiscal_confirmation_ready'] === false
            && $review['fiscal_confirmation_error']['code'] === 409);
    } finally { $prior === false ? putenv('SIF_UC087_IDOTRO_ISSUANCE_ENABLED') : putenv('SIF_UC087_IDOTRO_ISSUANCE_ENABLED=' . $prior); }
    echo "UC-069 real preparation (source repository doubles only): {$passed} PASS / 0 FAIL\n";
}
