<?php

namespace Prisma\Sif\Repository;

use Prisma\Sif\Exception\SifException;

final class LegacyCourseSnapshotRepository
{
    public function loadByIdpag(\PDO $legacyDb, int $idpag, mixed $currentPaymentAmount): array
    {
        $context = $this->loadCourseContextByIdpag($legacyDb, $idpag);

        return [
            'inscription' => $context['inscription'],
            'course' => $context['course'],
            'payment' => [
                'amount' => $this->money($currentPaymentAmount),
                'idpag' => $idpag,
            ],
        ];
    }

    public function loadCourseContextByIdpag(\PDO $legacyDb, int $idpag): array
    {
        if ($idpag <= 0) {
            throw SifException::validation('Invalid legacy IDPAG');
        }

        $inscription = $this->findInscriptionByIdpag($legacyDb, $idpag);
        if ($inscription === null) {
            throw SifException::conflict('Legacy inscription not found for IDPAG');
        }

        if (strtoupper(trim((string) ($inscription['TIPUS_INSC'] ?? ''))) === 'T') {
            throw SifException::conflict('TALLER enrollment must use the canonical workshop checkout');
        }

        $inscription['IDPAG'] = $idpag;
        $course = $this->findCourse($legacyDb, $inscription);
        if ($course === null) {
            throw SifException::conflict('Legacy course not found for inscription');
        }

        return ['inscription' => $inscription, 'course' => $course];
    }

    /** UC-014a: workshop is a course RECEIPT variant, but not a row in curs. */
    public function loadTallerContextByIdpag(\PDO $legacyDb, int $idpag): array
    {
        if ($idpag <= 0) {
            throw SifException::validation('Invalid TALLER IDPAG');
        }
        $inscription = $this->findInscriptionByIdpag($legacyDb, $idpag);
        if (!is_array($inscription)
            || strtoupper(trim((string) ($inscription['TIPUS_INSC'] ?? ''))) !== 'T'
            || (int) ($inscription['VALID_DESC'] ?? 0) !== 1
            || (int) ($inscription['TIPUS_DESC'] ?? 0) !== 0
        ) {
            throw SifException::conflict('Workshop enrollment or discount is not eligible for canonical payment');
        }

        $stmt = $legacyDb->prepare(
            "SELECT i.TITOL AS NOM_CURS, t.DATAI, t.HORES, t.ID_PREU,
                    p.IMPORT AS PRICE
             FROM info_taller t
             JOIN informacio i ON i.CODI_CURS = t.CODI_CURS
             JOIN preu p ON p.ID = t.ID_PREU
             WHERE t.CODI_CURS = ? AND t.ANY = ? AND t.MES = ?
               AND t.ESTAT = 1 AND i.ESTAT = 1 AND i.TIPUS_CURS = 'T'
               AND t.DATAI >= CURRENT_DATE
               AND p.DATAI <= CURRENT_TIMESTAMP
               AND (p.DATAF IS NULL OR p.DATAF >= CURRENT_TIMESTAMP)
             LIMIT 2"
        );
        $stmt->execute([
            (string) $inscription['CURS'],
            (int) $inscription['ANY'],
            (string) $inscription['MES'],
        ]);
        $courses = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        if (count($courses) !== 1) {
            throw SifException::conflict('Workshop offering is unavailable or ambiguous');
        }

        // The registration endpoint historically accepted a browser price.
        // Never charge an inscription whose frozen price disagrees with the
        // authoritative active public workshop tariff. Discounts require a
        // separately approved classifier, not a hidden fallback.
        $price = $this->exactCents($courses[0]['PRICE'] ?? null);
        $contract = $this->exactCents($inscription['A_PAGAR'] ?? null);
        if ($price <= 0 || $contract !== $price) {
            throw SifException::conflict('Workshop registration price does not match active authoritative tariff');
        }

        $inscription['IDPAG'] = $idpag;
        unset($courses[0]['PRICE'], $courses[0]['ID_PREU']);
        return [
            'inscription' => $inscription,
            'course' => $courses[0],
            'product_variant' => 'TALLER',
        ];
    }

    private function exactCents(mixed $value): int
    {
        $raw = trim(str_replace(',', '.', (string) $value));
        if (!preg_match('/^(?:0|[1-9][0-9]{0,9})(?:\\.[0-9]{1,2})?$/D', $raw)) {
            throw SifException::validation('Workshop amount must have exact cents');
        }
        [$euros, $decimals] = array_pad(explode('.', $raw, 2), 2, '');
        return (int) $euros * 100 + (int) str_pad($decimals, 2, '0', STR_PAD_RIGHT);
    }

    private function findInscriptionByIdpag(\PDO $legacyDb, int $idpag): ?array
    {
        $stmt = $legacyDb->prepare(
            'SELECT ID, `ANY`, MES, CURS, DATA_INSC, NOM, COGNOMS, DNI, CORREU, ADRECA, Codi_Postal,
                    Poblacio, FACTURA_RELACIONADA, A_PAGAR, `INSC CURS`, PAGAMENT, FRACCIONAT, FRACCIO,
                    TIPUS_DESC, VALID_DESC, TIPUS_INSC
             FROM inscripcions
             WHERE IDPAG = ? AND (`INSC CURS` = \'0\' OR `INSC CURS` = \'1\' OR `INSC CURS` = \'M\')'
        );
        $stmt->execute([$idpag]);
        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        if (count($rows) > 1) {
            throw SifException::conflict('Ambiguous IDPAG maps to multiple enrollments');
        }
        return $rows[0] ?? null;
    }

    private function findCourse(\PDO $legacyDb, array $inscription): ?array
    {
        foreach (['ANY', 'MES', 'CURS'] as $field) {
            if (!array_key_exists($field, $inscription) || $inscription[$field] === '') {
                throw SifException::validation("Missing legacy inscription field {$field}");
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

    private function money(mixed $value): string
    {
        if (!is_numeric($value)) {
            throw SifException::validation('Invalid current payment amount');
        }

        return number_format((float) $value, 2, '.', '');
    }
}
