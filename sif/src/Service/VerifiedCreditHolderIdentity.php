<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

/**
 * UC-029 SIF-only owner verification. This is NOT a balance reader.
 *
 * The binding is previously attested by authorized staff independently of
 * Moodle.username, NIF typed on WEB, course selection or browser attributes.
 * Only SIF holds HOLDER_NIF_CIF. Nothing identifying is returned to WEB.
 */
final class VerifiedCreditHolderIdentity
{
    /**
     * @param callable(string,string,string,string):array $readRows
     *        Fetch 0-2 rows using exact parameters and BINARY-safe columns.
     */
    public static function verify(
        array $claim,
        string $environment,
        string $campusOrigin,
        string $bindingPepper,
        callable $readRows
    ): bool {
        if ($environment !== 'development'
            || strlen($bindingPepper) < 32 || strlen($bindingPepper) > 4096
            || !str_starts_with($campusOrigin, 'https://')) {
            return false;
        }
        $expectedKeys = ['environment','campus_origin','moodle_user_id',
            'moodle_username','course_code'];
        $keys = array_keys($claim);
        sort($keys);
        sort($expectedKeys);
        if ($keys !== $expectedKeys
            || ($claim['environment'] ?? null) !== $environment
            || ($claim['campus_origin'] ?? null) !== $campusOrigin
            || !is_string($claim['moodle_user_id'] ?? null)
            || preg_match('/^[1-9][0-9]{0,17}$/D', $claim['moodle_user_id']) !== 1
            || !is_string($claim['moodle_username'] ?? null)
            || $claim['moodle_username'] === ''
            || strlen($claim['moodle_username']) > 100
            || trim($claim['moodle_username']) !== $claim['moodle_username']
            || preg_match('/[\x00-\x20\x7f]/', $claim['moodle_username'])
            || !is_string($claim['course_code'] ?? null)
            || preg_match('/^[A-Z0-9_-]{2,32}$/D', $claim['course_code']) !== 1) {
            return false;
        }

        // Never compare a human identifier typed into a form. The Moodle
        // username is a signed backend property and the attestation is SIF-only.
        $usernameMac = hash_hmac('sha256', $claim['moodle_username'], $bindingPepper);
        $rows = $readRows(
            $environment, $campusOrigin, $claim['moodle_user_id'], $usernameMac
        );
        if (!is_array($rows) || count($rows) !== 1 || !is_array($rows[0])) {
            return false;
        }
        $row = $rows[0];
        return ($row['STATE'] ?? null) === 'VERIFIED'
            && is_string($row['HOLDER_NIF_CIF'] ?? null)
            && preg_match('/^[A-Z0-9]{5,20}$/D', $row['HOLDER_NIF_CIF']) === 1
            && is_string($row['VERIFICATION_REF'] ?? null)
            && trim($row['VERIFICATION_REF']) !== ''
            && is_string($row['VERIFIED_AT'] ?? null)
            && $row['VERIFIED_AT'] !== ''
            && ($row['REVOKED_AT'] ?? null) === null;
    }
}
