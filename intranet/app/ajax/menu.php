<?php
declare(strict_types=1);
/** Authenticated DEV menu adapter. Fixed legacy aliases reuse one handler. */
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
// Old filenames are fixed private aliases to this one controller. Never take
// an alias or its action from the browser's query string.
$action = isset($legacyMenuAction) ? $legacyMenuAction : ($_GET['action'] ?? null);
$endpoint = isset($legacyMenuEndpoint) ? $legacyMenuEndpoint : 'menu.php';
$aliases = ['mostrarSideBar.php', 'mostrarSideBarUser.php',
    'actualitzarDesplegableMenu.php', 'mostrarSideBarMenu.php',
    'mostrarSideBarMenu_v5.php', 'consultaMenuLateralDesplegat.php',
    'consultaRolsEdicio.php', 'consultaRolsUsuari.php'];
if (!is_string($endpoint) || ($endpoint !== 'menu.php' && !in_array($endpoint, $aliases, true))
    || !is_string($action)
    || !in_array($action, ['shell','user','nav','state','roles_edit','roles_user','save_state'], true)) {
    $deny(404);
}
$method = $action === 'save_state' ? 'POST' : 'GET';
if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== $method) {
    header('Allow: ' . $method);
    $deny(405);
}
if (!in_array($_SERVER['HTTP_HOST'] ?? '', ['intranet-dev.prisma.cat', 'intranet-dev.prisma.cat:443'], true)
    || parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH) !== '/ajax/' . $endpoint) $deny(404);
if (strtolower((string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) !== 'xmlhttprequest') $deny(403);
$origin = (string) ($_SERVER['HTTP_ORIGIN'] ?? '');
$referer = (string) ($_SERVER['HTTP_REFERER'] ?? '');
if (($origin !== '' && $origin !== 'https://intranet-dev.prisma.cat')
    || ($referer !== '' && preg_match('~^https://intranet-dev\.prisma\.cat(?:/[^#]*)?$~D', $referer) !== 1)
    || ($action === 'save_state' && $origin === '' && $referer === '')) {
    $deny(403);
}
if ($action === 'save_state' && !in_array(
    (string) ($_SERVER['HTTP_SEC_FETCH_SITE'] ?? ''), ['', 'same-origin'], true
)) $deny(403);

try {
    require $intranetRoot . '/app/inc/comprovarSessio.php';
    if (!($configOk ?? false)) $deny(401);
    $raw = $_SESSION['usuari'] ?? null;
    if (!is_string($raw) || strlen($raw) > 65536) $deny(401);
    $user = @unserialize($raw, ['allowed_classes' => [Usuari::class, Text::class], 'max_depth' => 64]);
    if (!($user instanceof Usuari) || !($user->getUsuari() instanceof Text)) $deny(401);
    $username = trim((string) $user->getUsuari()->get());
    if ($username === '' || strlen($username) > 120) $deny(401);
    $roles = [];
    foreach (($user->getRols() ?: []) as $role) {
        $r = (string) $role;
        if (preg_match('/^[1-9][0-9]{0,9}$/D', $r) === 1
            && (float) $r <= 2147483647
            && !in_array($r, ['10','11','12','72'], true)) $roles[$r] = $r;
    }
    $roles = array_values($roles);
    if ($action === 'save_state') {
        // A per-user UI preference, not a general-purpose legacy DB mutation.
        // Disabled unless explicitly approved for DEV and SQL privileges permit it.
        if (getenv('INTRA_LEGACY_MENU_WRITE_ENABLED') !== '1') $deny(503);
        $storedToken = $_SESSION['dev_csrf'] ?? null;
        $suppliedToken = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($_POST['csrf'] ?? null);
        if (!is_string($storedToken) || !is_string($suppliedToken)
            || preg_match('/^[a-f0-9]{64}$/D', $storedToken) !== 1
            || !hash_equals($storedToken, $suppliedToken)) $deny(403);
        $menuExt = $_POST['menuExt'] ?? null;
        if (!is_string($menuExt) || !in_array($menuExt, ['0', '1'], true)) $deny(422);
        require_once $intranetRoot . '/app/IntranetMenuPreferenceWriter.php';
        $credential = $user->getHashPass();
        if (!$credential instanceof Text) $deny(401);
        IntranetMenuPreferenceWriter::save($username, (string) $credential->get(), (int) $menuExt);
        $user->setMenuExt((int) $menuExt);
        $_SESSION['usuari'] = serialize($user);
        header('Content-Type: text/plain; charset=utf-8');
        echo $menuExt;
        return;
    }
    if ($action === 'shell') {
        echo '<div class="sidebar-background position-absolute h-100 w-100"></div>'
            . '<div class="sidebar-wrapper position-relative pb-5 ps ps--active-y" data-menu-csrf="'
            . $esc((string) ($_SESSION['dev_csrf'] ?? '')) . '">'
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
        echo implode('|', $roles);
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
            $route = $path;
            $stmt = $db->prepare('SELECT ROLS_VISUALITZAR, ROLS_EDITAR FROM apartats WHERE URL = ? LIMIT 2');
            $stmt->bind_param('s', $route);
            $stmt->execute();
            $stmt->store_result();
            if ($stmt->num_rows !== 1) throw new RuntimeException('POLICY_MISSING', 403);
            $stmt->bind_result($viewRoles, $editRoles);
            $stmt->fetch();
            $db->closeStmt();
            if (!$user->tePermisVisualitzacio((string) $viewRoles)) throw new RuntimeException('ACCESS_DENIED', 403);
            echo implode('|', array_values(array_intersect(explode('|', (string) $editRoles), $roles)));
            return;
        }
        $stmt = $db->prepare('SELECT ID, ICONA, NOM, NIVELL, URL, ID_NIVELL_PARE, ROLS_VISUALITZAR '
            . 'FROM apartats ORDER BY ORDRE, ID LIMIT 501');
        $stmt->execute();
        $stmt->bind_result($id, $icon, $name, $level, $url, $parent, $visibility);
        $items = [];
        while ($stmt->fetch()) {
            if (count($items) >= 500) throw new RuntimeException('MENU_TOO_LARGE', 503);
            if (array_intersect(array_map('trim', explode('|', (string) $visibility)), $roles) === []) continue;
            $items[(int) $id] = ['id'=>(int) $id,'parent'=>(int) $parent,'icon'=>(string) $icon,
                'name'=>(string) $name,'url'=>(string) $url];
        }
        $db->closeStmt();
        $href = static function (string $route) use ($intranetRoot): ?string {
            $known = [
                '/home/' => '/',
                '/perfil/mostra-perfil/' => '/perfil/mostra-perfil/',
                '/alumnes/mostrar-alumne/' => '/alumnes/mostrar-alumne/',
                '/alumnes/factura/' => '/alumnes/factura/',
                '/alumnes/pagaments/' => '/alumnes/pagaments/',
            ];
            if (isset($known[$route])) return $known[$route];
            if (preg_match('~^/[a-z0-9-]+\.php$~iD', $route) !== 1) return null;
            $file = $intranetRoot . '/public' . $route;
            return is_file($file) && !is_link($file) ? $route : null;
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
                $glyph = '<i class="material-icons" aria-hidden="true">' . $esc($m[1] ?? 'folder') . '</i>';
                $active = $selected === $entry['url'] ? ' active' : '';
                $n = $count++;
                $out .= '<li class="nav-item' . $active . '" data-nitem="' . $n . '">';
                if ($children !== '') {
                    $id = 'item' . $entry['id'];
                    $out .= '<a class="nav-link collapsed" ' . $toggle . '="collapse" href="#' . $id
                        . '" aria-expanded="false">' . $glyph . '<p>' . $esc($entry['name']) . '</p><b class="caret"></b></a>'
                        . '<div class="collapse" id="' . $id . '"><ul class="nav">' . $children . '</ul></div>';
                } else {
                    $link = $href($entry['url']);
                    if ($link !== null) $out .= '<a class="nav-link" href="' . $esc($link) . '">' . $glyph
                        . '<span class="sidebar-normal">' . $esc($entry['name']) . '</span></a>';
                    else $out .= '<span class="nav-link pending-route" aria-disabled="true" title="Pantalla pendent a DEV">'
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
