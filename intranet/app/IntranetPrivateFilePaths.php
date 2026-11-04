<?php
declare(strict_types=1);

/**
 * Resolució de fitxers legacy fora del DocumentRoot; mai des del cwd.
 * Les dades i credencials del servidor NO són part del repositori.
 */
final class IntranetPrivateFilePaths
{
    private static function directory(string $child): string
    {
        if (!in_array($child, ['fitxers', 'auth', 'config'], true)) {
            throw new RuntimeException('INTRANET_PRIVATE_DIRECTORY_DENIED', 503);
        }
        $private = realpath(dirname(__DIR__) . '/private');
        $folder = $private === false ? false : realpath($private . '/' . $child);
        $public = realpath(dirname(__DIR__) . '/public');
        if ($private === false || $folder === false || !is_dir($folder)
            || !str_starts_with($folder, $private . DIRECTORY_SEPARATOR)
            || ($public !== false && ($folder === $public
                || str_starts_with($folder, $public . DIRECTORY_SEPARATOR)))) {
            throw new RuntimeException('INTRANET_PRIVATE_STORAGE_NOT_CONFIGURED', 503);
        }
        return $folder;
    }

    /** Filename only; direct path segments, separators, NUL and traversal are forbidden. */
    private static function filename(string $name): string
    {
        if (strlen($name) < 1 || strlen($name) > 240
            || basename($name) !== $name || str_contains($name, '..')
            || str_contains($name, "\0") || preg_match('/^[a-zA-Z0-9_.:-]+$/D', $name) !== 1) {
            throw new RuntimeException('INTRANET_PRIVATE_FILENAME_DENIED', 503);
        }
        return $name;
    }

    public static function file(string $filename): string
    {
        $safeName = self::filename($filename);
        if (!preg_match('/\\.(?:csv|txt)$/iD', $safeName)) {
            throw new RuntimeException('INTRANET_PRIVATE_FILE_TYPE_DENIED', 503);
        }
        return self::directory('fitxers') . DIRECTORY_SEPARATOR . $safeName;
    }

    public static function googleClientConfig(): string
    {
        $file = self::directory('config') . DIRECTORY_SEPARATOR . 'google-client.json';
        if (!is_file($file) || is_link($file)) {
            throw new RuntimeException('INTRANET_GOOGLE_CLIENT_NOT_CONFIGURED', 503);
        }
        return $file;
    }

    public static function googleToken(string $username): string
    {
        $file = self::directory('auth') . DIRECTORY_SEPARATOR . 'token-' . self::filename($username) . '.json';
        if (is_link($file)) {
            throw new RuntimeException('INTRANET_GOOGLE_TOKEN_PATH_DENIED', 503);
        }
        return $file;
    }
}
