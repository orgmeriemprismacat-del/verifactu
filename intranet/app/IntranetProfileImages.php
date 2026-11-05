<?php
declare(strict_types=1);

/** Reviewed legacy profile filenames. Never fetch a profile photo from a remote URL. */
final class IntranetProfileImages
{
    private const LEGACY_TO_LOCAL = [
        '40342476.jpg' => '40342476.jpg',
        '40360802.jpg' => '40360802.jpg',
        '40526355.jpg' => '40526355.png',
        '41532648.jpg' => '41532648.png',
        '41534353.jpg' => '41534353.png',
        '41603025.jpg' => '41603025.jpg',
        '41743111.jpg' => '41743111.jpg',
        '45171998.jpg' => '45171998.jpg',
        '77922662.jpg' => '77922662.jpg',
        'admin.jpg' => 'admin.jpg',
        'albus-dumbledore.jpg' => 'albus-dumbledore.jpg',
        'coord_pablo.jpg' => 'coord_pablo.jpg',
        'meriem-rol-altres.jpg' => 'meriem-rol-altres.jpg',
        'secre_cristina.jpg' => 'secre_cristina.jpg',
        'testing.jpg' => 'testing.jpg',
    ];

    /**
     * Accept canonical local filenames in IMG_PERFIL. Keep a strictly scoped
     * parser for migrated legacy URLs so old rows continue to work during DEV
     * normalization. No untrusted URLs or arbitrary private paths.
     */
    public static function approvedFilename(mixed $reference): ?string
    {
        if (!is_string($reference) || strlen($reference) > 300) return null;
        $reference = trim($reference);

        if (preg_match('~^([a-zA-Z0-9_-]+\.(?:jpg|png))$~D', $reference, $match) !== 1
            && preg_match('~^(?:(?:https://campus\.prisma\.cat/intranet|https://intranet(?:-dev)?\.prisma\.cat)?/)?(?:intranet/)?img/perfils/([a-zA-Z0-9_-]+\.(?:jpg|png))$~D', $reference, $match) !== 1) {
            return null;
        }

        // Three historical .jpg references resolve to real .png files.
        // Canonical .png filenames are valid too, but only when allowlisted.
        $filename = $match[1];
        return self::LEGACY_TO_LOCAL[$filename]
            ?? (in_array($filename, self::LEGACY_TO_LOCAL, true) ? $filename : null);
    }

    public static function privatePath(string $filename): ?string
    {
        if (!in_array($filename, self::LEGACY_TO_LOCAL, true)) return null;
        return dirname(__DIR__) . '/private/media/assets/img/profiles/' . $filename;
    }

    public static function available(string $filename): bool
    {
        $path = self::privatePath($filename);
        return $path !== null && !is_link($path) && is_file($path)
            && ($size = filesize($path)) !== false && $size > 0 && $size <= 2097152;
    }
}
