<?php
declare(strict_types=1);

/**
 * UC020b course eligibility is governed by the active WEB tariff, not a second
 * manually maintained list of courses.  This policy only admits requests; it
 * never proves entitlement, document custody, review or payment authorization.
 */
final class UC020bPendingCatalogPolicy
{
    /** @return array<string,list<string>> */
    public static function resolve(?string $raw): array
    {
        // The existing DEV-only enrollment gate remains mandatory.  No other
        // environment acquires documentary rights by omitting this variable.
        if ($raw === null || trim($raw) === '') {
            return [
                '5' => ['TOTS'],
                '6' => ['TOTS'],
                '7' => ['TOTS'],
                '8' => ['TOTS'],
            ];
        }
        if (strlen($raw) > 4096) {
            throw new RuntimeException('UC020B_PENDING_CATALOG_INVALID', 503);
        }
        try {
            $catalog = json_decode($raw, true, 8, JSON_THROW_ON_ERROR);
        } catch (JsonException $error) {
            throw new RuntimeException('UC020B_PENDING_CATALOG_INVALID', 503, $error);
        }
        if (!is_array($catalog) || $catalog === [] || array_is_list($catalog)) {
            throw new RuntimeException('UC020B_PENDING_CATALOG_INVALID', 503);
        }
        foreach ($catalog as $type => $courses) {
            if (!in_array((string) $type, ['5', '6', '7', '8'], true)
                || !is_array($courses) || $courses === [] || !array_is_list($courses)) {
                throw new RuntimeException('UC020B_PENDING_CATALOG_INVALID', 503);
            }
            foreach ($courses as $course) {
                if (!is_string($course)
                    || preg_match('/^[A-Z0-9_.:-]{1,10}$/D', $course) !== 1) {
                    throw new RuntimeException('UC020B_PENDING_CATALOG_INVALID', 503);
                }
            }
        }
        return $catalog;
    }

    /** @return array<string,list<string>> */
    public static function fromEnvironment(): array
    {
        $raw = getenv('WEB_UC020B_PENDING_CATALOG_JSON');
        return self::resolve(is_string($raw) ? $raw : null);
    }
}
