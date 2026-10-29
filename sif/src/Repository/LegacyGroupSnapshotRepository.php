<?php

namespace Prisma\Sif\Repository;

use Prisma\Sif\Domain\DecimalAmount;
use Prisma\Sif\Exception\SifException;

final class LegacyGroupSnapshotRepository
{
    public function loadByIdpag(\PDO $legacyDb, int $idpag, mixed $currentPaymentAmount): array
    {
        return $this->load($legacyDb, $idpag, $currentPaymentAmount, false);
    }

    /** Authoritative commercial family without claiming any bank receipt. */
    public function loadCommercialByIdpag(\PDO $legacyDb, int $idpag): array
    {
        return $this->load($legacyDb, $idpag, null, true);
    }

    private function load(\PDO $legacyDb, int $idpag, mixed $currentPaymentAmount, bool $commercialOnly): array
    {
        if ($idpag <= 0) {
            throw SifException::validation('Invalid legacy group IDPAG');
        }
        // Validate at the SIF ingress before any legacy SQL or snapshot assembly.
        // Do not silently round an invalid amount before the fiscal boundary.
        $paymentAmount = $commercialOnly ? null : $this->money($currentPaymentAmount);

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

        return [
            'responsible' => $responsible,
            'items' => $items,
            'payment' => $commercialOnly ? ['idpag' => $idpag] : [
                'amount' => $paymentAmount, 'idpag' => $idpag,
            ],
        ];
    }

    private function findGroupInscriptionsByIdpag(\PDO $legacyDb, int $idpag): array
    {
        // Read the WHOLE active IDPAG set, not only its G rows. Otherwise
        // an accidental PACK/other member could be silently excluded from
        // a fiscal snapshot. Match PAY's 2,000-member fail-closed boundary.
        $stmt = $legacyDb->prepare(
            'SELECT ID, IDPAG, `ANY`, MES, CURS, `Grup`, TIPUS_INSC, NOM, COGNOMS, DNI, CORREU,
                    FACTURA_RELACIONADA, A_PAGAR, `INSC CURS`, PAGAMENT, FRACCIO,
                    FRACCIONAT, pag_observacions
             FROM inscripcions
             WHERE IDPAG = ?
               AND (`INSC CURS` = \'0\' OR `INSC CURS` = \'1\' OR `INSC CURS` = \'M\')
             ORDER BY ID LIMIT 2001'
        );
        $stmt->execute([$idpag]);
        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);

        if (!is_array($rows) || count($rows) > 2000) {
            throw SifException::conflict('Group legacy scope is missing or exceeds 2000 participants');
        }
        foreach ($rows as $row) {
            if (!is_array($row) || ($row['TIPUS_INSC'] ?? null) !== 'G') {
                throw SifException::conflict('Group IDPAG has mixed active enrollment types');
            }
            // The corresponding PAY read rejects an overpaid participant.
            // Recheck against the NEW legacy snapshot at SIF ingress so one
            // overpaid member cannot be hidden by another member's debt.
            $due = $this->participantCents($row['A_PAGAR'] ?? null);
            $paid = $this->participantCents($row['PAGAMENT'] ?? null);
            if ($paid > $due) {
                throw SifException::conflict('Group participant payment exceeds its obligation');
            }
        }
        return $rows;
    }

    private function participantCents(mixed $value): int
    {
        if (!is_string($value) && !is_int($value)) {
            throw SifException::validation('Invalid group participant monetary type');
        }
        try {
            $cents = DecimalAmount::cents($value);
        } catch (\InvalidArgumentException) {
            throw SifException::validation('Invalid group participant monetary precision');
        }
        if ($cents < 0) {
            throw SifException::conflict('Group participant has negative monetary balance');
        }
        return $cents;
    }

    private function findResponsible(\PDO $legacyDb, int $idpag): ?array
    {
        // PAY already requires exactly one respGrups row. Recheck at SIF
        // snapshot time: a duplicated IDPAG is never an arbitrary fiscal
        // recipient or notification target.
        $stmt = $legacyDb->prepare(
            'SELECT NOM, COGNOMS, DNI, CORREU, ADRECA, Codi_Postal, Poblacio
             FROM respGrups
             WHERE IDPAG = ? LIMIT 2'
        );
        $stmt->execute([$idpag]);
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);
        if ($row === false) return null;

        if ($stmt->fetch(\PDO::FETCH_ASSOC) !== false) {
            throw SifException::conflict('Group has multiple legacy responsible records');
        }
        return is_array($row) ? $row : null;
    }

    private function findCourse(\PDO $legacyDb, array $inscription): ?array
    {
        foreach (['ANY', 'MES', 'CURS'] as $field) {
            if (!array_key_exists($field, $inscription) || $inscription[$field] === '') {
                throw SifException::validation("Missing legacy group inscription field {$field}");
            }
        }

        // A duplicate edition key cannot choose an arbitrary fiscal
        // course. Validate the academic year before any SQL coercion.
        $year = $inscription['ANY'];
        if (is_int($year)) {
            if ($year <= 0) {
                throw SifException::validation('Invalid group course academic year');
            }
        } elseif (!is_string($year)
            || preg_match('/^[1-9][0-9]*$/D', $year) !== 1
            || (string) (int) $year !== $year) {
            throw SifException::validation('Invalid group course academic year');
        }

        $stmt = $legacyDb->prepare(
            'SELECT NOM_CURS, DATAI, DATAF, HORES, GTAF
             FROM curs
             WHERE `ANY` = ? AND MES = ? AND CURS = ? LIMIT 2'
        );
        $stmt->execute([
            (int) $year,
            (string) $inscription['MES'],
            (string) $inscription['CURS'],
        ]);
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);
        if (!is_array($row)) return null;
        if ($stmt->fetch(\PDO::FETCH_ASSOC) !== false) {
            throw SifException::conflict('Group course edition key is not unique');
        }

        // WEB preview denies incomplete/unsupported group courses. Recheck
        // independently at the SIF snapshot boundary before creating Redsys.
        // Do not add GTAF to the frozen course JSON: valid pre-existing
        // pending intents must preserve their original snapshot identity.
        if (trim((string) ($row['GTAF'] ?? '')) === '') {
            throw SifException::conflict('Group course has no active GTAF payment scope');
        }
        unset($row['GTAF']);

        return $row;
    }

    private function money(mixed $value): string
    {
        // DEC-SIF-2026-10-12: floats, exponents and extra decimal places must
        // be rejected, never rounded into an apparently valid bank amount.
        if (!is_string($value) && !is_int($value)) {
            throw SifException::validation('Invalid current group payment amount type');
        }
        try {
            $cents = DecimalAmount::cents($value);
        } catch (\InvalidArgumentException $error) {
            throw SifException::validation('Invalid current group payment amount: ' . $error->getMessage());
        }
        if ($cents <= 0) {
            throw SifException::validation('Current group payment amount must be positive');
        }

        return DecimalAmount::format($cents);
    }
}
