<?php
declare(strict_types=1);

require_once __DIR__ . '/IntranetDevHome.php';

/** Presentation only: invoke after the controller's existing session and route ACL. */
final class IntranetDevSectionLayout
{
    public static function render(object $user, string $route, string $content): ?string
    {
        if (getenv('SIF_ENV') !== 'development'
            || !in_array($_SERVER['HTTP_HOST'] ?? '', ['intranet-dev.prisma.cat', 'intranet-dev.prisma.cat:443'], true)) {
            return null;
        }
        $csrf = $_SESSION['dev_csrf'] ?? null;
        if (!is_string($csrf) || $csrf === '') {
            throw new RuntimeException('DEV_ACCESS_CSRF_REQUIRED', 401);
        }
        $field = '<input type="hidden" name="csrf" value="' . htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') . '">';
        $reader = new ConnexioIntranet();
        try {
            $reader->connectarBD();
            return IntranetDevHome::render($reader, $user, '', $field, null, ['route'=>$route, 'content'=>$content]);
        } finally {
            $reader->desconectarBD();
        }
    }

    public static function assets(): string
    {
        $html = '';
        foreach (['/assets/css/general.min.css', '/css/intra-dev-access.css', '/css/intra-environments.css'] as $path) {
            $version = substr((string) hash_file('sha256', dirname(__DIR__) . '/public' . $path), 0, 12);
            $html .= '<link rel="stylesheet" href="' . $path . '?v=' . $version . '">';
        }
        $version = substr((string) hash_file('sha256', dirname(__DIR__) . '/public/js/intra-dev-shell.js'), 0, 12);
        return $html . '<script defer src="/js/intra-dev-shell.js?v=' . $version . '"></script>';
    }
}
