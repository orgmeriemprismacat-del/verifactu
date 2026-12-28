<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * Resolves pre-approved, DS_ORDER-specific payer/fund-owner evidence.
 * The rows have to be written by a separate authenticated reconciliation
 * process; this class does NOT certify evidence based on the fiscal PAYER.
 */
final class SharedReceiptVerifiedOwnerResolver
{
    /**
     * @param list<array<string,mixed>> $frozenCoverage
     * @return array{payer:array{type:string,ref:string},owners:array<int,array<string,mixed>>}
     */
    public function resolve(\PDO $db, array $route, array $frozenCoverage, bool $includeEvidenceSource = false): array
    {
        if (!$db->inTransaction()) {
            throw SifException::conflict('Shared ownership must be verified in SIF transaction');
        }
        $dsOrder = (string) ($route['receipt_reference'] ?? '');
        $operation = strtolower((string) ($route['uuid_operation'] ?? ''));
        $idpag = $route['idpag'] ?? null;
        if ($dsOrder === '' || !is_int($idpag) || $idpag <= 0
            || !preg_match('/^[0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12}$/D', $operation)) {
            throw SifException::validation('Shared owner resolution lacks verified fiscal route');
        }
        $stmt = $db->prepare(
            'SELECT DS_ORDER, UUID_OPERATION, IDPAG, ID_INSC,
                    PAYER_TYPE, PAYER_REF, OWNER_TYPE, OWNER_REF,
                    OWNERSHIP_BASIS, EVIDENCE_SOURCE, EVIDENCE_REF,
                    VERIFIED_BY, VERIFIED_AT
             FROM shared_receipt_verified_owner WHERE DS_ORDER = ?
             ORDER BY ID_INSC FOR UPDATE'
        );
        if (!$stmt instanceof \PDOStatement || !$stmt->execute([$dsOrder])) {
            throw new \RuntimeException('Verified receipt ownership read failed');
        }
        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        if ($rows === [] || !is_array($rows)) {
            throw SifException::conflict('Missing approved payer and fund owner evidence for Redsys receipt');
        }
        $payer = null;
        $owners = [];
        foreach ($rows as $row) {
            $type = (string) $row['PAYER_TYPE'];
            $ref = trim((string) $row['PAYER_REF']);
            $ownerType = (string) $row['OWNER_TYPE'];
            $ownerRef = trim((string) $row['OWNER_REF']);
            $basis = (string) $row['OWNERSHIP_BASIS'];
            $source = (string) $row['EVIDENCE_SOURCE'];
            $evidence = trim((string) $row['EVIDENCE_REF']);
            $id = (int) $row['ID_INSC'];
            if (strtolower((string) $row['UUID_OPERATION']) !== $operation
                || (int) $row['IDPAG'] !== $idpag || $id <= 0
                || !in_array($type, ['PERSON', 'ENTITY'], true)
                || !in_array($ownerType, ['PERSON', 'ENTITY'], true)
                || $ref === '' || $ownerRef === ''
                || !in_array($source, ['PROVIDER_VERIFIED','ACCOUNTING_APPROVED'], true)
                || $evidence === '' || trim((string) $row['VERIFIED_BY']) === ''
                || trim((string) $row['VERIFIED_AT']) === ''
                || !in_array($basis, ['DIRECT','THIRD_PARTY','ASSIGNMENT'], true)
                || ($basis === 'DIRECT' && ($type !== $ownerType || $ref !== $ownerRef))
                || ($basis !== 'DIRECT' && ($type === $ownerType && $ref === $ownerRef))
                || isset($owners[$id])) {
                throw SifException::conflict('Untrusted or inconsistent immutable shared ownership evidence');
            }
            // Managed CURS certificates are never accepted after expiry,
            // revocation or missing audit history, even by a legacy caller.
            // Existing unmarked PACK/GRUP/UC090 certificates retain their path.
            $managed=null;
            if (str_starts_with($evidence,'course-owner-v1:')) {
                if (($row['DS_ORDER']??null)!==$dsOrder||$row['EVIDENCE_REF']!==$evidence
                    ||$row['PAYER_REF']!==$ref||$row['OWNER_REF']!==$ownerRef) {
                    throw SifException::conflict('Managed certificate exact identity mismatch');
                }
                try {
                    $lifecycle=CourseReceiptOwnershipJournal::load($db,$row);
                } catch (\DomainException|\JsonException $e) {
                    throw SifException::conflict('Managed receipt certificate history invalid');
                }
                $managed=$lifecycle['proof'];
                // A managed certificate is valid only for the original
                // confirmed coverage, never for a pre-charge or stale route.
                if ($lifecycle['active']!==true
                    ||($route['uuid_payment']??null)!==$managed['uuid_payment']
                    ||($route['coverage_fingerprint']??null)!==$managed['coverage_fingerprint']) {
                    throw SifException::conflict('Managed receipt certificate no longer current for this charge');
                }
                try {
                    CourseReceiptOwnershipSource::assertCurrent($db,$row,$lifecycle);
                } catch (\Throwable $e) {
                    throw SifException::conflict('Managed receipt certificate independent source no longer current');
                }
            }
            if ($payer !== null && ($payer['type'] !== $type || $payer['ref'] !== $ref)) {
                throw SifException::conflict('One external Redsys CHARGE has conflicting real payers');
            }
            $payer = ['type' => $type, 'ref' => $ref];
            $owners[$id] = [
                'type' => $ownerType, 'ref' => $ownerRef,
                'ownership_basis' => $basis, 'evidence_ref' => $evidence,
            ];
            // Internal opt-in only; preserve the existing consumer's exact output.
            if ($includeEvidenceSource) {
                // The SQL collation is case-insensitive. The independent approval
                // must identify the exact receipt and exact canonical references,
                // not an alias or a trimmed variant of a certified identity.
                if (($row['DS_ORDER']??null)!==$dsOrder
                    || (string)$row['IDPAG']!==(string)$idpag
                    || (string)$row['ID_INSC']!==(string)$id
                    || $row['PAYER_REF']!==$ref||$row['OWNER_REF']!==$ownerRef
                    || $row['EVIDENCE_REF']!==$evidence) {
                    throw SifException::conflict('Exact verified receipt certificate mismatch');
                }
                $owners[$id]['evidence_source'] = $source;
                // Canonical identity of this immutable certificate. Include the
                // reviewer and date in the digest, never disclose them or PII.
                $owners[$id]['certificate_fingerprint'] = CourseReceiptOwnershipJournal::fingerprint($row);
                if ($managed!==null) $owners[$id]['managed_approval']=[
                    'proof_reference_hash'=>$managed['proof_reference_hash'],'proof_hash'=>$managed['proof_hash'],
                    'valid_until'=>$managed['valid_until'],
                ];
            }
        }
        $expected = [];
        foreach ($frozenCoverage as $row) {
            $id = $row['id_insc'] ?? null;
            if (!is_int($id) || $id <= 0) {
                throw SifException::conflict('Frozen fiscal line lacks enrollment identity');
            }
            $expected[$id] = true;
        }
        ksort($expected, SORT_NUMERIC);
        ksort($owners, SORT_NUMERIC);
        if (array_keys($owners) !== array_keys($expected)) {
            throw SifException::conflict('Missing or foreign owner evidence for one shared enrollment');
        }
        return ['payer' => $payer, 'owners' => $owners];
    }
}
