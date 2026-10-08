<?php

namespace Prisma\Sif\Repository;

use Prisma\Sif\Exception\SifException;

final class LegacyGroupSnapshotRepository
{
    public function loadByIdpag(\PDO $legacyDb, int $idpag, mixed $currentPaymentAmount): array
    {
        if ($idpag <= 0) {
            throw SifException::validation('Invalid legacy group IDPAG');
        }

        $inscriptions = $this->findGroupInscriptionsByIdpag($legacyDb, $idpag);
        if ($inscriptions === []) {
            throw SifException::conflict('Legacy group inscriptions not found for IDPAG');
        }

        $responsible = $this->findResponsible($legacyDb, $idpag);
        if ($responsible === null) {
            throw SifException::conflict('Legacy group responsible not found');
        }

        $items = [];
        foreach ($inscriptions as $inscription) {
            $inscription['IDPAG'] = $idpag;
            $course = $this->findCourse($legacyDb, $inscription);
            if ($course === null) {
                throw SifException::conflict('Legacy course not found for group inscription');
            }

            $items[] = [
                'inscription' => $inscription,
                'course' => $course,
            ];
        }

        $pricing = $this->resolvePricing($legacyDb, $items);
        $items = $this->applyPricing($items, $pricing);

        return [
            'responsible' => $responsible,
            'pricing' => $pricing,
            'items' => $items,
            'payment' => [
                'amount' => $this->money($currentPaymentAmount),
                'idpag' => $idpag,
            ],
        ];
    }

    private function findGroupInscriptionsByIdpag(\PDO $legacyDb, int $idpag): array
    {
        $stmt = $legacyDb->prepare(
            'SELECT ID, IDPAG, `ANY`, MES, CURS, `Grup`, TIPUS_INSC, NOM, COGNOMS, DNI, CORREU,
                    FACTURA_RELACIONADA, A_PAGAR, `INSC CURS`, PAGAMENT, FRACCIO,
                    FRACCIONAT, pag_observacions, DATA_INSC
             FROM inscripcions
             WHERE IDPAG = ? AND TIPUS_INSC = \'G\'
               AND (`INSC CURS` = \'0\' OR `INSC CURS` = \'1\' OR `INSC CURS` = \'M\')
             ORDER BY ID'
        );
        $stmt->execute([$idpag]);
        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);

        return is_array($rows) ? $rows : [];
    }

    private function findResponsible(\PDO $legacyDb, int $idpag): ?array
    {
        $stmt = $legacyDb->prepare(
            'SELECT NOM, COGNOMS, DNI, CORREU, ADRECA, Codi_Postal, Poblacio
             FROM respGrups
             WHERE IDPAG = ?'
        );
        $stmt->execute([$idpag]);
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);

        return is_array($row) ? $row : null;
    }

    private function findCourse(\PDO $legacyDb, array $inscription): ?array
    {
        foreach (['ANY', 'MES', 'CURS'] as $field) {
            if (!array_key_exists($field, $inscription) || $inscription[$field] === '') {
                throw SifException::validation("Missing legacy group inscription field {$field}");
            }
        }

        $stmt = $legacyDb->prepare(
            'SELECT NOM_CURS, DATAI, DATAF, HORES, ID_PREU
             FROM curs
             WHERE `ANY` = ? AND MES = ? AND CURS = ?'
        );
        $stmt->execute([
            (int) $inscription['ANY'],
            (string) $inscription['MES'],
            (string) $inscription['CURS'],
        ]);
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);

        return is_array($row) ? $row : null;
    }

    private function resolvePricing(\PDO $legacyDb, array $items): array
    {
        if ($items === []) {
            throw SifException::conflict('Legacy group pricing requires participant items');
        }

        $participantCount = count($items);
        $idPreu = 0;
        $editionKey = null;
        $groupStart = null;
        $groupEnd = null;

        foreach ($items as $item) {
            $inscription = is_array($item['inscription'] ?? null)
                ? $item['inscription']
                : [];
            $course = is_array($item['course'] ?? null)
                ? $item['course']
                : [];

            $rowIdPreu = (int) ($course['ID_PREU'] ?? 0);
            $rowEditionKey = implode('|', [
                (string) ($inscription['ANY'] ?? ''),
                (string) ($inscription['MES'] ?? ''),
                (string) ($inscription['CURS'] ?? ''),
            ]);
            $rowDate = trim((string) ($inscription['DATA_INSC'] ?? ''));

            if ($rowIdPreu <= 0 || $rowDate === '') {
                throw SifException::conflict('Legacy group pricing identity is incomplete');
            }

            if ($idPreu === 0) {
                $idPreu = $rowIdPreu;
                $editionKey = $rowEditionKey;
            } elseif ($idPreu !== $rowIdPreu || $editionKey !== $rowEditionKey) {
                throw SifException::conflict('Legacy group participants have different pricing sources');
            }

            $groupStart = $groupStart === null || $rowDate < $groupStart ? $rowDate : $groupStart;
            $groupEnd = $groupEnd === null || $rowDate > $groupEnd ? $rowDate : $groupEnd;
        }

        $baseStmt = $legacyDb->prepare(
            "SELECT IMPORT, DATAI, DATAF
             FROM preu
             WHERE ID = ?
               AND DATAI <= ?
               AND (DATAF IS NULL OR DATAF = '' OR DATAF >= ?)"
        );
        $baseStmt->execute([$idPreu, $groupStart, $groupEnd]);
        $baseRows = $baseStmt->fetchAll(\PDO::FETCH_ASSOC);
        if (count($baseRows) !== 1) {
            throw SifException::conflict('Legacy group base price is not uniquely reconstructable');
        }
        $baseRow = $baseRows[0];

        $tierStmt = $legacyDb->prepare(
            "SELECT NUM_ALUMN_MIN, NUM_ALUMN_MAX, PREU, DATAI, DATAF
             FROM descomptes_grup
             WHERE ID_PREU = ?
               AND NUM_ALUMN_MIN <= ?
               AND (NUM_ALUMN_MAX IS NULL OR NUM_ALUMN_MAX = '' OR NUM_ALUMN_MAX >= ?)
               AND DATAI <= ?
               AND (DATAF IS NULL OR DATAF = '' OR DATAF >= ?)"
        );
        $tierStmt->execute([
            $idPreu,
            $participantCount,
            $participantCount,
            $groupStart,
            $groupEnd,
        ]);
        $tierRows = $tierStmt->fetchAll(\PDO::FETCH_ASSOC);
        if (count($tierRows) !== 1) {
            throw SifException::conflict('Legacy group discount tier is not uniquely reconstructable');
        }
        $tierRow = $tierRows[0];

        $base = $this->money($baseRow['IMPORT'] ?? null);
        $group = $this->money($tierRow['PREU'] ?? null);
        if ($this->cents($base) <= 0
            || $this->cents($group) <= 0
            || $this->cents($group) > $this->cents($base)
        ) {
            throw SifException::conflict('Legacy group pricing amounts are inconsistent');
        }

        $pricing = [
            'source' => 'descomptes_grup',
            'id_preu' => $idPreu,
            'participant_count' => $participantCount,
            'tier_min' => (int) ($tierRow['NUM_ALUMN_MIN'] ?? 0),
            'tier_max' => ($tierRow['NUM_ALUMN_MAX'] ?? null) === null
                || (string) ($tierRow['NUM_ALUMN_MAX'] ?? '') === ''
                    ? null
                    : (int) $tierRow['NUM_ALUMN_MAX'],
            'unit_base_amount' => $base,
            'unit_group_amount' => $group,
            'group_created_from' => $groupStart,
            'group_created_to' => $groupEnd,
            'base_valid_from' => $baseRow['DATAI'] ?? null,
            'base_valid_to' => $baseRow['DATAF'] ?? null,
            'tier_valid_from' => $tierRow['DATAI'] ?? null,
            'tier_valid_to' => $tierRow['DATAF'] ?? null,
        ];

        $hashPayload = $pricing;
        ksort($hashPayload, SORT_STRING);
        $pricing['rule_hash'] = hash(
            'sha256',
            json_encode(
                $hashPayload,
                JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
            )
        );

        return $pricing;
    }

    private function applyPricing(array $items, array $pricing): array
    {
        $baseCents = $this->cents($pricing['unit_base_amount'] ?? null);
        $groupCents = $this->cents($pricing['unit_group_amount'] ?? null);
        $discountCents = $baseCents - $groupCents;
        $idPreu = (int) ($pricing['id_preu'] ?? 0);

        foreach ($items as $index => $item) {
            $inscription = is_array($item['inscription'] ?? null)
                ? $item['inscription']
                : [];
            $course = is_array($item['course'] ?? null)
                ? $item['course']
                : [];

            if ((int) ($course['ID_PREU'] ?? 0) !== $idPreu) {
                throw SifException::conflict('Legacy group course pricing source changed');
            }

            $alreadyPaid = $this->cents($inscription['PAGAMENT'] ?? '0.00');
            if ($alreadyPaid !== 0) {
                throw SifException::conflict(
                    'Legacy group has previous payment and requires reconciliation'
                );
            }

            $lineTotal = $this->cents($inscription['A_PAGAR'] ?? null);
            if ($lineTotal !== $groupCents) {
                throw SifException::conflict(
                    'Legacy group enrollment amount does not match historical discount tier'
                );
            }

            foreach ([
                'IMPORT_BASE' => $baseCents,
                'DESC_IMPORT' => $discountCents,
            ] as $field => $expectedCents) {
                if (array_key_exists($field, $inscription)
                    && $inscription[$field] !== null
                    && $inscription[$field] !== ''
                    && $this->cents($inscription[$field]) !== $expectedCents
                ) {
                    throw SifException::conflict(
                        'Legacy group enrollment explicit pricing conflicts with historical tier'
                    );
                }
            }

            $inscription['IMPORT_BASE'] = $this->amount($baseCents);
            $inscription['DESC_IMPORT'] = $this->amount($discountCents);
            $inscription['DESC_ORIGEN'] = 'GRUP';
            $inscription['DESC_TEXT'] = 'Descompte grup segons tram congelat';
            $inscription['TOTAL'] = $this->amount($groupCents);

            $items[$index]['inscription'] = $inscription;
        }

        return $items;
    }

    private function cents(mixed $value): int
    {
        $money = $this->money($value);
        [$euros, $decimals] = explode('.', $money, 2);

        return ((int) $euros * 100) + (int) $decimals;
    }

    private function amount(int $cents): string
    {
        return intdiv($cents, 100)
            . '.'
            . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }

    private function money(mixed $value): string
    {
        if (!is_numeric($value)) {
            throw SifException::validation('Invalid current group payment amount');
        }

        return number_format((float) $value, 2, '.', '');
    }
}
