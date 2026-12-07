<?php
declare(strict_types=1);

/** Private user photos, resolved from IMG_PERFIL without a hardcoded filename list. */
final class IntranetProfileImages
{
    private const MAX_FILE_BYTES = 2097152;
    private const FILENAME_PATTERN = '~^[a-zA-Z0-9_-]{1,180}\.(?:jpe?g|png)$~D';

    /**
     * Store only the basename in IMG_PERFIL. Legacy, strictly scoped image
     * references remain readable during the one-time database normalization.
     * No remote requests or caller-supplied filesystem paths are accepted.
     */
    public static function approvedFilename(mixed $reference): ?string
    {
        if (!is_string($reference) || strlen($reference) > 300) return null;
        $reference = trim($reference);
        if (preg_match(self::FILENAME_PATTERN, $reference) === 1) return $reference;

        // Local storage reference; not an HTTP-accessible URL.
        if (preg_match('~^/?private/assets/img/profiles/([a-zA-Z0-9_-]{1,180}\.(?:jpe?g|png))$~D', $reference, $match) === 1) {
            return $match[1];
        }

        // Previously persisted references from the old intranet only.
        if (preg_match('~^(?:(?:https://campus\.prisma\.cat/intranet|https://intranet(?:-dev)?\.prisma\.cat)?/)?(?:intranet/)?img/perfils/([a-zA-Z0-9_-]{1,180}\.(?:jpe?g|png))$~D', $reference, $match) === 1) {
            return $match[1];
        }
        return null;
    }

    public static function privatePath(string $filename): ?string
    {
        if (self::approvedFilename($filename) !== $filename) return null;
        $folder = dirname(__DIR__);
        foreach (['private', 'assets', 'img', 'profiles'] as $segment) {
            $folder .= DIRECTORY_SEPARATOR . $segment;
            if (is_link($folder)) return null;
        }
        $path = $folder . DIRECTORY_SEPARATOR . $filename;
        return is_link($path) ? null : $path;
    }

    public static function available(string $filename): bool
    {
        $path = self::privatePath($filename);
        if ($path === null || !is_file($path) || !is_readable($path)) return false;
        $size = filesize($path);
        if ($size === false || $size < 1 || $size > self::MAX_FILE_BYTES) return false;
        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($path);
        $extension = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
        return ($extension === 'png' && $mime === 'image/png')
            || (in_array($extension, ['jpg', 'jpeg'], true) && $mime === 'image/jpeg');
    }
}
