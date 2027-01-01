<?php

namespace Prisma\Sif\Repository;

use Prisma\Sif\Exception\SifException;

final class LegacyPackSnapshotRepository
{
    public function loadByIdpag(\PDO $legacyDb, int $idpag, mixed $currentPaymentAmount): array
    {
        return $this->load($legacyDb, $idpag, $currentPaymentAmount, false);
    }

    /** Commercial read for a scoped checkout; no fictitious receipt amount. */
    public function loadCommercialByIdpag(\PDO $legacyDb, int $idpag): array
    {
        return $this->load($legacyDb, $idpag, null, true);
    }

    private function load(\PDO $legacyDb, int $idpag, mixed $currentPaymentAmount, bool $commercialOnly): array
    {
        if ($idpag <= 0) {
            throw SifException::validation('Invalid legacy pack IDPAG');
        }

        $inscriptions = $this->findPackInscriptionsByIdpag($legacyDb, $idpag);
        if ($inscriptions === []) {
            throw SifException::conflict('Legacy pack inscriptions not found for IDPAG');
        }

        require_once dirname(__DIR__,2) . '/private/checkout-release/inc/PackNormalizedCommercialSnapshot.php';
        if (count(array_filter($inscriptions,static fn(array $i):bool=>isset($i['A_PAGAR'])))===count($inscriptions)
            && \PackNormalizedCommercialSnapshot::needsOverlay($inscriptions)) {
            // Original OBSERVACIONS, historical fiscal lines and old intent
            // snapshots are never modified. The journal serves new reads only.
            try {
                $q=$legacyDb->prepare("SELECT payload FROM pack_final_normalization_journal WHERE idpag=? AND state='WEB_APPLIED'");
                $q->execute([$idpag]);
                $row=$q->fetch(\PDO::FETCH_ASSOC);
                if (!is_array($row) || !is_string($row['payload']??null)) throw SifException::conflict('Normalized pack snapshot is not available');
                $inscriptions=\PackNormalizedCommercialSnapshot::overlay($inscriptions,$idpag,$row['payload']);
            } catch (\PDOException $e) {
                // Older DBs without additive DDL retain their original
                // validation path; do not mask connection or permission errors.
                if ((int)($e->errorInfo[1]??0)!==1146) throw $e;
                // No normalized journal: existing complete or malformed marker
                // validation remains responsible for legacy reads. Never accept
                // a complete marker whose net differs from current WEB.
                foreach($inscriptions as $i) {
                    $m=$this->commercialMetadata($i);
                    if (isset($m['total'], $i['A_PAGAR']) && $m['total']!==$this->money($i['A_PAGAR']))
                        throw SifException::conflict('Pack snapshot differs from WEB');
                }
            }
        }
        $packId = $this->packIdFromInscriptions($inscriptions);
        $pack = $this->findPack($legacyDb, $packId);
        if ($pack === null) {
            throw SifException::conflict('Legacy pack not found');
        }

        $items = [];
        foreach ($inscriptions as $inscription) {
            $inscription['IDPAG'] = $idpag;
            $commercial = $this->commercialMetadata($inscription);
            $this->assertCompleteCommercialSnapshot($commercial);

            if (isset($commercial['base'])) {
                $inscription['IMPORT_BASE'] = $commercial['base'];
            }
            if (isset($commercial['discount'])) {
                $inscription['DESC_IMPORT'] = $commercial['discount'];
            }
            if (isset($commercial['discount_pct'])) {
                $inscription['DESC_PCT'] = $commercial['discount_pct'];
            }
            if (isset($commercial['total'])) {
                $inscription['TOTAL'] = $commercial['total'];
            }

            $course = $this->findCourse($legacyDb, $inscription);
            if ($course === null) {
                throw SifException::conflict('Legacy course not found for pack inscription');
            }

            $item = [
                'inscription' => $inscription,
                'course' => $course,
            ];
            if (isset($commercial['ordinal'])) {
                $item['ordinal'] = $commercial['ordinal'];
            }
            $items[] = $item;
        }

        return [
            'pack' => array_replace(['ID_PACK' => $packId], $pack),
            'items' => $items,
            'payment' => $commercialOnly ? ['idpag' => $idpag] : [
                'amount' => $this->money($currentPaymentAmount), 'idpag' => $idpag,
            ],
        ];
    }

    private function commercialMetadata(array $inscription): array
    {
        $observations = trim((string) ($inscription['OBSERVACIONS'] ?? ''));
        if ($observations === '') {
            return [];
        }

        $values = [];
        foreach (preg_split('/\s+/', $observations) ?: [] as $token) {
            $parts = explode('|', $token, 2);
            if (count($parts) !== 2) {
                continue;
            }
            $values[strtoupper(trim($parts[0]))] = trim($parts[1]);
        }

        $result = [];
        if (isset($values['PACK_ORDINAL'])) {
            if (!ctype_digit($values['PACK_ORDINAL']) || (int) $values['PACK_ORDINAL'] <= 0) {
                throw SifException::validation('Invalid PACK_ORDINAL marker');
            }
            $result['ordinal'] = (int) $values['PACK_ORDINAL'];
        }

        foreach ([
            'PACK_BASE' => 'base',
            'PACK_DISCOUNT' => 'discount',
            'PACK_DISCOUNT_PCT' => 'discount_pct',
            'PACK_TOTAL' => 'total',
        ] as $marker => $key) {
            if (!isset($values[$marker])) {
                continue;
            }
            if (!is_numeric($values[$marker]) || (float) $values[$marker] < 0) {
                throw SifException::validation('Invalid ' . $marker . ' marker');
            }
            $result[$key] = $this->money($values[$marker]);
        }

        if (isset($result['base'], $result['discount'], $result['total'])) {
            $calculatedTotal = $this->money((float) $result['base'] - (float) $result['discount']);
            if ($calculatedTotal !== $result['total']) {
                throw SifException::conflict('Pack commercial snapshot amounts are inconsistent');
            }
        }

        return $result;
    }

    private function assertCompleteCommercialSnapshot(array $commercial): void
    {
        foreach (['ordinal', 'base', 'discount', 'discount_pct', 'total'] as $field) {
            if (!array_key_exists($field, $commercial)) {
                throw SifException::conflict(
                    'Legacy pack inscription has no complete commercial snapshot'
                );
            }
        }
    }

    private function findPackInscriptionsByIdpag(\PDO $legacyDb, int $idpag): array
    {
        $stmt = $legacyDb->prepare(
            'SELECT ID, IDPAG, `ANY`, MES, CURS, TIPUS_INSC, NOM, COGNOMS, DNI, CORREU,
                    ADRECA, Codi_Postal, Poblacio, FACTURA_RELACIONADA, A_PAGAR,
                    `INSC CURS`, PAGAMENT, FRACCIO, FRACCIONAT, OBSERVACIONS, pag_observacions
             FROM inscripcions
             WHERE IDPAG = ?
               AND (`INSC CURS` = \'0\' OR `INSC CURS` = \'1\' OR `INSC CURS` = \'M\')
             ORDER BY A_PAGAR DESC, ID'
        );
        $stmt->execute([$idpag]);
        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);

        foreach ($rows as $row) {
            if (($row['TIPUS_INSC'] ?? null) !== 'P') {
                throw SifException::conflict('Legacy pack contains another active product');
            }
        }
        return is_array($rows) ? $rows : [];
    }

    private function findPack(\PDO $legacyDb, int $packId): ?array
    {
        $stmt = $legacyDb->prepare(
            'SELECT ID_PACK, TITOL, CODI
             FROM info_pack
             WHERE ID_PACK = ?'
        );
        $stmt->execute([$packId]);
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);

        return is_array($row) ? $row : null;
    }

    private function findCourse(\PDO $legacyDb, array $inscription): ?array
    {
        foreach (['ANY', 'MES', 'CURS'] as $field) {
            if (!array_key_exists($field, $inscription) || $inscription[$field] === '') {
                throw SifException::validation("Missing legacy pack inscription field {$field}");
            }
        }

        $stmt = $legacyDb->prepare(
            'SELECT NOM_CURS, DATAI, DATAF, HORES
             FROM curs
             WHERE `ANY` = ? AND MES = ? AND CURS = ?'
        );
        $stmt->execute([
            (int) $inscription['ANY'],
            (string) $inscription['MES'],
            (string) $inscription['CURS'],
        ]);
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);
        if (!is_array($row)) return null;

        // Optional catalogue link. Its absence must never block a confirmed
        // enrollment, fiscal settlement or the original course snapshot.
        // Resolve it only while freezing the original payment intent.
        try {
            $link = $legacyDb->prepare(
                'SELECT a.URL
                 FROM informacio i
                 INNER JOIN amigable a ON a.ID = i.ID_AMIGABLE
                 WHERE i.CODI_CURS = ? AND i.ESTAT = 1
                 ORDER BY i.ID LIMIT 1'
            );
            if ($link instanceof \PDOStatement
                && $link->execute([(string) $inscription['CURS']])) {
                $url = $link->fetch(\PDO::FETCH_ASSOC);
                if (is_array($url) && is_string($url['URL'] ?? null)) {
                    $row['COURSE_URL_PATH'] = $url['URL'];
                }
            }
        } catch (\PDOException|\RuntimeException) {
            // An optional link lookup cannot make the payment fail, including
            // databases where the WEB catalogue table is not yet available.
            // The renderer keeps the title in PrisMa blue without href.
        }

        return $row;
    }

    private function packIdFromInscriptions(array $inscriptions): int
    {
        $packId = null;

        foreach ($inscriptions as $inscription) {
            $currentPackId = null;
            $observations = (string) ($inscription['OBSERVACIONS'] ?? '');

            foreach (preg_split('/\\s+/', trim($observations)) ?: [] as $token) {
                $parts = explode('|', $token);
                if (count($parts) >= 2 && strtoupper($parts[0]) === 'PACK' && is_numeric($parts[1])) {
                    $candidate = (int) $parts[1];
                    if ($candidate > 0) {
                        $currentPackId = $candidate;
                        break;
                    }
                }
            }

            if ($currentPackId === null) {
                throw SifException::validation('Missing PACK marker in legacy pack inscription');
            }

            if ($packId === null) {
                $packId = $currentPackId;
                continue;
            }

            if ($packId !== $currentPackId) {
                throw SifException::conflict('Legacy pack inscriptions reference different PACK identifiers');
            }
        }

        if ($packId === null) {
            throw SifException::validation('Missing PACK marker in legacy observations');
        }

        return $packId;
    }

    private function money(mixed $value): string
    {
        if (!is_numeric($value)) {
            throw SifException::validation('Invalid current pack payment amount');
        }

        return number_format((float) $value, 2, '.', '');
    }
}
