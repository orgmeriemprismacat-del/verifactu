<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Domain\StrictMoneyCents;
use Prisma\Sif\Exception\SifException;

/**
 * UC-029: private DEV-only monetary balance read for a SIF-verified Moodle holder.
 *
 * This deliberately exposes only the synthetic DEV_FIXTURE pilot. A credit
 * backed by real economic funds needs its own provenance/eligibility policy
 * before generalization. The caller must not infer spend authorization or
 * create an invoice from this read-only answer.
 */
final class Uc029DevVerifiedCreditBalanceReader
{
    /**
     * @param callable(string,string,string,string):array $findBindings
     * @param callable(string):array $findCredits
     * @return array{monetary_available_cents:int,promotional_available_cents:int,eligible_credit_count:int,mode:string}
     */
    public static function read(
        array $claim,
        string $environment,
        string $campusOrigin,
        string $bindingPepper,
        string $physicalSchema,
        string $expectedCourseCode,
        callable $findBindings,
        callable $findCredits,
        ?string $today = null
    ): array {
        if ($environment !== 'development' || $physicalSchema !== 'sif_dev') {
            throw SifException::forbidden('UC029 balance is restricted to SIF-DEV');
        }
        if (!is_string($claim['course_code'] ?? null)
            || $expectedCourseCode === ''
            || !hash_equals($expectedCourseCode, $claim['course_code'])) {
            throw SifException::forbidden('UC029 credit request is outside the approved course');
        }
        $matches = [];
        $verified = VerifiedCreditHolderIdentity::verify(
            $claim,
            $environment,
            $campusOrigin,
            $bindingPepper,
            static function (
                string $env,
                string $origin,
                string $userId,
                string $mac
            ) use ($findBindings, &$matches): array {
                $matches = $findBindings($env, $origin, $userId, $mac);
                return $matches;
            }
        );
        if (!$verified || count($matches) !== 1) {
            throw SifException::forbidden('UC029 holder is not verified');
        }
        $holder = self::nif((string) $matches[0]['HOLDER_NIF_CIF']);
        // This first release is deliberately only for the documented
        // synthetic fixture; it cannot disclose arbitrary credit holders.
        if ($holder !== '00000000T') {
            throw SifException::forbidden('UC029 DEV pilot holder is not eligible');
        }
        $date = $today ?? (new \DateTimeImmutable('now', new \DateTimeZone('Europe/Madrid')))->format('Y-m-d');
        $parsed = \DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        if (!$parsed || $parsed->format('Y-m-d') !== $date) {
            throw SifException::validation('Invalid balance reference date');
        }

        $credits = $findCredits($holder);
        if (!is_array($credits) || count($credits) > 100) {
            throw SifException::conflict('Credit scope is incomplete or invalid');
        }
        $total = 0;
        $count = 0;
        foreach ($credits as $credit) {
            if (!is_array($credit)
                || self::nif((string) ($credit['HOLDER_NIF_CIF'] ?? '')) !== $holder) {
                throw SifException::conflict('Credit query crossed holder scope');
            }
            if (($credit['SOURCE_TYPE'] ?? '') !== 'DEV_FIXTURE'
                || (string) ($credit['SOURCE_ID'] ?? '') !== '20261112'
                || ($credit['ESTAT'] ?? '') !== 'ACTIVE'
                || (($credit['REVIEW_AFTER'] ?? null) !== null
                    && (string) $credit['REVIEW_AFTER'] <= $date)) {
                continue;
            }
            $original = StrictMoneyCents::parse((string) ($credit['IMPORT_ORIGINAL'] ?? ''));
            $available = StrictMoneyCents::parse((string) ($credit['IMPORT_DISPONIBLE'] ?? ''));
            if ($original <= 0 || $available < 0 || $available > $original) {
                throw SifException::conflict('Invalid DEV credit amount');
            }
            if ($available === 0) {
                continue;
            }
            if ($available > PHP_INT_MAX - $total) {
                throw SifException::conflict('Credit balance overflow');
            }
            $total += $available;
            ++$count;
            if ($count > 1) {
                // The pilot grants exactly one tagged fixture per holder.
                // Fail closed instead of silently doubling a corrupted seed.
                throw SifException::conflict('Duplicate eligible DEV credit fixture');
            }
        }

        // No NIF, Moodle ID, UUID_CREDIT or personal data leave the SIF.
        // Promotional rights are separate and not eligible in this pilot.
        return [
            'monetary_available_cents' => $total,
            'promotional_available_cents' => 0,
            'eligible_credit_count' => $count,
            'mode' => 'DEV_FIXTURE_ONLY',
        ];
    }

    private static function nif(string $raw): string
    {
        return preg_replace('/[^A-Z0-9]/', '', strtoupper(trim($raw))) ?? '';
    }
}
