<?php
declare(strict_types=1);

/**
 * A related pack is optional content on a course detail page.
 *
 * Error 2624 is raised by Pack when at least one required edition is no
 * longer open for registration. Do not make the parent course unavailable
 * just because an optional related pack has expired.
 *
 * This policy must NOT be used by the pack detail or checkout: those flows
 * must still reject registrations for a closed pack.
 */
final class PublicCourseRelatedPack
{
    public static function load(callable $factory): ?object
    {
        try {
            return $factory();
        } catch (Exception $exception) {
            // Only the legacy domain exception; never disguise a MySQL or
            // other infrastructure exception that happens to have code 2624.
            if (get_class($exception) !== Exception::class
                || (int) $exception->getCode() !== 2624
                || $exception->getMessage() !== '') {
                throw $exception;
            }
            return null;
        }
    }
}
