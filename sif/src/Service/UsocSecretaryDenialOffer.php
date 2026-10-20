<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Domain\DecimalAmount;

/** WEB-owned immutable replacement offer. No SIF fiscal/payment mutation. */
final class UsocSecretaryDenialOffer
{
    public function assertNoSifEffects(\PDO $sif, int $idInsc, int $idpag): void
    {
        // These are conservative read-only checks, not reconciliation or deletion.
        // Pending validation must remain unpayable in all checkout producers.
        if ($idInsc <= 0 || $idpag <= 0) {
            throw SifException::validation('Invalid USOC denial economic scope');
        }
        foreach ([
            ["SELECT UUID_INTENT FROM redsys_payment_intent WHERE IDPAG = ? LIMIT 1", [$idpag]],
            ["SELECT UUID_CASE FROM usoc_financing_case WHERE ID_INSC = ? LIMIT 1", [$idInsc]],
            ["SELECT UUID_OPERATION FROM commercial_operation WHERE SOURCE_ID = ? AND SOURCE_TYPE IN ('CURS', 'INSCRIPCIO', 'USOC_ALUMNE', 'USOC_ENTITAT') LIMIT 1", [(string) $idInsc]],
            ["SELECT UUID_FACTURA FROM factura_linia WHERE SOURCE_TYPE = 'INSCRIPCIO' AND SOURCE_ID = ? LIMIT 1", [(string) $idInsc]],
        ] as [$sql, $params]) {
            $stmt = $this->readRequired($sif, $sql, $params);
            if ($this->oneRequired($stmt) !== null) {
                throw SifException::conflict('USOC denial with SIF financial effects requires reconciliation');
            }
        }
    }

    public function prepare(\PDO $web, array $row): array
    {
        if ((int) ($row['VALID_DESC'] ?? -1) !== 0 || (int) ($row['TIPUS_DESC'] ?? -1) !== 4
            || self::cents($row['PAGAMENT'] ?? null) !== 0
            || trim((string) ($row['FACTURA_RELACIONADA'] ?? '')) !== ''
            || (int) ($row['GENERAT'] ?? 0) !== 0) {
            throw SifException::conflict('USOC denial with previous financial effects requires reconciliation');
        }
        $courses = $this->rowsRequired($this->readRequired(
            $web,
            'SELECT ID_PREU, HORES FROM curs WHERE `ANY` = ? AND MES = ? AND CURS = ? LIMIT 2',
            [$row['ANY'], $row['MES'], $row['CURS']]
        ));
        if (count($courses) !== 1 || (int) ($courses[0]['ID_PREU'] ?? 0) < 1) {
            throw SifException::conflict('USOC denial course tariff missing or ambiguous');
        }
        $idPreu = (int) $courses[0]['ID_PREU'];
        $baseRows = $this->rowsRequired($this->readRequired(
            $web,
            'SELECT IMPORT FROM preu WHERE ID = ? AND DATAI <= CURRENT_TIMESTAMP '
                . 'AND (DATAF IS NULL OR DATAF >= CURRENT_TIMESTAMP) LIMIT 2',
            [$idPreu]
        ));
        if (count($baseRows) !== 1) throw SifException::conflict('USOC denial base tariff missing or ambiguous');
        $base = self::cents($baseRows[0]['IMPORT']);
        // Original AP rule, with the canonical GENERAT proof and excluding self.
        // SQL failure is never interpreted as ineligibility or an ordinary offer.
        $dni = trim((string) ($row['DNI'] ?? ''));
        if ($dni === '') throw SifException::conflict('Missing identity for AP eligibility');
        $ap = $this->oneRequired($this->readRequired(
            $web,
            "SELECT ID FROM inscripcions WHERE DNI = ? AND ID <> ? AND "
                . "((A_PAGAR > 0 AND PAGAMENT > 0) OR (A_PAGAR = 0 AND OBSERVACIONS LIKE '%CURS REGAL%') OR GENERAT = 1) "
                . "AND UPPER(`INSC CURS`) NOT IN ('D', 'M') LIMIT 1",
            [$dni, $row['ID']]
        )) !== null;
        $net = $base;
        if ($ap) {
            $tariffs = $this->rowsRequired($this->readRequired(
                $web,
                "SELECT PREU FROM descomptes WHERE ID_PREU = ? AND TIPUS = 1 "
                    . "AND DATAI <= CURRENT_TIMESTAMP AND (DATAF IS NULL OR DATAF >= CURRENT_TIMESTAMP) "
                    . "AND (CURS = 'TOTS' OR CURS = ? OR CURS = ?) AND (MES = 'TOTS' OR MES = ?) LIMIT 2",
                [$idPreu, $row['CURS'], $courses[0]['HORES'], $row['MES']]
            ));
            if (count($tariffs) !== 1) throw SifException::conflict('USOC denial AP tariff missing or ambiguous');
            $net = self::cents($tariffs[0]['PREU']);
        }
        if ($base <= 0 || $net <= 0 || $net > $base || ($ap && $net === $base)) {
            throw SifException::conflict('Invalid USOC denial replacement price');
        }
        return ['target_type' => $ap ? 1 : 0, 'base_amount' => DecimalAmount::format($base),
            'discount_amount' => DecimalAmount::format($base - $net), 'net_amount' => DecimalAmount::format($net),
            'student_amount' => DecimalAmount::format($net), 'entity_amount' => '0.00', 'id_preu' => $idPreu];
    }

    public function store(\PDO $web, array $row, array $offer, string $requestId): void
    {
        if (!preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/D', $requestId)) {
            throw SifException::validation('Invalid USOC denial offer request');
        }
        // Keep duplicate-key PDOException available to the owning secretary
        // transaction, while never treating a silent execute=false as stored.
        $stmt = $web->prepare('INSERT INTO usoc_secretary_denial_offer '
            . '(ID_INSC, IDPAG, REQUEST_ID, ORIGINAL_MODEL, ORIGINAL_AMOUNT, COURSE_YEAR, COURSE_MONTH, COURSE_CODE, '
            . 'ID_PREU, TARGET_TYPE, BASE_AMOUNT, DISCOUNT_AMOUNT, NET_AMOUNT) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
        if ($stmt === false || $stmt->execute([
            $row['ID'], $row['IDPAG'], $requestId, $row['USOC_PAYMENT_MODEL'],
            DecimalAmount::format(self::cents($row['A_PAGAR'])), $row['ANY'], $row['MES'], $row['CURS'],
            $offer['id_preu'], $offer['target_type'], $offer['base_amount'], $offer['discount_amount'], $offer['net_amount'],
        ]) !== true) {
            throw SifException::unavailable('USOC denial offer insert unavailable');
        }
    }

    public function validate(\PDO $web, array $row, ?string $requestId = null): array
    {
        $rows = $this->rowsRequired($this->readRequired(
            $web, 'SELECT * FROM usoc_secretary_denial_offer WHERE ID_INSC = ? LIMIT 2', [$row['ID']]
        ));
        if (count($rows) !== 1) throw SifException::conflict('USOC denial offer missing or ambiguous');
        $saved = $rows[0];
        foreach (['ID_INSC' => 'ID', 'IDPAG' => 'IDPAG', 'COURSE_YEAR' => 'ANY',
                  'COURSE_MONTH' => 'MES', 'COURSE_CODE' => 'CURS', 'TARGET_TYPE' => 'TIPUS_DESC'] as $a => $b) {
            if ((string) ($saved[$a] ?? '') !== (string) ($row[$b] ?? '')) {
                throw SifException::conflict('USOC denial offer source changed');
            }
        }
        $type = (int) $saved['TARGET_TYPE'];
        $base = self::cents($saved['BASE_AMOUNT']);$net = self::cents($saved['NET_AMOUNT']);
        $discount = self::cents($saved['DISCOUNT_AMOUNT']);
        if (!in_array($type, [0, 1], true) || (int) ($row['VALID_DESC'] ?? -1) !== 2
            || ($row['USOC_PAYMENT_MODEL'] ?? null) !== null || trim((string) ($row['ENTITAT'] ?? '')) !== ''
            || !in_array($saved['ORIGINAL_MODEL'], ['AFFILIATE_DISCOUNT', 'ENTITY_FINANCING'], true)
            || (int) ($saved['ID_PREU'] ?? 0) < 1
            || !preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/D', (string) ($saved['REQUEST_ID'] ?? ''))
            || $base <= 0 || $net <= 0 || $base - $net !== $discount || ($type === 0 && $discount !== 0)
            || ($type === 1 && $discount <= 0) || self::cents($row['A_PAGAR'] ?? null) !== $net
            || ($requestId !== null && $saved['REQUEST_ID'] !== $requestId)) {
            throw SifException::conflict('USOC denial offer no longer matches WEB');
        }
        return ['original_model' => $saved['ORIGINAL_MODEL'], 'request_id' => $saved['REQUEST_ID'],
            'target_type' => $type, 'base_amount' => DecimalAmount::format($base),
            'discount_amount' => DecimalAmount::format($discount), 'net_amount' => DecimalAmount::format($net),
            'student_amount' => DecimalAmount::format($net), 'entity_amount' => '0.00', 'id_preu' => (int) $saved['ID_PREU']];
    }

    public static function accessModel(array $offer): string
    {
        return $offer['target_type'] === 1 ? 'DENIED_USOC_PRISMA' : 'DENIED_USOC_ORDINARY';
    }

    private static function cents(mixed $amount): int
    {
        try { return DecimalAmount::cents($amount); }
        catch (\Throwable $error) { throw SifException::conflict('USOC denial requires exact authoritative money'); }
    }

    /** A failed economic/source SELECT is not an empty SIF ledger. */
    private function readRequired(\PDO $db, string $sql, array $params): \PDOStatement
    {
        try {
            $stmt = $db->prepare($sql);
            if ($stmt === false || $stmt->execute($params) !== true) {
                throw SifException::unavailable('USOC denial source query unavailable');
            }
            return $stmt;
        } catch (\PDOException $error) {
            throw SifException::unavailable('USOC denial source query unavailable');
        }
    }

    private function rowsRequired(\PDOStatement $stmt): array
    {
        try {
            $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
            if (!is_array($rows)) {
                throw SifException::unavailable('USOC denial source rows unavailable');
            }
            return $rows;
        } catch (\PDOException $error) {
            throw SifException::unavailable('USOC denial source rows unavailable');
        }
    }

    private function oneRequired(\PDOStatement $stmt): ?array
    {
        try {
            $row = $stmt->fetch(\PDO::FETCH_ASSOC);
            if ($row === false) {
                if (!in_array($stmt->errorCode(), ['00000', '02000'], true)) {
                    throw SifException::unavailable('USOC denial source row unavailable');
                }
                return null;
            }
            if (!is_array($row)) {
                throw SifException::unavailable('USOC denial source row unavailable');
            }
            return $row;
        } catch (\PDOException $error) {
            throw SifException::unavailable('USOC denial source row unavailable');
        }
    }
}
