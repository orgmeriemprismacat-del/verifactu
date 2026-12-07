<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * Byte-compatible verification of the WEB UC-107 academic mutex and the
 * UC-020b provisional quote digest. Optional metadata inspection is SELECT-only;
 * neither verification nor inspection grants payment or document approval.
 */
final class SensitiveDiscountPendingReceiptIntegrity
{
    /** @return array{academic_key:string,quote_fingerprint:string} */
    public static function assertMatches(
        string $requestHash,
        array $enrollment,
        array $receipt,
        string $gross,
        string $net
    ): array {
        $dni = $enrollment['DNI'] ?? null;
        $course = $enrollment['CURS'] ?? null;
        $year = $enrollment['ANY'] ?? null;
        $edition = $enrollment['MES'] ?? null;
        $type = $enrollment['TIPUS_DESC'] ?? null;
        $academicDocument = self::academicDocument($enrollment);
        $idpag=filter_var($enrollment['IDPAG']??null,FILTER_VALIDATE_INT);
        $fractionated=$enrollment['FRACCIONAT']??0; // old receipts were nonfractional
        if (!is_int($idpag)||$idpag<1||$idpag>2147483647
            || !in_array($fractionated,[0,1,'0','1'],true)
            || !is_string($dni)
            || ($academicDocument === null && preg_match('/^[A-Z0-9-]{4,10}$/D', $dni) !== 1)
            || !is_string($course) || preg_match('/^[A-Z0-9_.:-]{1,10}$/D', $course) !== 1
            || (!is_string($year) && !is_int($year))
            || preg_match('/^[0-9]{4}$/D', (string)$year) !== 1
            || !is_string($edition) || preg_match('/^[A-Z0-9]{1,2}$/D', $edition) !== 1
            || (!is_string($type) && !is_int($type))
            || !in_array((string)$type, ['5','6','7','8'], true)
            || preg_match('/^[a-f0-9]{64}$/D', $requestHash) !== 1
            || preg_match('/^[0-9]{1,10}\.[0-9]{2}$/D', $gross) !== 1
            || preg_match('/^[0-9]{1,10}\.[0-9]{2}$/D', $net) !== 1) {
            throw SifException::conflict('UC020b WEB receipt identity is not canonical.');
        }
        $academic = 'uc107:reg:' . substr(hash('sha256', json_encode(
            [(getenv('SIF_ENV') === 'preproduction' ? 'web_pre' : 'web_dev'), $dni, $course, (int)$year, $edition],
            JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR
        )), 0, 54);
        $quoteData = [
            'academic_lock' => $academic,
            'request_hash' => $requestHash,
            'course' => $course,
            'year' => (int)$year,
            'edition' => $edition,
            'type' => (int)$type,
            'gross' => $gross,
            'net' => $net,
            'idpag' => $idpag,
        ];
        // Preserve the original order of every nonfractional digest.
        if ((string)$fractionated==='1') $quoteData['fractionated']=1;
        if ($academicDocument !== null) {
            // Presence versions the commitment. Never try the old digest for
            // a typed row, or infer a missing declaration from its number.
            $quoteData['academic_document'] = $academicDocument;
        }
        $quote = hash('sha256', json_encode($quoteData, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
        if (($receipt['REQUEST_HASH'] ?? null) !== $requestHash
            || !is_string($receipt['ACADEMIC_KEY'] ?? null)
            || !hash_equals($academic, $receipt['ACADEMIC_KEY'])
            || !is_string($receipt['QUOTE_FINGERPRINT'] ?? null)
            || !hash_equals($quote, $receipt['QUOTE_FINGERPRINT'])) {
            throw SifException::conflict('UC020b provisional WEB receipt commitment changed.');
        }
        return ['academic_key' => $academic, 'quote_fingerprint' => $quote];
    }

    /** Fixed suffix only after a complete proof of the old0/new2 column layout. */
    public static function documentColumnSuffix(\PDO $db): string
    {
        try {
            $stmt = $db->prepare(
                "SELECT COLUMN_NAME FROM information_schema.COLUMNS
                 WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='inscripcions'
                   AND COLUMN_NAME IN ('TIPUS_DOCUMENT','PAIS_EMISSOR_DOCUMENT')"
            );
        } catch (\PDOException $error) {
            throw SifException::unavailable('UC020b academic document schema is unavailable.');
        }
        if ($stmt === false) {
            throw SifException::unavailable('UC020b academic document schema is unavailable.');
        }
        try {
            if ($stmt->execute() !== true) {
                throw SifException::unavailable('UC020b academic document schema read failed.');
            }
            self::assertMetadataReadSucceeded($stmt);
            $columns = $stmt->fetchAll(\PDO::FETCH_ASSOC);
            self::assertMetadataReadSucceeded($stmt);
        } catch (\PDOException $error) {
            throw SifException::unavailable('UC020b academic document schema read failed.');
        } finally {
            try { $closed = $stmt->closeCursor(); }
            catch (\PDOException $error) {
                throw SifException::unavailable('UC020b academic document schema read did not close.');
            }
        }
        if ($closed !== true) {
            throw SifException::unavailable('UC020b academic document schema read did not close.');
        }
        if ($columns === []) return '';
        $names = [];
        foreach ($columns as $column) {
            if (!is_array($column) || !is_string($column['COLUMN_NAME'] ?? null)) {
                throw SifException::unavailable('UC020b academic document schema read is incomplete.');
            }
            $names[] = $column['COLUMN_NAME'];
        }
        sort($names);
        if ($names !== ['PAIS_EMISSOR_DOCUMENT', 'TIPUS_DOCUMENT']) {
            throw SifException::unavailable('UC020b academic document schema is only partially available.');
        }
        return ',TIPUS_DOCUMENT,PAIS_EMISSOR_DOCUMENT';
    }

    /** Return the exact persisted declaration, never a classification guess. */
    private static function academicDocument(array $enrollment): ?array
    {
        $hasType = array_key_exists('TIPUS_DOCUMENT', $enrollment);
        $hasCountry = array_key_exists('PAIS_EMISSOR_DOCUMENT', $enrollment);
        if (!$hasType && !$hasCountry) return null;
        if (!$hasType || !$hasCountry) {
            throw SifException::conflict('UC020b academic document declaration is incomplete.');
        }
        $type = $enrollment['TIPUS_DOCUMENT'];
        $country = $enrollment['PAIS_EMISSOR_DOCUMENT'];
        if ($type === null && $country === null) return null;
        $number = $enrollment['DNI'] ?? null;
        if (!is_string($type)
            || !in_array($type, ['DNI','NIE','PASSAPORT','DOC_ID_ESTRANGER','ALTRE_ACREDITATIU'], true)
            || !is_string($country) || preg_match('/^[A-Z]{2}$/D', $country) !== 1
            || (in_array($type, ['DNI','NIE'], true) && $country !== 'ES')
            || !is_string($number) || strlen($number) < 3 || strlen($number) > 30
            || preg_match('~\A[A-Z0-9][A-Z0-9 ./-]*[A-Z0-9]\z~D', $number) !== 1) {
            throw SifException::conflict('UC020b academic document declaration is not canonical.');
        }
        return ['number' => $number, 'type' => $type, 'country' => $country];
    }

    private static function assertMetadataReadSucceeded(\PDOStatement $stmt): void
    {
        $info = $stmt->errorInfo();
        if ($stmt->errorCode() !== '00000' || !is_array($info)
            || ($info[0] ?? null) !== '00000'
            || !in_array($info[1] ?? null, [null, 0, '0'], true)
            || !in_array($info[2] ?? null, [null, ''], true)) {
            throw SifException::unavailable('UC020b academic document schema read is incomplete.');
        }
    }
}
