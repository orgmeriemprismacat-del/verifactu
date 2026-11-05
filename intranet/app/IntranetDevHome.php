<?php
declare(strict_types=1);
require_once __DIR__ . '/LegacyMenuRoleVisibility.php';
require_once __DIR__ . '/LegacyInvoiceReadAuthorization.php';
require_once __DIR__ . '/IntranetAccessManagerPolicy.php';
require_once __DIR__ . '/IntranetHomeTopic.php';

/** Original INTRA shell and migrated home/calendar data. No business writers. */
final class IntranetDevHome
{
    private const BASE_PATH = '/';
    private const PROFILE_IMAGES = [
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
    private const CALENDARS = [
        '/calendar_meriem/' => '%%', '/devolper/calendar/' => '%10%',
        '/marqueting/calendar/' => '%01%', '/xarxes/calendar/' => '%04%', '/mailing/calendar/' => '%05%',
    ];
    private static function e(mixed $value): string { return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }

    private static function rows(ConnexioIntranet $db, string $sql, string $types = '', array $params = []): array
    {
        try {
            $q = $db->prepare($sql);if ($types !== '') $q->bind_param($types, ...$params);
            $q->execute();$q->store_result();$meta = $q->result_metadata();
            if ($meta === false) throw new RuntimeException('DEV_ACCESS_HOME_READ_FAILED');
            $names = array_map(static fn($f) => $f->name, $meta->fetch_fields());$meta->free();
            $row = array_fill_keys($names, null);$refs = [];
            foreach ($names as $name) $refs[] = &$row[$name];
            $q->bind_result(...$refs);$out = [];
            while ($q->fetch()) { $copy = [];foreach ($names as $name) $copy[$name] = $row[$name];$out[] = $copy; }
            return $out;
        } finally { $db->closeStmt(); }
    }

    private static function icon(string $html): string
    {
        preg_match('/class=[\'\"][^\'\"]*material-icons[^\'\"]*[\'\"][^>]*>\s*([a-z0-9_]+)\s*</i', $html, $match);
        return '<i class="material-icons" aria-hidden="true">' . self::e($match[1] ?? 'folder') . '</i>';
    }

    private static function link(array $a): ?string
    {
        if ($a['URL'] === '/home/') return self::BASE_PATH;
        if ($a['URL'] === '/gestionar-accessos.php') return '/gestionar-accessos.php';
        if ($a['URL'] === '/perfil/mostra-perfil/') return self::BASE_PATH . '?vista=perfil';
        if (isset(self::CALENDARS[$a['URL']])) return self::BASE_PATH . '?apartat=' . (int) $a['ID'];
        return null;
    }

    private static function tree(array $sections, int $parent = 0, int $depth = 0): string
    {
        if ($depth > 8) return '';
        $html = '';
        foreach ($sections as $a) {
            if ((int) $a['ID_NIVELL_PARE'] !== $parent || (int) $a['ID'] === $parent) continue;
            $children = self::tree($sections, (int) $a['ID'], $depth + 1);
            $label = self::icon((string) $a['ICONA']) . '<span class="sidebar-normal">' . self::e($a['NOM']) . '</span>';
            if ($children !== '') {
                $html .= '<li class="nav-item"><details class="nav-group"><summary class="nav-link">' . $label . '<span class="caret"></span></summary><ul class="nav">' . $children . '</ul></details></li>';
            } else {
                $href = self::link($a);
                $html .= '<li class="nav-item">' . ($href !== null ? '<a class="nav-link" href="' . self::e($href) . '">' . $label . '</a>'
                    : '<span class="nav-link pending-route" aria-disabled="true" title="Pantalla pendent de desplegar a DEV">' . $label . '</span>') . '</li>';
            }
        }
        return $html;
    }

    private static function avatar(mixed $reference, string $name, bool $large = false): string
    {
        $class = 'profile-avatar' . ($large ? ' profile-avatar-large' : '');
        // The migrated value is a legacy URL, never a URL to fetch remotely.
        // Only exact original paths and the reviewed local image map qualify.
        if (is_string($reference) && preg_match('~^(?:https://campus\.prisma\.cat/intranet|https://intranet\.prisma\.cat|https://intranet-dev\.prisma\.cat)?/img/perfils/([a-zA-Z0-9_-]+\.jpg)$~D', $reference, $match) === 1) {
            $local = self::PROFILE_IMAGES[$match[1]] ?? null;
            if ($local !== null && is_file(dirname(__DIR__) . '/private/media/assets/img/profiles/' . $local)
                && !is_link(dirname(__DIR__) . '/private/media/assets/img/profiles/' . $local)) {
                return '<img class="' . $class . '" src="/foto-perfil.php?file=' . rawurlencode($local)
                    . '" alt="' . self::e('Fotografia de ' . $name) . '" width="'
                    . ($large ? '100' : '46') . '" height="' . ($large ? '100' : '46') . '">';
            }
        }
        return '<span class="' . $class . '" aria-label="Sense fotografia">' . self::e(mb_substr($name, 0, 1)) . '</span>';
    }

    private static function profile(array $profile, string $rolesHtml, string $username): string
    {
        $name = trim($profile['NOM'] . ' ' . ($profile['COGNOMS'] ?? '')) ?: $username;
        return '<section class="card card-blau"><div class="card-header"><h1>El meu perfil</h1></div><div class="card-body">'
            . self::avatar($profile['IMG_PERFIL'], $name, true)
            . '<h2 class="h5">' . self::e(trim($profile['NOM'] . ' ' . ($profile['COGNOMS'] ?? ''))) . '</h2>'
            . '<p>' . self::e($profile['DEPARTAMENT']) . '</p><p>Usuari: <strong>' . self::e($username) . '</strong></p>'
            . '<h3 class="h6">Els teus rols actuals</h3><ul>' . $rolesHtml . '</ul></div></section>';
    }

    private static function calendar(ConnexioIntranet $db, object $user, array $section): string
    {
        require_once __DIR__ . '/LegacyInvoiceReadAuthorization.php';
        // funcionalitats.ROLS never grants access. The canonical runtime
        // authorizer must also permit this exact migrated apartat route.
        LegacyInvoiceReadAuthorization::assertCanView($user, $section['URL']);
        $state = $_GET['estat'] ?? 'pendents';$page = $_GET['pagina'] ?? '1';
        if (!in_array($state, ['pendents','fets'], true) || !is_string($page) || preg_match('/^[1-9][0-9]{0,5}$/D', $page) !== 1) {
            throw new RuntimeException('DEV_ACCESS_HOME_REQUEST_INVALID', 400);
        }
        $done = $state === 'fets' ? 1 : 0;$filter = self::CALENDARS[$section['URL']];
        $count = (int) self::rows($db, 'SELECT COUNT(*) AS n FROM pendents WHERE TIPUS LIKE ? AND DOIT=?', 'si', [$filter, $done])[0]['n'];
        $offset = ((int) $page - 1) * 30;$order = $done ? 'DATA_REALITZADA DESC,TIPUS,ID' : 'DATE_ESTIMATE,PRIORITAT,TIPUS,ID';
        $tasks = self::rows($db, 'SELECT ID,TIPUS,TITOL,DESCRIPCIO,PRIORITAT,MOTIU_PRIO,DATE_ESTIMATE,DATA_REALITZADA,URL FROM pendents WHERE TIPUS LIKE ? AND DOIT=? ORDER BY ' . $order . ' LIMIT ? OFFSET ?', 'siii', [$filter, $done, 30, $offset]);
        $base = self::BASE_PATH . '?apartat=' . (int) $section['ID'];
        $html = '<section class="card card-blau"><div class="card-header"><h1>' . self::e($section['NOM']) . '</h1></div><div class="card-body">'
            . '<nav class="calendar-tabs" aria-label="Estat dels elements"><a href="' . $base . '&amp;estat=pendents">Pendents</a><a href="' . $base . '&amp;estat=fets">Fets</a></nav>'
            . '<h2 class="h5">' . ($done ? 'Fets' : 'Pendents') . ' <span class="badge text-bg-light">' . $count . '</span></h2>'
            . '<p class="text-secondary">Consulta de les dades migrades. Les accions d’edició encara estan en validació.</p>';
        if ($tasks === []) $html .= '<p>No hi ha resultats.</p>';
        else {
            $html .= '<div class="table-responsive"><table class="table table-striped align-middle"><thead><tr><th>Tipus</th><th>Títol</th><th>Descripció</th><th>Prioritat</th><th>Motiu</th><th>Data estimada</th>' . ($done ? '<th>Data realitzada</th>' : '') . '<th>Referència</th></tr></thead><tbody>';
            foreach ($tasks as $task) {
                $html .= '<tr><td>' . self::e($task['TIPUS']) . '</td><td>' . self::e($task['TITOL']) . '</td><td class="task-description">' . nl2br(self::e($task['DESCRIPCIO'])) . '</td>'
                    . '<td>' . self::e($task['PRIORITAT']) . '</td><td>' . self::e($task['MOTIU_PRIO']) . '</td><td>' . self::e($task['DATE_ESTIMATE'] ?? '—') . '</td>'
                    . ($done ? '<td>' . self::e($task['DATA_REALITZADA'] ?? '—') . '</td>' : '') . '<td class="task-reference">' . self::e($task['URL']) . '</td></tr>';
            }
            $html .= '</tbody></table></div>';
        }
        $html .= '<nav class="pagination-row" aria-label="Paginació">';
        if ((int) $page > 1) $html .= '<a href="' . $base . '&amp;estat=' . $state . '&amp;pagina=' . ((int) $page - 1) . '">Anterior</a>';
        if ($offset + 30 < $count) $html .= '<a href="' . $base . '&amp;estat=' . $state . '&amp;pagina=' . ((int) $page + 1) . '">Següent</a>';
        return $html . '</nav></div></section>';
    }

    public static function render(ConnexioIntranet $db, object $user, string $rolesHtml, string $csrf): string
    {
        $username = (string) $user->getUsuari()->get();
        $profile = self::rows($db, 'SELECT NOM,COGNOMS,DEPARTAMENT,IMG_PERFIL FROM usuaris WHERE USUARI=?', 's', [$username]);
        if (count($profile) !== 1) throw new RuntimeException('DEV_ACCESS_HOME_PROFILE_NOT_UNIQUE');
        $profile = $profile[0];
        [$where, $params] = LegacyMenuRoleVisibility::apartatPredicate($user->getRols());
        // Excluded legacy IDs remain excluded for functional roles; the named
        // SUPERADMIN role is additionally permitted only for its two owners.
        $showProtectedMenu = false;
        if (IntranetAccessManagerPolicy::isOwner($username)) {
            $adminRole = self::rows($db, 'SELECT ID FROM rols WHERE UPPER(ROL)=?', 's', ['SUPERADMIN']);
            if (count($adminRole) === 1 && (int)$adminRole[0]['ID'] > 0
                && in_array((string)$adminRole[0]['ID'], $user->getRols(), true)) {
                $where = '(' . $where
                    . " OR LOCATE(CONCAT('|',?, '|'), CONCAT('|', COALESCE(apartats.ROLS_VISUALITZAR,''), '|')) > 0)";
                $params[] = (string)$adminRole[0]['ID'];
                $showProtectedMenu = true;
            }
        }
        $sections = self::rows($db, 'SELECT ID,ICONA,NOM,NIVELL,URL,ID_NIVELL_PARE FROM apartats WHERE ' . $where . ' ORDER BY NIVELL,ORDRE,ID', str_repeat('s', count($params)), $params);
        $sections = array_values(array_filter($sections,
            static fn(array $section): bool => $section['URL'] !== '/gestionar-accessos.php'
                || $showProtectedMenu));
        $byId = [];$home = null;
        foreach ($sections as $s) { $byId[(int) $s['ID']] = $s;if ($s['URL'] === '/home/') $home = $s; }
        $name = trim($profile['NOM'] . ' ' . ($profile['COGNOMS'] ?? ''));$title = 'El meu perfil';
        $body = '';$view = $_GET['vista'] ?? 'home';$selected = $_GET['apartat'] ?? null;
        if (!is_string($view) || !in_array($view, ['home','perfil'], true)) throw new RuntimeException('DEV_ACCESS_HOME_REQUEST_INVALID', 400);
        if ($selected !== null) {
            if (!is_string($selected) || preg_match('/^[1-9][0-9]{0,9}$/D', $selected) !== 1) throw new RuntimeException('DEV_ACCESS_HOME_REQUEST_INVALID', 400);
            $s = $byId[(int) $selected] ?? null;
            if ($s === null) throw new RuntimeException('DEV_ACCESS_HOME_FORBIDDEN', 403);
            if (!isset(self::CALENDARS[$s['URL']])) throw new RuntimeException('DEV_ACCESS_HOME_ROUTE_NOT_DEPLOYED', 404);
            $title = $s['NOM'];$body = self::calendar($db, $user, $s);
        } elseif ($view === 'home' && $home !== null) {
            LegacyInvoiceReadAuthorization::assertCanView($user, $home['URL']);
            $title = $home['NOM'];
            [$where, $params] = LegacyMenuRoleVisibility::predicate($user->getRols());
            array_unshift($params, (int) $home['ID']);
            $features = self::rows($db, 'SELECT ID,ID_FUNCIO,NOM_FUNCIO,DESC_FUNCIO,ID_APARTAT_FUNCIO FROM funcionalitats WHERE APARTAT=? AND (' . $where . ') ORDER BY ORDRE,ID', 'i' . str_repeat('s', count($params) - 1), $params);
            $body = '<div class="home-grid">';
            foreach ($features as $f) {
                $section = $byId[(int) $f['ID_APARTAT_FUNCIO']] ?? null;$href = $section ? self::link($section) : null;
                $topic = IntranetHomeTopic::forFunctionId((int) $f['ID_FUNCIO']);
                $body .= '<section class="card card-blau" data-home-topic="' . self::e($topic) . '" data-function-id="' . (int) $f['ID'] . '"><div class="card-header"><h2 class="h5 mb-0">' . self::e($f['NOM_FUNCIO']) . '</h2></div><div class="card-body">'
                    . '<p>' . nl2br(self::e($f['DESC_FUNCIO'])) . '</p>';
                if ($section !== null && isset(self::CALENDARS[$section['URL']])) {
                    LegacyInvoiceReadAuthorization::assertCanView($user, $section['URL']);
                    $body .= '<p>Consulta els pendents i els fets del calendari.</p>';
                }
                $body .= $href !== null ? '<a class="boto-blau px-4 py-2" href="' . self::e($href) . '">Consultar</a>'
                    : '<p class="deployment-state">Contingut pendent de desplegar a DEV.</p>';
                $body .= '</div></section>';
            }
            $body .= $features === [] ? '<p>No disposes de cap funcionalitat.</p></div>' : '</div>';
        } else $body = self::profile($profile, $rolesHtml, $username);
        $open = $user->getMenuExt() ? ' active' : '';
        return '<div class="contingut"><aside class="sidebar' . $open . ' h-100 position-fixed bg-white" aria-label="Menú de la intranet">'
            . '<div class="sidebar-background position-absolute h-100 w-100"></div><div class="sidebar-wrapper position-relative pb-5 ps">'
            . '<div class="user pb-3 mt-2 mb-4 position-relative"><a class="brand" href="/">PrisMa <small>INTRANET · DEV</small></a>'
            . '<a class="profile-link" href="/?vista=perfil">' . self::avatar($profile['IMG_PERFIL'], $name ?: $username) . '<span class="sidebar-normal">' . self::e($name ?: $username) . '</span></a></div>'
            . '<ul class="nav">' . self::tree($sections) . '</ul></div></aside>'
            . '<main class="mainpanel h-100 position-relative float-end ps"><header class="page-heading"><button id="dev-menu-toggle" class="btn-menu" aria-label="Obre o tanca el menú" aria-expanded="' . ($open ? 'true' : 'false') . '"><i class="material-icons" aria-hidden="true">menu</i></button>'
            . '<h1>' . self::e($title) . '</h1><span class="session-state">Sessió iniciada</span><a href="/?vista=perfil" class="account-link">' . self::e($name ?: $username) . '</a>'
            . '<form method="post" action="/">' . $csrf . '<input type="hidden" name="action" value="logout"><button class="logout-button" aria-label="Tancar sessió"><i class="material-icons" aria-hidden="true">logout</i><span>Tancar sessió</span></button></form></header>'
            . '<div id="content-page" class="px-3 py-2">' . $body . '</div></main></div>';
    }
}
