<?php

declare(strict_types=1);

namespace Prisma\Sif\Aeat;

use Prisma\Sif\Service\FiscalRecipientIdentificationBoundary;
use Prisma\Sif\Service\FiscalTextXmlGuard;
use Prisma\Sif\Service\InvoiceOperationDate;
use Prisma\Sif\Service\MultiConceptInvoiceDecisionService;
use Prisma\Sif\Exception\SifException;

/**
 * Freezes the complete fiscal input before any AEAT field is generated.
 *
 * Commercial flows may provide business/tax data, but they must never provide
 * native AEAT field trees. Runtime issuer/system identity is copied into this
 * snapshot once and then treated as immutable evidence.
 */
final class FiscalSnapshotFactory
{
    public function freeze(
        array $payload,
        string $invoiceNumber,
        \DateTimeImmutable $issuedAt
    ): array {
        foreach (['aeat_fields', 'aeat_header', 'aeat'] as $forbidden) {
            if (array_key_exists($forbidden, $payload)) {
                throw SifException::validation(
                    'Caller-supplied AEAT structures are forbidden; the central fiscal mapper owns them'
                );
            }
        }

        $identity = $this->runtimeIdentity();
        self::assertCompleteRecipientBeforeRegistration($payload);
        MultiConceptInvoiceDecisionService::assertSingleDocument($payload);
        $this->assertPdfTaxHeaderBeforeFreezing($payload);

        return [
            'version' => 1,
            'invoice' => [
                'number' => $invoiceNumber,
                'type' => (string) $payload['type'],
                'issued_at' => $issuedAt->format(\DateTimeInterface::ATOM),
                'operation_date' => InvoiceOperationDate::normalize($payload['operation_date'] ?? null, $issuedAt),
                'description' => $payload['operation_description']
                    ?? $payload['description']
                    ?? null,
                'billing' => $payload['billing'],
                'totals' => $payload['totals'],
                'lines' => $payload['lines'],
                'rectification' => $payload['rectification'] ?? null,
                'source_channel' => (string) $payload['source_channel'],
                'source_type' => $this->sourceType($payload),
            ],
            'issuer' => $identity['issuer'],
            'system' => $identity['system'],
        ];
    }

    /**
     * A full invoice must not be irreversibly issued if its required recipient
     * postal data is missing, leaving a fiscal record without a deliverable PDF.
     * This guard is environment-independent: development must not persist
     * immutable invoices that the final fiscal PDF cannot render.
     */
    public static function assertCompleteRecipientBeforeRegistration(array $payload): void
    {
        $type = strtoupper(trim((string) ($payload['type'] ?? '')));
        // F2/R5 do not require complete Article 6 recipient postal data.
        // They DO still go through FiscalMapper::billing(), which rejects
        // a supplied NombreRazon longer than 120 Unicode characters.
        // Preserve the historic direct-freeze exception for absent F2
        // billing without inventing recipient identity or postal fields.
        if (in_array($type, ['F2', 'R5'], true)) {
            // F2 may omit recipient details; when a name IS supplied, it must
            // be valid XML 1.0 and have AEAT-compatible length *before*
            // RegistrationSnapshot reads the preceding fiscal chain via PDO.
            // A direct/prebuilt snapshot must not bypass InvoicePayloadValidator.
            if (array_key_exists('billing', $payload)
                && !is_array($payload['billing'])) {
                throw SifException::validation('Invalid simplified invoice recipient billing');
            }
            $billing = $payload['billing'] ?? [];
            if (array_key_exists('name', $billing)) {
                if (!FiscalTextXmlGuard::hasMeaningfulXmlCharacters($billing['name'])) {
                    throw SifException::validation('Invalid simplified invoice recipient name XML');
                }
                self::assertAeatRecipientNameLength($billing['name']);
            }
            return;
        }
        $billing = $payload['billing'] ?? null;
        if (!is_array($billing)) {
            throw SifException::validation('Full fiscal invoice requires frozen recipient billing');
        }
        foreach (['name', 'address', 'cp', 'city', 'country'] as $field) {
            $value = $billing[$field] ?? null;
            // Presence must be meaningful UTF-8, not just nonempty under
            // ASCII trim (which accepts a field of Unicode whitespace).
            if (!FiscalTextXmlGuard::hasMeaningfulXmlCharacters($value)) {
                throw SifException::validation(
                    'Missing mandatory full invoice recipient field: billing.' . $field
                );
            }
        }
        // In both complete and simplified invoices, mirror the immutable
        // AEAT NombreRazon length limit before issuing fiscal records.
        self::assertAeatRecipientNameLength($billing['name']);

        // UC-087 / UC-128: the confirmed ES recipient must retain an actual
        // province at the immutable fiscal boundary, including direct issuers.
        // Country is checked canonically by the identification guard below.
        // A non-ES domicile does not acquire a fictitious Spanish province.
        if (($billing['country'] ?? null) === 'ES'
            && (!is_string($billing['province'] ?? null)
                || !FiscalTextXmlGuard::hasMeaningfulXmlCharacters($billing['province']))) {
            throw SifException::validation('Full ES invoice recipient requires billing.province');
        }

        // A province outside ES is optional. If one was explicitly
        // supplied, it must still be a meaningful XML-safe fiscal text;
        // otherwise malformed bytes could enter an immutable snapshot and
        // later corrupt the PDF even though the field is not in AEAT XML.
        if (($billing['country'] ?? null) !== 'ES'
            && array_key_exists('province', $billing)
            && !FiscalTextXmlGuard::isAbsentOrMeaningful($billing['province'])) {
            throw SifException::validation('Invalid optional foreign invoice recipient province');
        }

        // Apply the same guard at fiscal freeze and at the early invoice
        // intake validator; it is idempotent and never normalizes frozen data.
        self::assertCanonicalRecipientForDocument($payload);

        // UC-087: seal only a classified AEAT identifier. IDOtro issuance
        // remains fail-closed until separately authorized; foreign domicile
        // with a confirmed Spanish NIF can use the NIF representation.
        FiscalRecipientIdentificationBoundary::assertReadyToIssue($billing);
    }

    /**
     * The canonical AEAT mapper validates billing.name length even for F2.
     * Count Unicode code points just as its textLength() does; this does not
     * authorize a fiscal country/id type or require any F2 postal field.
     */
    private static function assertAeatRecipientNameLength(string $name): void
    {
        $characters = preg_match_all('/./us', trim($name));
        if (!is_int($characters) || $characters > 120) {
            throw SifException::validation('Fiscal recipient name exceeds AEAT 120-character maximum');
        }
    }

    /**
     * UC-087: direct/manual invoice intake and immutable registration must
     * agree on the exact recipient bytes shown on the fiscal PDF. An AEAT
     * mapper may uppercase/trim an explicit document type or trim IDOtro's
     * ASCII edges; silently doing so only at fiscal mapping makes the
     * later immutable PDF disagree with the record.
     *
     * F2/R5 retain their historical recipient exception. Other metadata
     * are classified separately by FiscalRecipientIdentificationBoundary.
     */
    public static function assertCanonicalRecipientForDocument(array $payload): void
    {
        $type = strtoupper(trim((string) ($payload['type'] ?? '')));
        if (in_array($type, ['F2', 'R5'], true)) {
            return;
        }

        $billing = $payload['billing'] ?? null;
        if (!is_array($billing)) {
            throw SifException::validation('Full fiscal invoice requires frozen recipient billing');
        }

        if (array_key_exists('id_type', $billing)
            && (!is_string($billing['id_type'])
                || trim($billing['id_type']) !== $billing['id_type']
                || strtoupper($billing['id_type']) !== $billing['id_type'])) {
            throw SifException::validation('Full invoice recipient requires canonical billing.id_type');
        }

        // The current IDOtro issuance flag remains OFF. Reject malformed
        // fiscal documents with 422 before either gate (409) or DB sequence.
        if (in_array($billing['id_type'] ?? null, ['02', '03', '04', '05', '06'], true)
            && is_string($billing['nif'] ?? null)
            && trim($billing['nif']) !== $billing['nif']) {
            throw SifException::validation('Full foreign invoice recipient requires canonical billing.nif');
        }
    }

    /** The renderer never substitutes an absent VAT quota or classification. */
    private function assertPdfTaxHeaderBeforeFreezing(array $payload): void
    {
        $totals = $payload['totals'] ?? null;
        if (!is_array($totals)) {
            throw SifException::validation('Missing mandatory PDF tax header totals');
        }
        foreach (['taxable_base', 'iva_import'] as $field) {
            if (!is_numeric($totals[$field] ?? null)) {
                throw SifException::validation('Missing mandatory PDF tax field: totals.' . $field);
            }
        }
        if (!is_string($totals['iva_regim'] ?? null)
            || trim($totals['iva_regim']) === '') {
            throw SifException::validation('Missing mandatory PDF tax field: totals.iva_regim');
        }
    }

    /** Read-only preflight of the very same issuer/system identity used at freeze. */
    public function assertRuntimeReady(): void
    {
        (new FiscalMapper())->assertQualifiedRuntimeIdentity($this->runtimeIdentity());
    }

    /** Public invoice identity only; no runtime system identity/credentials. */
    public function previewIssuer(): array
    {
        return $this->runtimeIdentity()['issuer'];
    }

    private function runtimeIdentity(): array
    {
        $environment = strtoupper(trim((string) (getenv('SIF_ENV') ?: 'LOCAL')));
        $qualified = in_array(
            $environment,
            ['PROD', 'PRODUCTION', 'PRE', 'PREPROD', 'PREPRODUCTION'],
            true
        );
        // A fiscal ALTA must NEVER freeze a guessed issuer in DEV, PRE or
        // PROD. Only explicit LOCAL/TEST fixtures may use the legal-name
        // fallback; their records are not a deployment configuration.
        $issuerNameRequired = !in_array($environment, ['LOCAL', 'TEST'], true);

        $issuerNif = self::runtimeIssuerNif();
        $issuerName = $this->runtimeValue(
            'SIF_ISSUER_NAME',
            'Associació per al Desenvolupament Infantil i Familiar PrisMa',
            $issuerNameRequired
        );
        // Freeze the fiscal postal address at issuance, never at PDF output.
        $issuerPostal = [
            'address' => trim((string) (getenv('SIF_ISSUER_ADDRESS') ?: '')),
            'postal_code' => trim((string) (getenv('SIF_ISSUER_POSTAL_CODE') ?: '')),
            'city' => trim((string) (getenv('SIF_ISSUER_CITY') ?: '')),
            'province' => trim((string) (getenv('SIF_ISSUER_PROVINCE') ?: '')),
            'country' => trim((string) (getenv('SIF_ISSUER_COUNTRY') ?: '')),
        ];
        // Renderer::issuerAddressMetadata() rejects missing fields and
        // values over 250 bytes even in DEV. Fail before immutable issuance.
        foreach ([
            'address' => 'SIF_ISSUER_ADDRESS',
            'postal_code' => 'SIF_ISSUER_POSTAL_CODE',
            'city' => 'SIF_ISSUER_CITY',
            'country' => 'SIF_ISSUER_COUNTRY',
        ] as $field => $name) {
            if ($issuerPostal[$field] === '') {
                throw SifException::validation("Missing required fiscal issuer setting {$name}");
            }
            if (strlen($issuerPostal[$field]) > 250) {
                throw SifException::validation("Fiscal issuer setting {$name} exceeds PDF limit (250 bytes)");
            }
        }
        if (strlen($issuerPostal['province']) > 250) {
            throw SifException::validation('Fiscal issuer setting SIF_ISSUER_PROVINCE exceeds PDF limit (250 bytes)');
        }

        $systemName = $this->runtimeValue(
            'SIF_AEAT_SYSTEM_NAME',
            'SIF PrisMa',
            $qualified
        );
        $systemId = $this->runtimeValue(
            'SIF_AEAT_SYSTEM_ID',
            'PM',
            $qualified
        );
        $systemVersion = $this->runtimeValue(
            'SIF_AEAT_SYSTEM_VERSION',
            'dev',
            $qualified
        );
        $installationId = $this->runtimeValue(
            'SIF_AEAT_INSTALLATION_ID',
            'LOCAL',
            $qualified
        );

        $producerNif = trim((string) (getenv('SIF_AEAT_SYSTEM_PRODUCER_NIF') ?: $issuerNif));
        $producerName = trim((string) (getenv('SIF_AEAT_SYSTEM_PRODUCER_NAME') ?: $issuerName));

        if ($producerNif === '' || $producerName === '') {
            throw SifException::validation('Missing AEAT system producer identity');
        }

        return [
            'issuer' => array_merge([
                'name' => $issuerName,
                'nif' => strtoupper($issuerNif),
            ], $issuerPostal),
            'system' => [
                'producer_name' => $producerName,
                'producer_nif' => strtoupper($producerNif),
                'name' => $systemName,
                'id' => $systemId,
                'version' => $systemVersion,
                'installation_id' => $installationId,
            ],
        ];
    }

    /** Shared by immutable freeze and UC-088's explicit issuer intake guard. */
    public static function runtimeIssuerNif(): string
    {
        $qualified = in_array(
            strtoupper(trim((string) (getenv('SIF_ENV') ?: 'DEVELOPMENT'))),
            ['PROD', 'PRODUCTION', 'PRE', 'PREPROD', 'PREPRODUCTION'], true
        );
        $nif = trim((string) (getenv('SIF_ISSUER_NIF') ?: ''));
        if ($nif === '') {
            if ($qualified) throw SifException::validation('Missing required AEAT runtime setting SIF_ISSUER_NIF');
            $nif = 'G00000000';
        }
        if ($qualified && strtoupper($nif) === 'G00000000') {
            throw SifException::validation('Placeholder issuer NIF is forbidden in qualified AEAT environments');
        }
        return $nif;
    }

    private function runtimeValue(string $name, string $developmentDefault, bool $required): string
    {
        $value = trim((string) (getenv($name) ?: ''));

        if ($value !== '') {
            return $value;
        }

        if ($required) {
            throw SifException::validation("Missing required AEAT runtime setting {$name}");
        }

        return $developmentDefault;
    }

    private function sourceType(array $payload): string
    {
        $value = trim((string) ($payload['source_type'] ?? ''));
        if ($value !== '') {
            return strtoupper($value);
        }

        $firstLine = $payload['lines'][0] ?? null;
        if (is_array($firstLine)) {
            $value = trim((string) ($firstLine['source_type'] ?? ''));
            if ($value !== '') {
                return strtoupper($value);
            }
        }

        $firstRelation = $payload['relations'][0] ?? null;
        if (is_array($firstRelation)) {
            $value = trim((string) ($firstRelation['source_type'] ?? ''));
            if ($value !== '') {
                return strtoupper($value);
            }
        }

        return 'INVOICE';
    }
}
