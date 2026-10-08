<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

final class HistoricalInvoicePreflightEvidenceVerifier
{
    public function verify(
        string $evidenceFile,
        string $expectedPayloadHash
    ): array {
        $evidenceFile = trim($evidenceFile);
        $expectedPayloadHash = strtolower(trim($expectedPayloadHash));

        if (preg_match('/^[0-9a-f]{64}$/D', $expectedPayloadHash) !== 1) {
            throw SifException::validation('Invalid historical payload hash');
        }

        $real = $evidenceFile === '' ? false : realpath($evidenceFile);
        if ($real === false || !is_file($real) || !is_readable($real)) {
            throw SifException::unavailable(
                'Historical migration preflight evidence is not available'
            );
        }
        if (is_link($evidenceFile)) {
            throw SifException::validation(
                'Historical migration preflight evidence must not be a symlink'
            );
        }

        $sifRoot = realpath(dirname(__DIR__, 2));
        if ($sifRoot !== false
            && ($real === $sifRoot || str_starts_with($real, $sifRoot . DIRECTORY_SEPARATOR))
        ) {
            throw SifException::validation(
                'Historical migration preflight evidence must be outside the SIF release tree'
            );
        }

        if (PHP_OS_FAMILY !== 'Windows') {
            $permissions = fileperms($real);
            if (!is_int($permissions) || (($permissions & 0077) !== 0)) {
                throw SifException::validation(
                    'Historical migration preflight evidence must be private'
                );
            }
        }

        $raw = file_get_contents($real);
        if (!is_string($raw) || $raw === '') {
            throw SifException::validation(
                'Historical migration preflight evidence is empty'
            );
        }

        try {
            $evidence = json_decode($raw, true, 64, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw SifException::validation(
                'Historical migration preflight evidence is invalid JSON'
            );
        }

        if (!is_array($evidence)
            || ($evidence['ok'] ?? null) !== true
            || ($evidence['scope'] ?? null) !== 'historical_invoice_preflight'
            || ($evidence['read_only'] ?? null) !== true
            || ($evidence['production_authorized'] ?? null) !== false
            || ($evidence['ready_for_controlled_migration'] ?? null) !== true
            || strtolower(trim((string) ($evidence['environment'] ?? ''))) !== 'preproduction'
        ) {
            throw SifException::conflict(
                'Historical migration preflight evidence is not an approved preproduction result'
            );
        }

        $checks = is_array($evidence['checks'] ?? null) ? $evidence['checks'] : [];
        foreach ([
            'source_rows_valid',
            'existing_imports_unambiguous',
            'existing_imports_consistent',
            'candidate_payloads_complete',
            'candidate_payloads_valid',
            'single_issuer_mode',
            'single_issuer_configured',
            'document_storage_configured',
            'legacy_mutation_guard_enabled',
            'uc007_query_enabled',
        ] as $check) {
            if (($checks[$check] ?? null) !== true) {
                throw SifException::conflict(
                    'Historical migration preflight evidence has failed required checks'
                );
            }
        }

        if (array_key_exists('candidate_payloads_scope_exact', $checks)
            && ($checks['candidate_payloads_scope_exact'] ?? null) !== true
        ) {
            throw SifException::conflict(
                'Historical migration preflight evidence contains candidates outside the approved scope'
            );
        }

        if (array_key_exists('candidate_payloads_match_legacy_source', $checks)
            && ($checks['candidate_payloads_match_legacy_source'] ?? null) !== true
        ) {
            throw SifException::conflict(
                'Historical migration preflight evidence contains a candidate that does not match its legacy source'
            );
        }

        $candidateFound = false;
        $results = $evidence['candidates']['results'] ?? [];
        if (is_array($results)) {
            foreach ($results as $candidate) {
                if (!is_array($candidate) || ($candidate['ok'] ?? null) !== true) {
                    continue;
                }

                $payloadHash = strtolower(trim((string) ($candidate['payload_hash'] ?? '')));
                $sourceMatch = $candidate['source_match'] ?? null;
                $legacyMaterialHash = strtolower(trim((string) (
                    $candidate['legacy_material_hash'] ?? ''
                )));

                if ($sourceMatch === false) {
                    continue;
                }
                if ($sourceMatch === true
                    && preg_match('/^[0-9a-f]{64}$/D', $legacyMaterialHash) !== 1
                ) {
                    continue;
                }

                if ($payloadHash !== '' && hash_equals($expectedPayloadHash, $payloadHash)) {
                    $candidateFound = true;
                    break;
                }
            }
        }

        if (!$candidateFound) {
            throw SifException::conflict(
                'Historical migration payload is not covered by preproduction evidence'
            );
        }

        return [
            'ok' => true,
            'evidence_hash' => hash('sha256', $raw),
            'payload_hash' => $expectedPayloadHash,
            'environment' => 'preproduction',
        ];
    }
}
