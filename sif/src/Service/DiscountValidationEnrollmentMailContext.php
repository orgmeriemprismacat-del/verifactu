<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * Bounded, read-only WEB context for the three staff validation notices.
 * The caller must first verify its durable decision and recipient. This
 * reader neither authorizes a payment nor creates evidence or a discount.
 */
final class DiscountValidationEnrollmentMailContext
{
    public static function load(\PDO $web, int $idInsc): array
    {
        if ($idInsc < 1 || $idInsc > 2147483647
            || $web->getAttribute(\PDO::ATTR_ERRMODE) !== \PDO::ERRMODE_EXCEPTION) {
            throw SifException::validation('Invalid enrollment mail context');
        }
        $owns = !$web->inTransaction();
        try {
            if ($owns && !$web->beginTransaction()) {
                throw SifException::unavailable('Enrollment mail read cannot start');
            }
            $rows = self::rows($web,
                'SELECT i.ID, i.ANY, i.MES, i.CURS, i.NOM, i.COGNOMS, i.DNI, i.CORREU, '
                . 'i.TELEFON, i.ADRECA, i.Codi_Postal, i.Poblacio, i.PERFIL, i.Titulacio, '
                . 'i.TIPUS_DESC, i.VALID_DESC, CAST(i.A_PAGAR AS CHAR) AS A_PAGAR, '
                . 'CAST(i.PAGAMENT AS CHAR) AS PAGAMENT, i.IDPAG, '
                . 'i.FRACCIONAT, i.INSC_MAILING, i.USOC_PAYMENT_MODEL FROM inscripcions i WHERE i.ID = ? LIMIT 2',
                [$idInsc]
            );
            if (count($rows) !== 1 || (int)($rows[0]['ID'] ?? 0) !== $idInsc) {
                throw SifException::conflict('Enrollment mail source missing or ambiguous');
            }
            $row = $rows[0];
            $email = self::email($row['CORREU'] ?? null);
            $course = self::rows($web,
                'SELECT DISTINCT c.NOM_CURS, c.DATAI, c.DATAF, CAST(c.HORES AS CHAR) AS HORES, c.ID_PREU, '
                . 'c.DATA_RESOL, c.CURS_ESCOLAR FROM curs c '
                . 'WHERE c.ANY = ? AND c.MES = ? AND c.CURS = ? LIMIT 2',
                [$row['ANY'], $row['MES'], $row['CURS']]
            );
            if (count($course) !== 1) {
                throw SifException::conflict('Enrollment mail course missing or ambiguous');
            }
            $course = $course[0];
            $start = self::date($course['DATAI'] ?? null);
            $end = self::date($course['DATAF'] ?? null);
            if ($end < $start || trim((string)($course['NOM_CURS'] ?? '')) === '') {
                throw SifException::conflict('Enrollment mail course context invalid');
            }
            $novices = self::rows($web,
                'SELECT ID, VALIDAT FROM recent_titulat WHERE ID_INSC = ? LIMIT 2', [$idInsc]);
            if (count($novices) > 1) {
                throw SifException::conflict('Enrollment mail novice review ambiguous');
            }
            $novice = $novices === [] ? null : self::status($novices[0]['VALIDAT'] ?? null);
            $prices = self::rows($web,
                'SELECT CAST(IMPORT AS CHAR) AS IMPORT FROM preu WHERE ID = ? AND DATAI <= CURRENT_TIMESTAMP '
                . 'AND (DATAF IS NULL OR DATAF >= CURRENT_TIMESTAMP) LIMIT 2', [$course['ID_PREU']]);
            if (count($prices) > 1) {
                throw SifException::conflict('Enrollment mail base tariff ambiguous');
            }
            // A historic enrollment's base tariff may have expired. Its
            // actual amount remains the persisted A_PAGAR, never recomputed.
            $base = $prices === [] ? null : self::cents($prices[0]['IMPORT']);
            $alerts = self::rows($web,
                'SELECT VALOR FROM params WHERE TIPUS = ? AND VALOR LIKE ? '
                . 'AND DATAI <= CURRENT_TIMESTAMP AND (DATAF IS NULL OR DATAF >= CURRENT_TIMESTAMP) '
                . 'ORDER BY VALOR LIMIT 2',
                ['alerta-confirmació-inscripcio', (string)$row['CURS'] . '|%']
            );
            $alert = $alerts === [] ? '' : (explode('|', (string)$alerts[0]['VALOR'], 2)[1] ?? '');
            if (strlen($alert) > 20000) {
                throw SifException::conflict('Enrollment mail course alert invalid');
            }
            $type = filter_var($row['TIPUS_DESC'], FILTER_VALIDATE_INT);
            if ($type === false || $type < 0 || $type > 999) {
                throw SifException::conflict('Enrollment mail discount type invalid');
            }
            $context = [
                'id_insc' => $idInsc, 'idpag' => (int)$row['IDPAG'],
                'student_email' => $email,
                'student_name' => self::field($row['NOM'], 255),
                'student_surname' => self::field($row['COGNOMS'], 255),
                'student_document' => self::field($row['DNI'], 80),
                'student_phone' => self::field($row['TELEFON'], 100),
                'student_address' => self::field($row['ADRECA'], 1000),
                'student_postcode' => self::field($row['Codi_Postal'], 30),
                'student_town' => self::field($row['Poblacio'], 255),
                'profile' => self::field($row['PERFIL'], 2000),
                'qualification' => self::field($row['Titulacio'], 2000),
                'course_code' => self::field($row['CURS'], 80),
                'course_month' => self::field($row['MES'], 80),
                'course_year' => (int)$row['ANY'],
                'course_title' => self::field($course['NOM_CURS'], 1000),
                'course_start' => $start, 'course_end' => $end,
                'course_hours' => self::field($course['HORES'], 30),
                'course_school_year' => self::field($course['CURS_ESCOLAR'], 80),
                'course_recognized' => !in_array($course['DATA_RESOL'], [null, '', '0000-00-00'], true),
                'course_alert_html' => $alert,
                'discount_type' => $type, 'discount_status' => self::status($row['VALID_DESC'] ?? 0),
                'novice_status' => $novice,
                'usoc_payment_model' => (string)($row['USOC_PAYMENT_MODEL'] ?? ''),
                'amount_cents' => self::cents($row['A_PAGAR']),
                'paid_cents' => self::cents($row['PAGAMENT'] ?? '0'),
                'base_amount_cents' => $base,
                'installments' => (string)$row['FRACCIONAT'] === '1',
                'mailing_consent' => (string)$row['INSC_MAILING'] === '1',
            ];
            if ($owns && !$web->commit()) {
                throw SifException::unavailable('Enrollment mail read cannot finish');
            }
            return $context;
        } catch (\Throwable $error) {
            if ($owns && $web->inTransaction()) $web->rollBack();
            if ($error instanceof SifException) throw $error;
            throw SifException::unavailable('Enrollment mail context cannot be read');
        }
    }

    private static function rows(\PDO $web, string $sql, array $parameters): array
    {
        $stmt = $web->prepare($sql);
        if (!$stmt instanceof \PDOStatement || $stmt->execute($parameters) !== true) {
            throw SifException::unavailable('Enrollment mail context query failed');
        }
        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        if (!is_array($rows) || count($rows) > 2
            || !in_array($stmt->errorCode(), ['00000', '02000'], true)) {
            throw SifException::unavailable('Enrollment mail context result incomplete');
        }
        return $rows;
    }

    public static function cents(mixed $raw): int
    {
        if ((!is_string($raw) && !is_int($raw))
            || preg_match('/^(0|[1-9][0-9]{0,9})(?:\.([0-9]{1,2}))?$/D', (string)$raw, $m) !== 1) {
            throw SifException::conflict('Enrollment mail amount invalid');
        }
        return (int)$m[1] * 100 + (int)str_pad($m[2] ?? '', 2, '0');
    }

    public static function email(mixed $raw): string
    {
        if (!is_string($raw) || strlen($raw) > 190 || strpbrk($raw, "\r\n\0") !== false
            || !filter_var(trim($raw), FILTER_VALIDATE_EMAIL)) {
            throw SifException::conflict('Enrollment mail address invalid');
        }
        return strtolower(trim($raw));
    }

    private static function status(mixed $raw): int
    {
        if (!in_array($raw, [0, 1, 2, '0', '1', '2'], true)) {
            throw SifException::conflict('Enrollment mail validation status invalid');
        }
        return (int)$raw;
    }

    private static function field(mixed $raw, int $max): string
    {
        if ($raw === null) return '';
        if ((!is_string($raw) && !is_int($raw)) || strlen((string)$raw) > $max
            || str_contains((string)$raw, "\0")) {
            throw SifException::conflict('Enrollment mail field invalid');
        }
        return trim((string)$raw);
    }

    private static function date(mixed $raw): string
    {
        if (!is_string($raw)) throw SifException::conflict('Enrollment mail date invalid');
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', substr($raw, 0, 10));
        if (!$date || $date->format('Y-m-d') !== substr($raw, 0, 10)) {
            throw SifException::conflict('Enrollment mail date invalid');
        }
        return $date->format('Y-m-d');
    }
}
