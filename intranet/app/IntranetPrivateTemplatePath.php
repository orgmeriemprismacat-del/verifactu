<?php
declare(strict_types=1);

/**
 * Ruta absoluta de plantilles de INTRANET (mai DocumentRoot).
 * La ruta de cada plantilla és un literal de codi revisat, no entrada d'usuari.
 */
final class IntranetPrivateTemplatePath
{
    public static function resolve(string $relative): string
    {
        if (preg_match('~^templates/[a-zA-Z0-9_/-]+\\.php$~D', $relative) !== 1
            || str_contains($relative, '//') || str_contains($relative, '..')) {
            throw new RuntimeException('INTRANET_TEMPLATE_PATH_REJECTED', 503);
        }
        $root = realpath(dirname(__DIR__) . '/templates');
        $target = realpath(dirname(__DIR__) . '/' . $relative);
        if ($root === false || $target === false
            || !str_starts_with($target, $root . DIRECTORY_SEPARATOR)
            || !is_file($target) || is_link(dirname(__DIR__) . '/' . $relative)) {
            throw new RuntimeException('INTRANET_TEMPLATE_NOT_AVAILABLE', 503);
        }
        return $target;
    }
}
