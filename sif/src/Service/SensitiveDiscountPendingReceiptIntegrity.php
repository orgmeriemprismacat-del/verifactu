<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * Byte-compatible verification of the WEB UC-107 academic mutex and the
 * UC-020b provisional quote digest. No I/O, grants or payment authority.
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
        $idpag=filter_var($enrollment['IDPAG']??null,FILTER_VALIDATE_INT);
        if (!is_int($idpag)||$idpag<1||$idpag>2147483647
            || !is_string($dni) || preg_match('/^[A-Z0-9-]{4,10}$/D', $dni) !== 1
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
            ['web_dev', $dni, $course, (int)$year, $edition],
            JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR
        )), 0, 54);
        $quote = hash('sha256', json_encode([
            'academic_lock' => $academic,
            'request_hash' => $requestHash,
            'course' => $course,
            'year' => (int)$year,
            'edition' => $edition,
            'type' => (int)$type,
            'gross' => $gross,
            'net' => $net,
            'idpag' => $idpag,
        ], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
        if (($receipt['REQUEST_HASH'] ?? null) !== $requestHash
            || !is_string($receipt['ACADEMIC_KEY'] ?? null)
            || !hash_equals($academic, $receipt['ACADEMIC_KEY'])
            || !is_string($receipt['QUOTE_FINGERPRINT'] ?? null)
            || !hash_equals($quote, $receipt['QUOTE_FINGERPRINT'])) {
            throw SifException::conflict('UC020b provisional WEB receipt commitment changed.');
        }
        return ['academic_key' => $academic, 'quote_fingerprint' => $quote];
    }
}
