<?php

namespace Prisma\Sif\Repository;

use Prisma\Sif\Database\CommercialOperationPartyDocumentCapacityGuard;
use Prisma\Sif\Exception\SifException;

// The shared PDO guard is co-located in the commercial repository already
// included by the canonical PAY release manifest.
require_once __DIR__ . '/CommercialOperationRepository.php';

final class CommercialOperationPartyRepository
{
    public function insert(\PDO $db, array $party): array
    {
        CommercialOperationPartyDocumentCapacityGuard::assertRoleValue($party['party_role'], $party['nif_cif']);
        if ($party['party_role'] === 'PARTICIPANT' && $party['nif_cif'] !== null) {
            // Also protect an incomplete replay that creates its missing party.
            CommercialOperationPartyDocumentCapacityGuard::assertParticipantFits($db, $party['nif_cif']);
        }
        return $this->persist($db, $party);
    }

    /** Explicit academic context; never a way to widen a fiscal party's limit. */
    public function insertAcademicBeneficiary(\PDO $db, array $party): array
    {
        self::assertAcademicBeneficiaryRole($party['party_role']);
        CommercialOperationPartyDocumentCapacityGuard::assertRoleValue('PARTICIPANT', $party['nif_cif']);
        if ($party['nif_cif'] !== null) {
            CommercialOperationPartyDocumentCapacityGuard::assertParticipantFits($db, $party['nif_cif']);
        }
        return $this->persist($db, $party);
    }

    public static function assertAcademicBeneficiaryRole(string $role): void
    {
        if (preg_match('/^[A-Z][A-Z0-9_]{1,29}$/D', $role) !== 1
            || in_array($role, ['PAYER', 'BILLING_RECIPIENT', 'BANK_PAYER',
                'INVOICE_PAYER', 'INVOICE_RECIPIENT', 'FISCAL_RECIPIENT'], true)) {
            throw SifException::validation('Academic beneficiary role cannot represent a fiscal party');
        }
    }

    private function persist(\PDO $db, array $party): array
    {
        CommercialPdoBoundary::run(
            $db,
            'INSERT INTO commercial_operation_party (
                UUID_OPERATION, PARTY_KEY, PARTY_ROLE, LEGACY_PERSON_ID,
                NIF_CIF, NOM_RAO, EMAIL, PRODUCT_CODE, PRODUCT_EDITION,
                LINE_AMOUNT, SNAPSHOT_JSON
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [
            $party['uuid_operation'],
            $party['party_key'],
            $party['party_role'],
            $party['legacy_person_id'],
            $party['nif_cif'],
            $party['nom_rao'],
            $party['email'],
            $party['product_code'],
            $party['product_edition'],
            $party['line_amount'],
            $party['snapshot_json'],
        ]);

        return [
            'uuid_operation' => $party['uuid_operation'],
            'party_key' => $party['party_key'],
            'party_role' => $party['party_role'],
        ];
    }

    public function find(
        \PDO $db,
        string $uuidOperation,
        string $partyKey,
        string $partyRole,
        bool $forUpdate = false
    ): ?array {
        $sql = 'SELECT * FROM commercial_operation_party
                WHERE UUID_OPERATION = ? AND PARTY_KEY = ? AND PARTY_ROLE = ?';
        if ($forUpdate) {
            $sql .= ' FOR UPDATE';
        }

        return CommercialPdoBoundary::one(
            CommercialPdoBoundary::run($db, $sql, [$uuidOperation, $partyKey, $partyRole])
        );
    }

    public function findByOperationAndRole(
        \PDO $db,
        string $uuidOperation,
        string $partyRole,
        bool $forUpdate = false
    ): ?array {
        $sql = 'SELECT * FROM commercial_operation_party
                WHERE UUID_OPERATION = ? AND PARTY_ROLE = ?
                ORDER BY PARTY_KEY
                LIMIT 2';
        if ($forUpdate) {
            $sql .= ' FOR UPDATE';
        }

        $rows = CommercialPdoBoundary::all(
            CommercialPdoBoundary::run($db, $sql, [$uuidOperation, $partyRole])
        );
        if (count($rows) > 1) {
            throw new \RuntimeException('Commercial operation has multiple parties for the same role');
        }

        return $rows[0] ?? null;
    }
}
