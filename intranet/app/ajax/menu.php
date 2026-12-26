<?php
declare(strict_types=1);
/** Authenticated, read-only legacy-menu adapter for the DEV public tree. */
header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: private, no-store, max-age=0');
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');
$intranetRoot = dirname(__DIR__, 2);
$deny = static function (int $status): never {
    http_response_code($status);
    echo $status === 401 ? 'Sessió no autoritzada' : 'Menú no disponible';
    exit;
};
$esc = static fn (mixed $value): string => htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
    header('Allow: GET');
    $deny(405);
}
if (!in_array($_SERVER['HTTP_HOST'] ?? '', ['intranet-dev.prisma.cat', 'intranet-dev.prisma.cat:443'], true)
    || parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH) !== '/ajax/menu.php') $deny(404);
if (($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') !== 'XMLHttpRequest') $deny(403);
$origin = (string) ($_SERVER['HTTP_ORIGIN'] ?? '');
$referer = (string) ($_SERVER['HTTP_REFERER'] ?? '');
if (($origin !== '' && $origin !== 'https://intranet-dev.prisma.cat')
    || ($referer !== '' && preg_match('~^https://intranet-dev\.prisma\.cat/[^#]*$~D', $referer) !== 1)) $deny(403);
$action = $_GET['action'] ?? null;
if (!is_string($action) || !in_array($action, ['shell','user','nav','state','roles_edit','roles_user'], true)) $deny(404);
$discountRoutes = ['/alumnes/validar-descomptes/', '/alumnes/validar-descomptes-alternatiu/', '/dades/historic/validacio-descomptes/'];

try {
    require_once $intranetRoot . '/app/IntranetRuntimeEnvironment.php';
    require_once $intranetRoot . '/app/IntranetNavigationRoutes.php';
    require_once $intranetRoot . '/app/IntranetAccessManagerRoute.php';
    require_once $intranetRoot . '/app/IntranetAccessManagerPolicy.php';
    IntranetRuntimeEnvironment::load();
    require $intranetRoot . '/app/inc/comprovarSessio.php';
    if (!($configOk ?? false)) $deny(401);
    $raw = $_SESSION['usuari'] ?? null;
    if (!is_string($raw) || strlen($raw) > 65536) $deny(401);
    $user = @unserialize($raw, ['allowed_classes' => [Usuari::class, Text::class], 'max_depth' => 64]);
    if (!($user instanceof Usuari) || !($user->getUsuari() instanceof Text)) $deny(401);
    $username = trim((string) $user->getUsuari()->get());
    if ($username === '' || strlen($username) > 120) $deny(401);
    $roles = [];
    $discountRoles = [];
    foreach (($user->getRols() ?: []) as $role) {
        $r = (string) $role;
        if (preg_match('/^(0|[1-9][0-9]{0,9})$/D', $r) === 1
            && (float) $r <= 2147483647) {
            $discountRoles[$r] = $r;
            if (!in_array($r, ['10','11','12','72'], true)) $roles[$r] = $r;
        }
    }
    $roles = array_values($roles);
    if ($action === 'shell') {
        echo '<div class="sidebar-background position-absolute h-100 w-100"></div>'
            . '<div class="sidebar-wrapper position-relative pb-5 ps ps--active-y">'
            . '<div class="user pb-3 mt-2 mb-4 position-relative d-flex flex-column"></div>'
            . '<ul class="nav"></ul></div>';
        return;
    }
    if ($action === 'state') {
        echo (string) $user->getMenuExt() === '1' ? '1' : '0';
        return;
    }
    if ($action === 'roles_user') {
        // A UI hint only. Business permissions are checked at each controller.
        echo implode('|', in_array($_GET['url'] ?? null, $discountRoutes, true) ? $discountRoles : $roles);
        return;
    }
    $db = new ConnexioIntranet();
    $db->connectarBD();
    try {
        if ($action === 'user') {
            $stmt = $db->prepare('SELECT NOM, COGNOMS FROM usuaris WHERE USUARI = ? LIMIT 2');
            $stmt->bind_param('s', $username);
            $stmt->execute();
            $stmt->store_result();
            if ($stmt->num_rows !== 1) throw new RuntimeException('AMBIGUOUS_USER', 503);
            $stmt->bind_result($first, $last);
            $stmt->fetch();
            $db->closeStmt();
            $name = trim((string) $first . ' ' . (string) $last) ?: $username;
            echo '<div class="d-flex align-items-center mx-2">'
                . '<span class="photo rounded-circle pointer" aria-hidden="true">' . $esc(mb_substr($name, 0, 1)) . '</span>'
                . '<div class="user-info" style="flex:1 0 auto"><a class="nav-link" href="/perfil/mostra-perfil/">'
                . '<p>' . $esc($name) . '</p></a></div>';
            if (is_string($_SESSION['dev_csrf'] ?? null) && $_SESSION['dev_csrf'] !== '') {
                echo '<form method="post" action="/"><input type="hidden" name="action" value="logout">'
                    . '<input type="hidden" name="csrf" value="' . $esc($_SESSION['dev_csrf']) . '">'
                    . '<button type="submit" class="logout" title="Tancar sessió"><i class="material-icons" aria-hidden="true">logout</i>'
                    . '<span class="visually-hidden">Tancar sessió</span></button></form>';
            }
            echo '</div>';
            return;
        }
        if ($action === 'roles_edit') {
            $path = $_GET['url'] ?? null;
            if (!is_string($path) || strlen($path) > 200 || !str_starts_with($path, '/') || str_starts_with($path, '//') || str_contains($path, '..'))
                throw new RuntimeException('INVALID_ROUTE', 422);
            // Both presentations share the one existing apartats permission record.
            $route = $path === '/alumnes/validar-descomptes-alternatiu/'
                ? '/alumnes/validar-descomptes/' : $path;
            if (in_array($route, $discountRoutes, true)) {
                require_once $intranetRoot . '/app/IntranetDiscountSectionAccess.php';
                IntranetDiscountSectionAccess::authorizeRoute($user, 'READ', $route);
                $roles = array_values($discountRoles);
                if ($route === '/dades/historic/validacio-descomptes/') return;
            }
            $stmt = $db->prepare('SELECT ROLS_VISUALITZAR, ROLS_EDITAR FROM apartats WHERE URL = ? LIMIT 2');
            $stmt->bind_param('s', $route);
            $stmt->execute();
            $stmt->store_result();
            if ($stmt->num_rows !== 1) throw new RuntimeException('POLICY_MISSING', 403);
            $stmt->bind_result($viewRoles, $editRoles);
            $stmt->fetch();
            $db->closeStmt();
            if (!in_array($route, $discountRoutes, true)
                && !$user->tePermisVisualitzacio((string) $viewRoles)) throw new RuntimeException('ACCESS_DENIED', 403);
            echo implode('|', array_values(array_intersect(explode('|', (string) $editRoles), $roles)));
            return;
        }
        // Use the same owner + actual SUPERADMIN catalog check as IntranetDevHome.
        // This is navigation only, not a role grant or an EDIT hint.
        $showProtectedMenu = false;
        $navRoles = $roles;
        if (IntranetAccessManagerPolicy::isOwner($username)) {
            $stmt = $db->prepare('SELECT ID FROM rols WHERE UPPER(ROL)=? LIMIT 2');
            $roleName = IntranetAccessManagerPolicy::ROLE;
            $stmt->bind_param('s', $roleName);
            $stmt->execute(); $stmt->store_result();
            $stmt->bind_result($adminId);
            if ($stmt->num_rows === 1 && $stmt->fetch()
                && IntranetAccessManagerPolicy::allowed($username, (array)$user->getRols(), (int)$adminId)) {
                $showProtectedMenu = true;
                $navRoles[] = (string)$adminId;
            }
            $db->closeStmt();
        }
        $stmt = $db->prepare('SELECT ID, ICONA, NOM, NIVELL, URL, ID_NIVELL_PARE, ROLS_VISUALITZAR '
            . 'FROM apartats ORDER BY ORDRE, ID LIMIT 501');
        $stmt->execute();
        $stmt->bind_result($id, $icon, $name, $level, $url, $parent, $visibility);
        $items = [];
        $catalog = [];
        while ($stmt->fetch()) {
            if (count($catalog) >= 500) throw new RuntimeException('MENU_TOO_LARGE', 503);
            $entry = ['id'=>(int) $id,'parent'=>(int) $parent,'icon'=>(string) $icon,
                'name'=>(string) $name,'url'=>(string) $url];
            // The alternative is derived below from the canonical visible leaf.
            // A separate database row must never become an alternate permission source.
            if ((string)$url === '/alumnes/validar-descomptes-alternatiu/') continue;
            $catalog[(int) $id] = $entry;
            if (IntranetAccessManagerRoute::isProtected((string)$url) && !$showProtectedMenu) continue;
            $visibleRoles = in_array((string) $url, $discountRoutes, true) ? $discountRoles : $navRoles;
            if (array_intersect(array_map('trim', explode('|', (string) $visibility)), $visibleRoles) === []) continue;
            if ((string)$url === '/notificacions/'
                && !filter_var(getenv('INTRA_NOTIFICACIONS_ENABLED') ?: '0', FILTER_VALIDATE_BOOLEAN)) continue;
            $items[(int) $id] = $entry;
        }
        $db->closeStmt();
        if (array_filter($items, static fn(array $entry): bool => $entry['url'] === '/dades/historic/validacio-descomptes/')) {
            $dades = array_values(array_filter($catalog, static fn(array $entry): bool => $entry['url'] === '/dades/'));
            $historic = array_values(array_filter($catalog, static fn(array $entry): bool => $entry['url'] === '/dades/historic/'));
            if (count($dades) === 1 && count($historic) === 1 && $historic[0]['parent'] === $dades[0]['id']) {
                // Only grouping labels are added. Their pages keep their own ACL.
                foreach ([$dades[0], $historic[0]] as $group) {
                    if (!isset($items[$group['id']])) {
                        $group['structural_only'] = true;
                        $items[$group['id']] = $group;
                    }
                }
            }
        }
        $visibleParents = [];
        foreach ($items as $entry) $visibleParents[$entry['id']] = $entry['parent'];
        foreach ($items as &$entry) {
            if (($entry['url'] === '/alumnes/validar-descomptes/'
                || IntranetNavigationRoutes::isKnown($entry['url']))
                && !IntranetNavigationRoutes::reachesRoot($entry['parent'], $visibleParents, 4)) {
                $entry['parent'] = 0;
            }
        }
        unset($entry);
        $href = static function (string $route) use ($intranetRoot): ?string {
            if (in_array($route, ['/gestio/devolucions/', '/facturacio/gestio-devolucions/'], true)) {
                return IntranetNavigationRoutes::href($route, $intranetRoot);
            }
            $known = [
                '/home/' => '/',
                '/notificacions/' => '/notificacions/',
                '/perfil/mostra-perfil/' => '/perfil/mostra-perfil/',
                '/alumnes/validar-descomptes/' => '/alumnes/validar-descomptes/',
                '/dades/historic/validacio-descomptes/' => '/dades/historic/validacio-descomptes/',
            ];
            if ($route === '/alumnes/genera-factura-abans-pagar/' || $route === '/alumnes-genera-factura-abans-pagar.php') {
                require_once $intranetRoot . '/app/SifInvoiceBeforePaymentAccess.php';
                return SifInvoiceBeforePaymentAccess::devEnabled() ? '/alumnes/genera-factura-abans-pagar/' : null;
            }
            if (isset($known[$route])) return $known[$route];
            return IntranetNavigationRoutes::href($route, $intranetRoot);
        };
        $selected = $_GET['url'] ?? '';
        $selected = is_string($selected) && strlen($selected) <= 200
            && str_starts_with($selected, '/') && !str_starts_with($selected, '//') && !str_contains($selected, '..')
            ? $selected : '';
        $toggle = ($_GET['variant'] ?? '') === 'v5' ? 'data-bs-toggle' : 'data-toggle';
        $count = 0;
        $render = static function (int $parent, array $ancestors = []) use (&$render, $items, $href, $esc, $selected, $toggle, &$count): string {
            if (count($ancestors) >= 5 || in_array($parent, $ancestors, true)) return '';
            $ancestors[] = $parent;
            $out = '';
            foreach ($items as $entry) {
                if ($entry['parent'] !== $parent || $entry['id'] === $parent) continue;
                $children = $render($entry['id'], $ancestors);
                preg_match('~>([a-z_]{2,40})<~i', $entry['icon'], $m);
                // A validation action is not a folder; preserve other DB icons.
                $iconName = $entry['url'] === '/alumnes/validar-descomptes/'
                    ? 'fact_check' : ($entry['url'] === '/dades/historic/validacio-descomptes/' ? 'history' : ($m[1] ?? 'folder'));
                $glyph = '<i class="material-icons" aria-hidden="true">' . $esc($iconName) . '</i>';
                $active = $selected === $entry['url'] ? ' active' : '';
                $n = $count++;
                $out .= '<li class="nav-item' . $active . '" data-nitem="' . $n . '">';
                if ($children !== '') {
                    if (empty($entry['structural_only']) && IntranetNavigationRoutes::isKnown($entry['url'])) {
                        $ownPage = $href($entry['url']);
                        if ($ownPage !== null) {
                            $children = '<li class="nav-item"><a class="nav-link" href="' . $esc($ownPage)
                                . '"><span class="sidebar-normal">Obrir apartat</span></a></li>' . $children;
                        }
                    }
                    $id = 'item' . $entry['id'];
                    $out .= '<a class="nav-link collapsed" ' . $toggle . '="collapse" href="#' . $id
                        . '" aria-expanded="false">' . $glyph . '<p>' . $esc($entry['name']) . '</p><b class="caret"></b></a>'
                        . '<div class="collapse" id="' . $id . '"><ul class="nav">' . $children . '</ul></div>';
                } else {
                    $link = $href($entry['url']);
                    if ($link !== null) $out .= '<a class="nav-link" href="' . $esc($link) . '">' . $glyph
                        . '<span class="sidebar-normal">' . $esc($entry['name']) . '</span></a>';
                    else $out .= '<span class="nav-link pending-route" aria-disabled="true" title="'
                        . $esc(in_array($entry['url'], ['/gestio/devolucions/', '/facturacio/gestio-devolucions/'], true) ? 'Gestió de devolucions: accés no habilitat o fitxers no disponibles' : 'Pantalla pendent a DEV') . '">'
                        . $glyph . '<span class="sidebar-normal">' . $esc($entry['name']) . '</span></span>';
                }
                $out .= '</li>';
            }
            return $out;
        };
        echo $render(0);
    } finally {
        $db->desconectarBD();
    }
} catch (Throwable $error) {
    error_log('INTRA_DEV_MENU_UNAVAILABLE: ' . get_class($error));
    $status = (int) $error->getCode();
    $deny(in_array($status, [401,403,405,422,503], true) ? $status : 503);
}

