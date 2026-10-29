<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * Offline, fail-closed adapter for UC-011.
 *
 * Does not query databases, import invoices, reserve numbers or send anything
 * to AEAT. Source rows and reviewed evidence must be supplied separately.
 * In particular, grouping a set of registrations does not prove that every
 * registration appears on a specific invoice.
 */
final class HistoricalInvoiceLegacyPayloadAdapter
{
    public function __construct(
        private ?HistoricalInvoicePayloadBuilder $builder = null
    ) {
        $this->builder ??= new HistoricalInvoicePayloadBuilder();
    }

    /**
     * @param array<string,mixed> $invoice One historical gestio.factures row
     * @param list<array<string,mixed>> $links Matching gestio.facts_rels rows
     * @param array<string,mixed> $evidence Independently reviewed fiscal facts
     * @return array{read_only:bool,source:array<string,mixed>,payload:array<string,mixed>}
     */
    public function prepare(array $invoice, array $links, array $evidence): array
    {
        // Reject ambiguous legacy rows before any fiscal payload is built.
        $id = $this->positiveInt($invoice['id'] ?? null, 'legacy invoice id');
        $number = trim((string) ($invoice['num'] ?? ''));
        if (preg_match('/^([AR])(\d{4})\/0*(\d+)$/iD', $number, $match) !== 1) {
            throw SifException::validation('Legacy invoice number must be A/R + year + sequence');
        }

        $series = strtoupper($match[1]);
        $year = (int) $match[2];
        $sequence = (int) $match[3];
        if ($year < 1 || $sequence < 1
            || strtoupper(trim((string) ($invoice['tipus'] ?? ''))) !== $series
            || $this->positiveInt($invoice['any'] ?? null, 'legacy year') !== $year
            || $this->positiveInt($invoice['ordre'] ?? null, 'legacy order') !== $sequence
        ) {
            throw SifException::validation('Legacy invoice number and series/year/order disagree');
        }

        $entity = trim((string) ($invoice['entitat'] ?? ''));
        if ($entity === '' || strlen($entity) > 5 || !preg_match('/^[a-z0-9_-]+$/iD', $entity)) {
            throw SifException::validation('Invalid legacy invoice entity');
        }
        if ($links === []) {
            // The 28/10 GESTIO dump has zero facts_rels: require independent
            // source-document evidence; never generate inscription relations.
            $sourceHash = (string) ($evidence['source_dump_sha256'] ?? '');
            if (($evidence['legacy_relation_absence_verified'] ?? null) !== true
                || ($evidence['independent_document_source_reviewed'] ?? null) !== true
                || preg_match('/^[a-f0-9]{64}$/D', $sourceHash) !== 1) {
                throw SifException::validation('Legacy source links absent: independently reviewed evidence required');
            }
        }

        $group = $this->nullablePositiveInt(
            $invoice['factura_relacionada'] ?? null,
            'legacy invoice business group'
        );
        $relationIds = [];
        foreach ($links as $link) {
            if (!is_array($link)) {
                throw SifException::validation('Invalid legacy invoice relation');
            }
            if (strtoupper(trim((string) ($link['TIPUS'] ?? ''))) !== $series
                || $this->positiveInt($link['ANY'] ?? null, 'legacy relation year') !== $year
                || $this->positiveInt($link['ORDRE'] ?? null, 'legacy relation order') !== $sequence
                || strcasecmp(trim((string) ($link['ENTITAT'] ?? '')), $entity) !== 0
            ) {
                throw SifException::validation('Legacy relation belongs to a different invoice');
            }

            $state = strtolower(trim((string) ($link['ESTAT'] ?? '')));
            if ($state !== 'generada') {
                throw SifException::validation(
                    'Historical import blocked: legacy relation is not confirmed generated/non-VERIFACTU'
                );
            }
            $linkGroup = $this->positiveInt(
                $link['FACTURA_RELACIONADA'] ?? null,
                'legacy relation business group'
            );
            if ($group === null || $group !== $linkGroup) {
                throw SifException::validation('Legacy invoice and relation groups disagree');
            }
            $relationIds[] = $this->positiveInt($link['ID'] ?? null, 'legacy relation ID');
        }

        if (count(array_unique($relationIds)) !== count($relationIds)) {
            throw SifException::validation('Duplicate legacy relation IDs');
        }
        foreach (['original_invoice_verified', 'non_verifactu_verified', 'fiscal_details_verified'] as $flag) {
            if (($evidence[$flag] ?? null) !== true) {
                throw SifException::validation("Missing reviewed historical evidence: {$flag}");
            }
        }
        $reviewer = trim((string) ($evidence['reviewer_id'] ?? ''));
        $reviewReference = trim((string) ($evidence['review_reference'] ?? ''));
        if ($reviewer === '' || strlen($reviewer) > 80
            || $reviewReference === '' || strlen($reviewReference) > 160
        ) {
            throw SifException::validation('A reviewer and documentary reference are required');
        }
        $eFact = $this->binaryFlag($invoice['E_FACT'] ?? null, 'legacy E_FACT');
        if (!array_key_exists('emesa_abans_cobrament', $evidence)) {
            throw SifException::validation('Missing explicit historical before-payment evidence');
        }
        $beforePayment = $this->binaryFlag(
            $evidence['emesa_abans_cobrament'],
            'historical before-payment evidence'
        );

        // Tax rates, exemption reason, original line allocation, issuer and
        // payment timing must NEVER be inferred from the single legacy total.
        foreach (['issuer', 'billing', 'totals', 'lines'] as $field) {
            if (!is_array($evidence[$field] ?? null) || $evidence[$field] === []) {
                throw SifException::validation("Missing verified historical {$field}");
            }
        }
        // The legacy ENTITAT code is not a NIF. Mapping to a specific
        // fiscal issuer must be reviewed independently, not guessed.
        if (($evidence['issuer_mapping_verified'] ?? null) !== true
            || strcasecmp(trim((string) ($evidence['issuer_legacy_entity'] ?? '')), $entity) !== 0
        ) {
            throw SifException::validation('Legacy entity-to-fiscal-issuer mapping is not verified');
        }

        // Avoid quietly replacing an original recipient with a different one.
        // A genuine historic correction requires a separate reviewed exception.
        $originalNif = strtoupper(trim((string) ($invoice['cif'] ?? '')));
        $reviewedNif = strtoupper(trim((string) ($evidence['billing']['nif'] ?? '')));
        if ($originalNif !== '' && $originalNif !== $reviewedNif) {
            throw SifException::validation('Reviewed billing NIF differs from legacy invoice');
        }
        // R source, parent UUID and mode require independent reviewed evidence.
        $rectification = $series === 'R'
            ? HistoricalRectificationEvidence::prepare($evidence, $id)
            : null;
        if ($series !== 'R' && array_key_exists('rectification', $evidence)) {
            throw SifException::validation('Ordinary invoice cannot carry rectification evidence');
        }
        $type = trim((string) ($evidence['fiscal_type'] ?? ''));
        if ($type === '') {
            throw SifException::validation('Historical fiscal type must be explicitly verified (especially R1-R5)');
        }

        $total = $this->moneyCents($invoice['import'] ?? null, 'legacy invoice total');
        $evidenceTotal = $this->moneyCents($evidence['totals']['total'] ?? null, 'reviewed invoice total');
        if ($total !== $evidenceTotal) {
            throw SifException::validation('Legacy invoice total differs from independently reviewed lines/totals');
        }

        // The only automatic link is to the original historical invoice ID.
        // Even a verified group does not imply that all its enrolments appear
        // on the individual document. Explicit enrolment evidence is required.
        $relations = [[
            'source_type' => 'HISTORIC_WEB_FACTURES',
            'source_id' => $id,
            'relation_type' => 'HISTORIC_LINK',
            'factura_relacionada' => $group,
            'visible_alumne' => 0,
        ]];
        $enrollments = $evidence['verified_inscription_ids'] ?? [];
        if (!is_array($enrollments)) {
            throw SifException::validation('Invalid explicitly verified enrolment IDs');
        }
        if ($enrollments !== []) {
            if (($evidence['per_document_inscriptions_verified'] ?? null) !== true) {
                throw SifException::validation('Group membership alone is not enrolment evidence');
            }
        }
        $dedupe = [];
        foreach ($enrollments as $enrollment) {
            $enrollmentId = $this->positiveInt($enrollment, 'verified enrolment ID');
            if (isset($dedupe[$enrollmentId])) {
                throw SifException::validation('Duplicate enrolment evidence');
            }
            $dedupe[$enrollmentId] = true;
            $relations[] = [
                'source_type' => 'INSCRIPCIO',
                'source_id' => $enrollmentId,
                'relation_type' => 'ORIGIN',
                'factura_relacionada' => $group,
                'visible_alumne' => 0,
            ];
        }
        if ($beforePayment === 1 && $enrollments === []) {
            throw SifException::validation('Before-payment invoice requires verified inscription origins');
        }

        $raw = [
            'num_visible' => $number,
            'series' => $series,
            'year' => $year,
            'num_seq' => $sequence,
            'type' => $type,
            'idempotency_key' => 'HISTORIC|LEGACY:' . strtoupper($entity) . ':' . $id,
            'legacy_id' => $id,
            'issue_date' => trim((string) ($invoice['data'] ?? '')),
            'payment_date' => $this->verifiedHistoricalPaymentDate($invoice['data_pagament'] ?? null),
            'E_FACT' => $eFact,
            'emesa_abans_cobrament' => $beforePayment,
            'payment_status' => 'UNKNOWN',
            'issuer' => $evidence['issuer'],
            'billing' => $evidence['billing'],
            'totals' => $evidence['totals'],
            'lines' => $evidence['lines'],
            'relations' => $relations,
            'created_by' => $reviewer,
            'actor_id' => $reviewer,
            'actor_type' => 'HUMAN',
        ];
        // An archived historical original is a separate byte-verification
        // workflow. Keep the review indicator without passing unverified
        // path/hash into the canonical fiscal invoice INSERT.
        $documentEvidenceSupplied = isset($evidence['document']);
        // No document bytes are verified in this offline adapter: every new
        // invoice still needs a separate custody check, even when no original
        // file metadata is available at all.
        $documentCustodyPending = true;
        if ($documentEvidenceSupplied && !is_array($evidence['document'])) {
            throw SifException::validation('Invalid historical document custody evidence');
        }
        if ($rectification !== null) {
            $raw['rectification'] = $rectification;
        }

        $payload = $this->builder->build($raw);

        return [
            'read_only' => true,
            'source' => [
                'legacy_invoice_id' => $id,
                'legacy_entity' => $entity,
                'legacy_relation_ids' => $relationIds,
                'factura_relacionada' => $group,
                'explicit_inscription_count' => count($enrollments),
                'payment_status_not_inferred' => true,
                'document_custody_pending' => $documentCustodyPending,
                'document_evidence_supplied' => $documentEvidenceSupplied,
                'legacy_e_fact_is_electronic' => true,
                'review_reference_sha256' => hash('sha256', $reviewReference),
            ],
            'payload' => $payload,
        ];
    }

    private function verifiedHistoricalPaymentDate(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (!is_string($value)) {
            throw SifException::validation('Invalid historical payment date format');
        }
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $value);
        $errors = \DateTimeImmutable::getLastErrors();
        if ($date === false
            || ($errors !== false && ($errors['warning_count'] !== 0 || $errors['error_count'] !== 0))
            || $date->format('Y-m-d H:i:s') !== $value) {
            throw SifException::validation('Historical payment date requires manual review');
        }
        return $value;
    }

    private function positiveInt(mixed $value, string $name): int
    {
        if (!is_int($value) && !(is_string($value) && ctype_digit($value))) {
            throw SifException::validation("Invalid {$name}");
        }
        $parsed = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($parsed === false) {
            throw SifException::validation("Invalid {$name}");
        }
        return $parsed;
    }

    private function nullablePositiveInt(mixed $value, string $name): ?int
    {
        return $value === null || $value === ''
            ? null
            : $this->positiveInt($value, $name);
    }

    private function binaryFlag(mixed $value, string $name): int
    {
        if (!in_array($value, [0, 1, '0', '1'], true)) {
            throw SifException::validation("Invalid {$name}");
        }
        return (int) $value;
    }

    private function moneyCents(mixed $value, string $name): int
    {
        if (!is_string($value) && !is_int($value) && !is_float($value)) {
            throw SifException::validation("Invalid {$name}");
        }
        $number = trim((string) $value);
        if (!preg_match('/^-?\d+(?:\.\d{1,2})?$/D', $number)) {
            throw SifException::validation("Invalid {$name}");
        }
        $negative = str_starts_with($number, '-');
        $parts = explode('.', ltrim($number, '-'));
        $whole = (int) $parts[0];
        $cents = (int) str_pad($parts[1] ?? '', 2, '0', STR_PAD_RIGHT);
        return ($negative ? -1 : 1) * ($whole * 100 + $cents);
    }
}
