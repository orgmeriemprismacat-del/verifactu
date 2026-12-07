<?php

declare(strict_types=1);

namespace Prisma\Sif\Repository;

use Prisma\Sif\Domain\DecimalAmount;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\UsocFundedCourseAmounts;

/** SELECT-only adapter of the current WEB conveni tariff, never affiliate TIPUS=4. */
final class UsocCourseChangePricingReader
{
    public static function targetRequest(array $input): array
    {
        if (array_diff(array_keys($input), ['year', 'month', 'course', 'change_number']) !== []) {
            throw SifException::validation('USOC change target accepts edition and change number only');
        }
        foreach (['year', 'month', 'course', 'change_number'] as $key) {
            if (!is_string($input[$key] ?? null) && !is_int($input[$key] ?? null)) {
                throw SifException::validation('Invalid USOC target ' . $key);
            }
        }
        $year = trim((string) $input['year']);
        $month = trim((string) $input['month']);
        $course = trim((string) $input['course']);
        $change = (string) $input['change_number'];
        if (preg_match('/^20[0-9]{2}$/D', $year) !== 1 || $month === '' || strlen($month) > 16
            || $course === '' || strlen($course) > 64 || preg_match('/^[0-4]$/D', $change) !== 1) {
            throw SifException::validation('Invalid USOC target edition or change number');
        }
        return ['year' => $year, 'month' => $month, 'course' => $course, 'change_number' => (int) $change];
    }

    public function load(\PDO $web, ?\PDO $intranet, int $idInsc, int $idpag, array $input): array
    {
        $selector = self::targetRequest($input);
        if ($idInsc <= 0 || $idpag <= 0) {
            throw SifException::validation('Invalid USOC change source identity');
        }
        $source = $this->one($web,
            "SELECT ID, IDPAG, `ANY`, MES, CURS, TIPUS_DESC, VALID_DESC, USOC_PAYMENT_MODEL
             FROM inscripcions WHERE ID = ? AND IDPAG = ?
             AND `INSC CURS` IN ('0', '1', 'M') AND (TIPUS_INSC IS NULL OR TIPUS_INSC <> 'T')
             AND NOT EXISTS (SELECT 1 FROM inscripcions other WHERE other.IDPAG = inscripcions.IDPAG AND other.ID <> inscripcions.ID)
             LIMIT 2", [$idInsc, $idpag], 'USOC source enrollment missing or ambiguous');
        if ((string) ($source['ID'] ?? '') !== (string) $idInsc
            || (string) ($source['IDPAG'] ?? '') !== (string) $idpag
            || (int) ($source['TIPUS_DESC'] ?? 0) !== 4 || (int) ($source['VALID_DESC'] ?? 0) !== 1
            || ($source['USOC_PAYMENT_MODEL'] ?? null) !== 'ENTITY_FINANCING') {
            throw SifException::conflict('USOC change requires a validated entity-funded source');
        }
        if ((string) $source['ANY'] === $selector['year'] && (string) $source['MES'] === $selector['month']
            && (string) $source['CURS'] === $selector['course']) {
            throw SifException::conflict('USOC target edition must differ from source');
        }
        $edition = $this->one($web,
            'SELECT NOM_CURS, HORES, ID_PREU FROM curs WHERE `ANY` = ? AND MES = ? AND CURS = ? LIMIT 2',
            [$selector['year'], $selector['month'], $selector['course']], 'USOC target course missing or ambiguous');
        $priceId = filter_var($edition['ID_PREU'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($priceId === false) {
            throw SifException::conflict('Invalid USOC target price identity');
        }
        $tariff = $this->one($web,
            "SELECT p.IMPORT AS BASE_AMOUNT, d.PREU AS CONTRACT_AMOUNT, d.ID AS TARIFF_ID,
                    d.USOC_CONTRACT_REF, d.USOC_APPROVAL_REF, d.USOC_APPROVED_BY,
                    UNIX_TIMESTAMP(d.DATAI) AS APPROVAL_FROM, UNIX_TIMESTAMP(d.DATAF) AS APPROVAL_UNTIL
             FROM descomptes d INNER JOIN preu p ON p.ID = d.ID_PREU
             WHERE d.ID_PREU = ? AND d.TIPUS = 0 AND d.USOC_PAYMENT_MODEL = 'ENTITY_FINANCING'
             AND d.USOC_COURSE_YEAR = ? AND d.MES = ? AND d.CURS = ?
             AND d.DATAI <= CURRENT_TIMESTAMP AND (d.DATAF IS NULL OR d.DATAF >= CURRENT_TIMESTAMP)
             AND p.DATAI <= CURRENT_TIMESTAMP AND (p.DATAF IS NULL OR p.DATAF >= CURRENT_TIMESTAMP)
             LIMIT 2", [$priceId, $selector['year'], $selector['month'], $selector['course']],
            'USOC contractual target tariff missing or ambiguous');
        foreach (['USOC_CONTRACT_REF', 'USOC_APPROVAL_REF', 'USOC_APPROVED_BY'] as $field) {
            if (!is_string($tariff[$field] ?? null) || trim($tariff[$field]) === '') {
                throw SifException::conflict('USOC target tariff approval evidence missing');
            }
        }
        $from = filter_var($tariff['APPROVAL_FROM'] ?? null, FILTER_VALIDATE_INT);
        $until = ($tariff['APPROVAL_UNTIL'] ?? null) === null ? null : filter_var($tariff['APPROVAL_UNTIL'], FILTER_VALIDATE_INT);
        if ($from === false || $from <= 0 || $until === false || ($until !== null && $until <= $from)) {
            throw SifException::conflict('Invalid USOC target tariff approval window');
        }
        $tariffId = filter_var($tariff['TARIFF_ID'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($tariffId === false) {
            throw SifException::conflict('Invalid USOC target tariff identity');
        }
        $base = $this->cents($tariff['BASE_AMOUNT'] ?? null);
        $contract = $this->cents($tariff['CONTRACT_AMOUNT'] ?? null);
        try {
            $amounts = UsocFundedCourseAmounts::split(DecimalAmount::format($base), DecimalAmount::format($base - $contract));
        } catch (\InvalidArgumentException) {
            throw SifException::conflict('Invalid USOC target contractual split');
        }
        $fee = 0;
        if ($selector['change_number'] === 4) {
            if ($intranet === null) throw SifException::unavailable('USOC management fee source unavailable');
            $sourceEdition = $this->one($web,
                'SELECT HORES FROM curs WHERE `ANY` = ? AND MES = ? AND CURS = ? LIMIT 2',
                [$source['ANY'], $source['MES'], $source['CURS']], 'USOC source hours missing or ambiguous');
            $hours = $sourceEdition['HORES'] ?? null;
            if ((!is_string($hours) && !is_int($hours)) || trim((string) $hours) === '') {
                throw SifException::conflict('Invalid USOC source course hours');
            }
            $feeRow = $this->one($intranet,
                "SELECT VALOR FROM params WHERE PARAM = 'despeses-gestio' AND TIPUS = ?
                 AND DATAI <= CURRENT_TIMESTAMP AND (DATAF IS NULL OR DATAF >= CURRENT_TIMESTAMP) LIMIT 2",
                [(string) $hours], 'USOC management fee missing or ambiguous');
            $fee = $this->cents($feeRow['VALOR'] ?? null);
        }
        return $selector + [
            'kind' => 'COURSE', 'title' => (string) ($edition['NOM_CURS'] ?? ''), 'price_id' => $priceId,
            // Historical field name retained for the existing planner: the
            // obligation shared by the payers is the final contractual net.
            'target_standard_course_amount' => $amounts['contract_amount'],
            'target_student_course_amount' => $amounts['student_amount'],
            'management_fee' => DecimalAmount::format($fee),
            'contract_quote' => $amounts + ['tariff_id' => $tariffId,
                'contract_ref' => trim($tariff['USOC_CONTRACT_REF']),
                'approval_ref' => 'descomptes:' . $tariffId . '|' . trim($tariff['USOC_APPROVAL_REF']),
                'approved_by' => trim($tariff['USOC_APPROVED_BY']),
                'approved_at' => gmdate('Y-m-d H:i:s', $from),
                'valid_until' => $until === null ? null : gmdate('Y-m-d H:i:s', $until)],
            'target_request' => $selector,
        ];
    }

    public static function fingerprint(array $target): string
    {
        return hash('sha256', json_encode(self::canonical($target), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
    }

    /** MySQL JSON does not preserve object key order. */
    public static function canonical(array $value): array
    {
        if (!array_is_list($value)) ksort($value, SORT_STRING);
        foreach ($value as $key => $item) {
            if (is_array($item)) $value[$key] = self::canonical($item);
        }
        return $value;
    }

    private function cents(mixed $amount): int
    {
        if (!is_string($amount) && !is_int($amount)) throw SifException::conflict('Invalid exact USOC tariff amount');
        try { $cents = DecimalAmount::cents($amount); }
        catch (\InvalidArgumentException) { throw SifException::conflict('Invalid exact USOC tariff amount'); }
        if ($cents < 0) throw SifException::conflict('Negative USOC tariff amount');
        return $cents;
    }

    private function one(\PDO $db, string $sql, array $args, string $message): array
    {
        try {
            $statement = $db->prepare($sql);
            if ($statement === false || !$statement->execute($args)) throw SifException::conflict($message);
            $rows = $statement->fetchAll(\PDO::FETCH_ASSOC);
        } catch (\PDOException) {
            throw SifException::conflict('USOC target pricing schema unavailable');
        }
        if (count($rows) !== 1 || !is_array($rows[0])) throw SifException::conflict($message);
        return $rows[0];
    }
}
