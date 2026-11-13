<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Domain\DecimalAmount;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\UsocAffiliateDiscountSnapshotReader;
use Prisma\Sif\Repository\UsocApprovedContractQuoteReader;

/**
 * Prepare the currently authorized offer while approving an unpaid enrollment.
 * PDO adapter of WEB's Uc019AffiliateEnrollmentPriceFreeze/UsocFinancingTariff:
 * exact edition, one active tariff, INSERT-only snapshot, same WEB transaction.
 * This is a new offer at validation time, never a certification of an old price.
 */
final class UsocSecretaryEnrollmentPriceStage
{
    public function prepare(\PDO $web, array $row, string $model): string
    {
        if (!$web->inTransaction()
            || (int) ($row['VALID_DESC'] ?? -1) !== 0
            || (int) ($row['TIPUS_DESC'] ?? -1) !== 4
            || !in_array($model, ['AFFILIATE_DISCOUNT', 'ENTITY_FINANCING'], true)
            || self::cents($row['PAGAMENT'] ?? null) !== 0
            || trim((string) ($row['FACTURA_RELACIONADA'] ?? '')) !== ''
            || (int) ($row['GENERAT'] ?? 0) !== 0) {
            throw SifException::conflict('USOC offer preparation requires a locked unpaid pending enrollment');
        }
        $table = $model === 'AFFILIATE_DISCOUNT'
            ? 'usoc_affiliate_enrollment_price_snapshot' : 'usoc_enrollment_contract_quote';
        $this->assertTransactional($web, ['inscripcions', 'curs', $table]);
        $courses = $this->rows($web, 'SELECT ID_PREU, HORES FROM curs '
            . 'WHERE `ANY` = ? AND MES = ? AND CURS = ? LIMIT 2 FOR UPDATE',
            [$row['ANY'], $row['MES'], $row['CURS']]);
        if (count($courses) !== 1 || (int) ($courses[0]['ID_PREU'] ?? 0) < 1
            || (int) ($courses[0]['HORES'] ?? 0) < 1) {
            throw SifException::conflict('USOC offer course mapping is missing or ambiguous');
        }
        $course = $courses[0];
        $existing = $this->rows($web, 'SELECT ID_INSC FROM ' . $table
            . ' WHERE ID_INSC = ? LIMIT 2 FOR UPDATE', [$row['ID']]);
        if (count($existing) > 1) {
            throw SifException::conflict('USOC frozen offer is ambiguous');
        }
        $approved = array_replace($row, ['VALID_DESC' => 1, 'USOC_PAYMENT_MODEL' => $model]);
        if ($existing !== []) {
            // Existing quotes are immutable; a catalog change never reprices them.
            $price = $model === 'AFFILIATE_DISCOUNT'
                ? (new UsocAffiliateDiscountSnapshotReader())->load($web, $approved, $course)
                : (new UsocApprovedContractQuoteReader())->load($web, $approved, $course);
            $payable = $price[$model === 'AFFILIATE_DISCOUNT' ? 'net_amount' : 'student_amount'];
            if (self::cents($row['A_PAGAR'] ?? null) !== self::cents($payable)) {
                throw SifException::conflict('USOC enrollment differs from its existing frozen offer');
            }
            return $payable;
        }
        $this->assertTransactional($web, $model === 'AFFILIATE_DISCOUNT'
            ? ['preu', 'descomptes'] : ['preu', 'descomptes', 'params']);
        return $model === 'AFFILIATE_DISCOUNT'
            ? $this->freezeAffiliate($web, $row, $course)
            : $this->freezeFunded($web, $row, $course);
    }

    private function freezeAffiliate(\PDO $web, array $row, array $course): string
    {
        $tariffs = $this->rows($web,
            "SELECT p.IMPORT AS BASE_AMOUNT, d.PREU AS NET_AMOUNT, d.ID AS DISCOUNT_REF_ID "
            . "FROM preu p INNER JOIN descomptes d ON d.ID_PREU = p.ID "
            . "WHERE p.ID = ? AND d.TIPUS = 4 "
            . "AND (d.CURS = 'TOTS' OR d.CURS = ? OR d.CURS = ?) "
            . "AND (d.MES = 'TOTS' OR d.MES = ?) "
            . "AND p.DATAI <= CURRENT_TIMESTAMP AND (p.DATAF IS NULL OR p.DATAF >= CURRENT_TIMESTAMP) "
            . "AND d.DATAI <= CURRENT_TIMESTAMP AND (d.DATAF IS NULL OR d.DATAF >= CURRENT_TIMESTAMP) "
            . "LIMIT 2 FOR UPDATE",
            [$course['ID_PREU'], $row['CURS'], $course['HORES'], $row['MES']]);
        if (count($tariffs) !== 1 || (int) ($tariffs[0]['DISCOUNT_REF_ID'] ?? 0) < 1) {
            throw SifException::conflict('USOC affiliate tariff is missing or ambiguous');
        }
        $tariff = $tariffs[0];
        $base = self::cents($tariff['BASE_AMOUNT'] ?? null);
        $net = self::cents($tariff['NET_AMOUNT'] ?? null);
        if ($base <= $net || $net <= 0) {
            throw SifException::conflict('USOC affiliate tariff has invalid exact amounts');
        }
        $payable = DecimalAmount::format($net);
        $this->insert($web, 'INSERT INTO usoc_affiliate_enrollment_price_snapshot '
            . '(ID_INSC, IDPAG, ID_PREU, COURSE_YEAR, COURSE_MONTH, COURSE_CODE, COURSE_HOURS, '
            . 'DISCOUNT_REF_ID, BASE_AMOUNT, DISCOUNT_AMOUNT, NET_AMOUNT) VALUES (?,?,?,?,?,?,?,?,?,?,?)',
            [$row['ID'], $row['IDPAG'], $course['ID_PREU'], $row['ANY'], $row['MES'], $row['CURS'],
                $course['HORES'], $tariff['DISCOUNT_REF_ID'], DecimalAmount::format($base),
                DecimalAmount::format($base - $net), $payable]);
        return $payable;
    }

    private function freezeFunded(\PDO $web, array $row, array $course): string
    {
        $tariffs = $this->rows($web,
            "SELECT p.IMPORT AS BASE_AMOUNT, d.PREU AS CONTRACT_AMOUNT, d.ID AS DISCOUNT_REF_ID, "
            . "d.USOC_CONTRACT_REF, d.USOC_APPROVAL_REF, d.USOC_APPROVED_BY, "
            . "UNIX_TIMESTAMP(d.DATAI) AS APPROVED_AT_UNIX, UNIX_TIMESTAMP(d.DATAF) AS VALID_UNTIL_UNIX "
            . "FROM descomptes d INNER JOIN preu p ON p.ID = d.ID_PREU "
            . "WHERE d.ID_PREU = ? AND d.TIPUS = 0 AND d.USOC_PAYMENT_MODEL = 'ENTITY_FINANCING' "
            . "AND d.USOC_COURSE_YEAR = ? AND d.MES = ? AND d.CURS = ? "
            . "AND d.DATAI <= CURRENT_TIMESTAMP AND (d.DATAF IS NULL OR d.DATAF >= CURRENT_TIMESTAMP) "
            . "AND p.DATAI <= CURRENT_TIMESTAMP AND (p.DATAF IS NULL OR p.DATAF >= CURRENT_TIMESTAMP) "
            . "LIMIT 2 FOR UPDATE",
            [$course['ID_PREU'], $row['ANY'], $row['MES'], $row['CURS']]);
        if (count($tariffs) !== 1 || (int) ($tariffs[0]['DISCOUNT_REF_ID'] ?? 0) < 1) {
            throw SifException::conflict('USOC contractual tariff is missing or ambiguous');
        }
        $tariff = $tariffs[0];
        foreach (['USOC_CONTRACT_REF' => 180, 'USOC_APPROVAL_REF' => 180, 'USOC_APPROVED_BY' => 120] as $field => $limit) {
            if (!is_string($tariff[$field] ?? null) || trim($tariff[$field]) === ''
                || strlen(trim($tariff[$field])) > $limit) {
                throw SifException::conflict('USOC tariff lacks existing contractual authorization');
            }
        }
        $params = $this->rows($web, 'SELECT VALOR FROM params WHERE TIPUS = ? '
            . 'AND DATAI <= CURRENT_TIMESTAMP AND (DATAF IS NULL OR DATAF >= CURRENT_TIMESTAMP) '
            . 'LIMIT 2 FOR UPDATE', ['anticipi-preu-usoc']);
        if (count($params) !== 1) {
            throw SifException::conflict('USOC configured student contribution is missing or ambiguous');
        }
        $base = self::cents($tariff['BASE_AMOUNT'] ?? null);
        $contract = self::cents($tariff['CONTRACT_AMOUNT'] ?? null);
        try {
            $amounts = UsocFundedCourseAmounts::split(DecimalAmount::format($base),
                DecimalAmount::format($base - $contract),
                DecimalAmount::format(self::cents($params[0]['VALOR'] ?? null)));
        } catch (\InvalidArgumentException $error) {
            throw SifException::conflict('USOC contractual tariff has invalid exact distribution');
        }
        $approval = 'descomptes:' . $tariff['DISCOUNT_REF_ID'] . '|' . trim($tariff['USOC_APPROVAL_REF']);
        if (strlen($approval) > 180 || (int) ($tariff['APPROVED_AT_UNIX'] ?? 0) < 1) {
            throw SifException::conflict('USOC contractual tariff approval reference is invalid');
        }
        $this->insert($web, 'INSERT INTO usoc_enrollment_contract_quote '
            . '(ID_INSC, IDPAG, ID_PREU, COURSE_YEAR, COURSE_MONTH, COURSE_CODE, '
            . 'CONTRACT_REF, APPROVAL_REF, APPROVED_BY, APPROVED_AT, VALID_UNTIL, '
            . 'BASE_AMOUNT, DISCOUNT_AMOUNT, CONTRACT_AMOUNT, STUDENT_AMOUNT, ENTITY_AMOUNT) '
            . 'VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
            [$row['ID'], $row['IDPAG'], $course['ID_PREU'], $row['ANY'], $row['MES'], $row['CURS'],
                trim($tariff['USOC_CONTRACT_REF']), $approval, trim($tariff['USOC_APPROVED_BY']),
                gmdate('Y-m-d H:i:s', (int) $tariff['APPROVED_AT_UNIX']),
                $tariff['VALID_UNTIL_UNIX'] === null ? null : gmdate('Y-m-d H:i:s', (int) $tariff['VALID_UNTIL_UNIX']),
                $amounts['base_amount'], $amounts['discount_amount'], $amounts['contract_amount'],
                $amounts['student_amount'], $amounts['entity_amount']]);
        return $amounts['student_amount'];
    }

    private function assertTransactional(\PDO $web, array $tables): void
    {
        $marks = implode(',', array_fill(0, count($tables), '?'));
        $rows = $this->rows($web, 'SELECT TABLE_NAME, ENGINE FROM information_schema.TABLES '
            . 'WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN (' . $marks . ')', $tables);
        $found = [];
        foreach ($rows as $row) $found[$row['TABLE_NAME']] = strtoupper((string) $row['ENGINE']);
        foreach ($tables as $table) {
            if (($found[$table] ?? '') !== 'INNODB') {
                throw SifException::conflict('USOC offer preparation requires transactional source tables');
            }
        }
    }

    private function rows(\PDO $web, string $sql, array $params): array
    {
        $stmt = $web->prepare($sql);
        if (!$stmt instanceof \PDOStatement || !$stmt->execute($params)) {
            throw SifException::unavailable('USOC authoritative offer source is unavailable');
        }
        return $stmt->fetchAll(\PDO::FETCH_ASSOC);
    }

    private function insert(\PDO $web, string $sql, array $params): void
    {
        $stmt = $web->prepare($sql);
        if (!$stmt instanceof \PDOStatement || !$stmt->execute($params) || $stmt->rowCount() !== 1) {
            throw SifException::conflict('USOC frozen offer could not be inserted exactly once');
        }
    }

    private static function cents(mixed $amount): int
    {
        try { return DecimalAmount::cents($amount); }
        catch (\Throwable $error) { throw SifException::conflict('USOC offer needs exact authoritative money'); }
    }
}

