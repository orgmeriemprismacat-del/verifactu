<?php
declare(strict_types=1);
require_once __DIR__ . '/LegacyMenuRoleVisibility.php';
require_once __DIR__ . '/IntranetNavigationRoutes.php';
require_once __DIR__ . '/PendingRefundRoute.php';
require_once __DIR__ . '/LegacyInvoiceReadAuthorization.php';
require_once __DIR__ . '/IntranetHomeTopic.php';
require_once __DIR__ . '/IntranetProfileImages.php';
require_once __DIR__ . '/IntranetAccessManagerPolicy.php';
require_once __DIR__ . '/IntranetAccessManagerRoute.php';

/** Original INTRA shell and migrated home/calendar data. No business writers. */
final class IntranetDevHome
{
    private const BASE_PATH = '/';
    // Only navigation is clean; the SIF/INTRA ACL key remains the existing apartats.URL.
    private const PAYMENT_LINK_ADMIN_PATH = '/facturacio/gestio-pagaments/anullar-enllac-pagament/';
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

    private static function icon(string $html, string $route): string
    {
        // Safe display fallback until intra_dev.apartats.ICONA is reconciled.
        if (rtrim($route, '/') === '/alumnes/validar-descomptes') {
            return '<i class="material-icons" aria-hidden="true">fact_check</i>';
        }
        if (rtrim($route, '/') === '/dades/historic/validacio-descomptes') {
            return '<i class="material-icons" aria-hidden="true">history</i>';
        }
        preg_match('/class=[\'\"][^\'\"]*material-icons[^\'\"]*[\'\"][^>]*>\s*([a-z0-9_]+)\s*</i', $html, $match);
        return '<i class="material-icons" aria-hidden="true">' . self::e($match[1] ?? 'folder') . '</i>';
    }

    private static function link(array $a): ?string
    {
        if (in_array($a['URL'], ['/gestio/devolucions/', '/facturacio/gestio-devolucions/'], true)) {
            return IntranetNavigationRoutes::href((string)$a['URL'], dirname(__DIR__));
        }
        if ($a['URL'] === '/alumnes/genera-factura-abans-pagar/') {
            require_once __DIR__ . '/SifInvoiceBeforePaymentAccess.php';
            return SifInvoiceBeforePaymentAccess::devEnabled() ? $a['URL'] : null;
        }
        if ($a['URL'] === '/home/') return self::BASE_PATH;
        if (IntranetAccessManagerRoute::isProtected((string)$a['URL'])) return IntranetAccessManagerRoute::CANONICAL;
        if ($a['URL'] === '/perfil/mostra-perfil/') return '/perfil/mostra-perfil/';
        if ($a['URL'] === '/facturacio/reclamacio-final/') return getenv('SIF_CLAIM_PAYMENT_UI_ENABLED')==='1' ? '/facturacio/reclamacio-final/' : null;
        if ($a['URL'] === '/facturacio/morosos/') return '/facturacio/morosos/';
        if ($a['URL'] === '/facturacio-sif-bloquejar-enllac.php') {
            $file = dirname(__DIR__) . '/public/facturacio-sif-bloquejar-enllac.php';
            return is_file($file) && !is_link($file) ? self::PAYMENT_LINK_ADMIN_PATH : null;
        }
        if ($a['URL'] === '/facturacio/factures/crear-factura-manual/') {
            $file = dirname(__DIR__) . '/public/facturacio-crear-factura-manual.php';
            return is_file($file) && !is_link($file) ? $a['URL'] : null;
        }
        if ($a['URL'] === '/notificacions/') {
            // The name and visibility come from apartats; the request is dispatched
            // by the same index/IntranetDevHome route as the other clean URLs.
            return filter_var(getenv('INTRA_NOTIFICACIONS_ENABLED') ?: '0', FILTER_VALIDATE_BOOLEAN)
                ? '/notificacions/' : null;
        }
        // Existing apartats.URL; the endpoint still rechecks session and business roles.
        if ($a['URL'] === '/curs/mostrar-curs/') return '/curs/mostrar-curs/';
        if ($a['URL'] === '/cursos/previ-inici-cursos/estat-cursos/') return '/cursos/previ-inici-cursos/estat-cursos/';
        if ($a['URL'] === '/cursos/previ-inici-cursos/duplicats/') return '/cursos/previ-inici-cursos/duplicats/';
        if ($a['URL'] === '/alumnes/validar-descomptes/') return '/alumnes/validar-descomptes/';
        if ($a['URL'] === '/dades/historic/validacio-descomptes/') return '/dades/historic/validacio-descomptes/';
        if ($a['URL'] === '/dades/nombre-alumnes/') return '/dades/nombre-alumnes/';
        if ($a['URL'] === '/cursos/fi-cursos/curs-superat-no-superat/') return '/cursos/fi-cursos/curs-superat-no-superat/';
        if ($a['URL'] === '/cursos/ultimes-tasques/fer-informes-educacio/') return '/cursos/ultimes-tasques/fer-informes-educacio/';
        if (isset(self::CALENDARS[$a['URL']])) return self::BASE_PATH . '?apartat=' . (int) $a['ID'];
        return IntranetNavigationRoutes::href((string)$a['URL'], dirname(__DIR__));
    }

    /**
     * La fitxa de perfil es consulta des de la foto o el nom de l'usuari.
     * Encara que consti a apartats i SUPERADMIN tingui visibilitat general,
     * no forma part de la navegació lateral.
     */
    private static function isSidebarSection(array $section): bool
    {
        return rtrim((string)($section['URL'] ?? ''), '/') !== '/perfil/mostra-perfil';
    }

    private static function tree(array $sections, int $parent = 0, int $depth = 0, ?string $activeRoute = null): string
    {
        if ($depth > 8) return '';
        $html = '';
        foreach ($sections as $a) {
            if (!self::isSidebarSection($a)
                || (int) $a['ID_NIVELL_PARE'] !== $parent
                || (int) $a['ID'] === $parent) continue;
            $children = self::tree($sections, (int) $a['ID'], $depth + 1, $activeRoute);
            $label = self::icon((string) $a['ICONA'], (string) $a['URL']) . '<span class="sidebar-normal">' . self::e($a['NOM']) . '</span>';
            if ($children !== '') {
                // Developer may itself be the legacy calendar route. Once the
                // new submenu is attached, preserve that existing action as
                // a child instead of silently turning a calendar link into a
                // dropdown-only label.
                if (strtolower(trim((string)$a['NOM'])) === 'developer'
                    && isset(self::CALENDARS[(string)$a['URL']])) {
                    $developerCalendar = self::link($a);
                    if ($developerCalendar !== null) {
                        $children = '<li class="nav-item"><a class="nav-link" href="'
                            . self::e($developerCalendar)
                            . '"><i class="material-icons" aria-hidden="true">event</i>'
                            . '<span class="sidebar-normal">Calendari</span></a></li>' . $children;
                    }
                }
                if (empty($a['structural_only']) && IntranetNavigationRoutes::isKnown((string)$a['URL'])) {
                    $ownPage = self::link($a);
                    if ($ownPage !== null) {
                        $children = '<li class="nav-item"><a class="nav-link" href="' . self::e($ownPage) . '"'
                            . ($activeRoute === (string)$a['URL'] ? ' aria-current="page"' : '') . '>'
                            . '<span class="sidebar-normal">Obrir apartat</span></a></li>' . $children;
                    }
                }
                $expanded = $activeRoute !== null && str_contains($children, 'aria-current="page"');
                $html .= '<li class="nav-item"><details class="nav-group"' . ($expanded ? ' open' : '') . '><summary class="nav-link">' . $label . '<span class="caret"></span></summary><ul class="nav">' . $children . '</ul></details></li>';
            } else {
                $href = self::link($a);
                $current = $activeRoute !== null && (string) $a['URL'] === $activeRoute;
                $html .= '<li class="nav-item">' . ($href !== null ? '<a class="nav-link" href="' . self::e($href) . '"' . ($current ? ' aria-current="page"' : '') . '>' . $label . '</a>'
                    : '<span class="nav-link pending-route" aria-disabled="true" title="' . self::e(in_array($a['URL'], ['/gestio/devolucions/', '/facturacio/gestio-devolucions/'], true) ? 'Gestió de devolucions: accés no habilitat o fitxers no disponibles' : 'Pantalla pendent de desplegar a DEV') . '">' . $label . '</span>') . '</li>';
            }
        }
        return $html;
    }

    private static function avatar(mixed $reference, string $name, bool $large = false): string
    {
        $class = 'profile-avatar' . ($large ? ' profile-avatar-large' : '');
        $filename = IntranetProfileImages::approvedFilename($reference);
        if ($filename !== null && IntranetProfileImages::available($filename)) {
            return '<img class="' . $class . '" src="/foto-perfil.php?file=' . rawurlencode($filename)
                . '" alt="' . self::e('Fotografia de ' . $name) . '" width="'
                . ($large ? '210' : '46') . '" height="' . ($large ? '210' : '46') . '">';
        }
        return '<span class="' . $class . '" role="img" aria-label="Sense fotografia">'
            . self::e(mb_substr($name, 0, 1)) . '</span>';
    }

    private static function profile(array $profile, string $rolesHtml): string
    {
        $name = trim((string) $profile['NOM'] . ' ' . (string) ($profile['COGNOMS'] ?? ''));
        $roles = $rolesHtml !== '' ? $rolesHtml : '<span class="prisma-profile-empty">Sense rols assignats</span>';
        return '<section class="card card-blau prisma-profile-card" aria-labelledby="profile-title">'
            . '<div class="card-header"><h1 id="profile-title">DADES DEL PERFIL</h1></div><div class="card-body">'
            . '<div class="prisma-profile-photo">' . self::avatar($profile['IMG_PERFIL'], $name, true)
            . '<button type="button" class="change-pass" disabled aria-disabled="true" '
            . 'title="Pendent d’habilitar el canvi de contrasenya segur">CANVI DE CONTRASENYA <span aria-hidden="true">🔑</span></button>'
            . '</div><div class="prisma-profile-fields"><h2>DADES DE L&#039;USUARI</h2><dl>'
            . '<div><dt>NOM</dt><dd>' . self::e($profile['NOM']) . '</dd></div>'
            . '<div><dt>COGNOMS</dt><dd>' . self::e($profile['COGNOMS'] ?? '') . '</dd></div>'
            . '<div><dt>DEPARTAMENT</dt><dd>' . self::e($profile['DEPARTAMENT'] ?? '') . '</dd></div>'
            . '</dl><h2>ROLS</h2><div class="prisma-profile-roles">' . $roles . '</div></div>'
            . '</div></section>';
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

    public static function render(ConnexioIntranet $db, object $user, string $rolesHtml, string $csrf, ?string $accessManagerContent = null, ?array $authorizedPage = null): string
    {
        $username = (string) $user->getUsuari()->get();
        $profile = self::rows($db, 'SELECT NOM,COGNOMS,DEPARTAMENT,IMG_PERFIL FROM usuaris WHERE USUARI=?', 's', [$username]);
        if (count($profile) !== 1) throw new RuntimeException('DEV_ACCESS_HOME_PROFILE_NOT_UNIQUE');
        $profile = $profile[0];
        [$where, $params] = LegacyMenuRoleVisibility::apartatPredicate($user->getRols());
        // Keep the legacy role exclusions for other users. For either approved
        // owner, add the actual catalog ID of SUPERADMIN, even if it is one of
        // the legacy excluded IDs, without creating a global wildcard role.
        $showProtectedMenu = false;
        if (IntranetAccessManagerPolicy::isOwner($username)) {
            $adminRole = self::rows($db, 'SELECT ID FROM rols WHERE UPPER(ROL)=?', 's', ['SUPERADMIN']);
            // Match the private page's policy for strict IDs stored as string or int.
            if (count($adminRole) === 1 && IntranetAccessManagerPolicy::allowed(
                $username, (array)$user->getRols(), (int)$adminRole[0]['ID']
            )) {
                $where = '(' . $where
                    . " OR LOCATE(CONCAT('|',?, '|'), CONCAT('|', COALESCE(apartats.ROLS_VISUALITZAR,''), '|')) > 0)";
                $params[] = (string)$adminRole[0]['ID'];
                $showProtectedMenu = true;
            }
        }
        $sections = self::rows($db, 'SELECT ID,ICONA,NOM,NIVELL,URL,ID_NIVELL_PARE FROM apartats WHERE ' . $where . ' ORDER BY NIVELL,ORDRE,ID', str_repeat('s', count($params)), $params);
        $notificationsEnabled = filter_var(
            getenv('INTRA_NOTIFICACIONS_ENABLED') ?: '0', FILTER_VALIDATE_BOOLEAN
        );
        $sections = array_values(array_filter($sections,
            static fn(array $section): bool =>
                (!IntranetAccessManagerRoute::isProtected((string)$section['URL']) || $showProtectedMenu)
                && (string)$section['URL'] !== '/alumnes/validar-descomptes-alternatiu/'
                && ((string)$section['URL'] !== '/notificacions/' || $notificationsEnabled)));
        // The authorized history leaf keeps its exact Dades/Històric location.
        // Ancestors added here are group labels only, never page permissions.
        if (array_filter($sections, static fn(array $s): bool => $s['URL'] === '/dades/historic/validacio-descomptes/')) {
            $historyGroups = self::rows($db,
                'SELECT ID,ICONA,NOM,NIVELL,URL,ID_NIVELL_PARE FROM apartats WHERE URL IN (?,?) ORDER BY NIVELL,ORDRE,ID',
                'ss', ['/dades/', '/dades/historic/']);
            $byRoute = [];
            foreach ($historyGroups as $group) $byRoute[$group['URL']][] = $group;
            if (count($byRoute['/dades/'] ?? []) === 1 && count($byRoute['/dades/historic/'] ?? []) === 1
                && (int) $byRoute['/dades/historic/'][0]['ID_NIVELL_PARE'] === (int) $byRoute['/dades/'][0]['ID']) {
                $currentIds = array_map('intval', array_column($sections, 'ID'));
                foreach ($historyGroups as $group) {
                    if (!in_array((int) $group['ID'], $currentIds, true)) {
                        $group['structural_only'] = true;
                        $sections[] = $group;
                    }
                }
            }
        }
        // A visible leaf may need its Dades grouping label, never its permissions.
        if (array_filter($sections, static fn(array $s): bool => $s['URL'] === '/dades/nombre-alumnes/')) {
            $groups = self::rows($db, 'SELECT ID,ICONA,NOM,NIVELL,URL,ID_NIVELL_PARE FROM apartats WHERE URL=?', 's', ['/dades/']);
            if (count($groups) === 1 && !in_array((int)$groups[0]['ID'], array_map('intval', array_column($sections, 'ID')), true)
                && array_filter($sections, static fn(array $s): bool => $s['URL'] === '/dades/nombre-alumnes/' && (int)$s['ID_NIVELL_PARE'] === (int)$groups[0]['ID'])) {
                $groups[0]['structural_only'] = true;
                $sections[] = $groups[0];
            }
        }
        $visibleParents = [];
        foreach ($sections as $section) $visibleParents[(int)$section['ID']] = (int)$section['ID_NIVELL_PARE'];
        foreach ($sections as &$section) {
            // An authorized child must remain reachable even if its grouping
            // label has no permission. This grants no access to that parent.
            if (($section['URL'] === '/alumnes/validar-descomptes/'
                    || IntranetNavigationRoutes::isKnown((string)$section['URL']))
                && !IntranetNavigationRoutes::reachesRoot((int)$section['ID_NIVELL_PARE'], $visibleParents, 8)) {
                $section['ID_NIVELL_PARE'] = 0;
            }
        }
        unset($section);
        $byId = [];$home = null;
        foreach ($sections as $s) { $byId[(int) $s['ID']] = $s;if ($s['URL'] === '/home/') $home = $s; }
        $name = trim($profile['NOM'] . ' ' . ($profile['COGNOMS'] ?? ''));$title = 'Perfil';
        $body = '';$view = $_GET['vista'] ?? 'home';$selected = $_GET['apartat'] ?? null;
        if (!is_string($view) || !in_array($view, ['home','perfil','notificacions'], true)) throw new RuntimeException('DEV_ACCESS_HOME_REQUEST_INVALID', 400);
        if ($accessManagerContent !== null) {
            // A private, already-authorized page can share the exact sidebar,
            // top bar and profile shortcut. This override must never authorize
            // the page on its own or grant privileges from a URL parameter.
            $protected = array_values(array_filter($sections,
                static fn(array $section): bool =>
                    IntranetAccessManagerRoute::isProtected((string)$section['URL'])));
            if (!$showProtectedMenu || count($protected) !== 1) {
                throw new RuntimeException('DEV_ACCESS_MANAGER_SHELL_FORBIDDEN', 403);
            }
            $title = 'Gestionar accessos';
            $body = $accessManagerContent;
        } elseif ($authorizedPage !== null) {
            // Only a server-authorized private controller may provide this
            // content. The route must also be an actual visible apartats row.
            $route = $authorizedPage['route'] ?? null;
            $content = $authorizedPage['content'] ?? null;
            $pageTitles = [
                '/alumnes/genera-entitat/' => 'Genera/edita entitats',
                '/comunicats/a-punt-comencar/' => 'Comunicat · A punt de començar',
                '/comunicats/ia/' => 'Comunicat · IA',
                '/comunicats/tancament-curs/' => 'Comunicat · Tancament de curs',
                '/comunicats/obertura-aules/' => 'Comunicat · Presentació Secretaria',
                '/comunicats/certificat/' => 'Comunicat · Certificat',
                '/comunicats/aules-obertes/' => 'Comunicat · Aules obertes',
                '/comunicats/servei-atencio/' => 'Comunicat · Servei d\'atenció',
                '/cursos/fi-cursos/correu-comunicat-certificat/' => 'Certificats',
                '/cursos/fi-cursos/canviar-forums-debat-simple/' => 'Canviar forums debat simple',
                '/cursos/cursos-oberts/' => 'Cursos oberts',
                '/cursos/inici-cursos/foto-perfil/' => 'Foto perfil',
                '/cursos/fi-cursos/curs-superat-no-superat-curs-aula/' => 'Curs superat no superat curs aula',
                '/cursos/fi-cursos/pujar-gtaf/' => 'Pujar gtaf',
                '/cursos/fi-cursos/pujar-aules-obertes/' => 'Pujar aules obertes',
                '/cursos/afegir-edicions/' => 'Afegir / modificar edicions',
                '/cursos/inici-cursos/comprovar-correus-diferents/' => 'Comprovar correus diferents',
                '/cursos/inici-cursos/generar-fitxer-pujada-alumnes/' => 'Generar fitxer pujada alumnes',
                '/cursos/ultimes-tasques/fer-informes-fiss/' => 'Fer informes FISS',
                '/cursos/cursos-nous/' => 'Cursos nous',
                '/cursos/ultimes-tasques/curs-superat/' => 'Curs superat',
                '/cursos/previ-inici-cursos/avisar-inici-cursos-pendents/' => 'Avís cursos pendents',
                '/cursos/ultimes-tasques/bloquejar-cursos/' => 'Bloquejar cursos',
                '/cursos/previ-inici-cursos/avisar-inici-cursos-pendents-tots/' => 'Avís cursos pendents (tots)',
                '/tutors/confirmacio-tutoritzacio/' => 'Confirmació de tutorització',
                '/tutors/proposta-tutoritzacio/' => 'Proposta de tutorització',
                '/regals-gestio.php' => 'Gestió de targetes regal',
                '/cursos/ultimes-tasques/fer-informes-educacio/' => 'Fer informes Educació',
                '/cursos/fi-cursos/curs-superat-no-superat/' => 'Curs superat / no superat',
                PendingRefundRoute::FACTURACIO => 'Gestió de devolucions',
                '/facturacio/reclamacio-final/' => 'Reclamació final de pagament',
                '/facturacio/morosos/' => 'Control de morosos',
                '/facturacio/analitzador-tpv/' => 'Analitzador TPV',
                '/facturacio-sif-bloquejar-enllac.php' => 'Anul·lar enllaç de pagament',
                '/curs/mostrar-curs/' => 'Consulta del curs',
                '/cursos/previ-inici-cursos/estat-cursos/' => 'Estat dels cursos',
                '/cursos/previ-inici-cursos/duplicats/' => 'Duplicats',
                '/facturacio/factures/crear-factura-manual/' => 'Crear factura manual',
                '/alumnes/genera-factura-abans-pagar/' => 'Generar factura abans de pagar',
                '/alumnes/mostrar-alumne/' => 'Consulta alumne',
                '/alumnes/validar-descomptes/' => 'Validar descomptes',
                '/alumnes/validar-descomptes-alternatiu/' => 'Validar descomptes · alternativa',
                '/dades/historic/validacio-descomptes/' => 'Històric de validació de descomptes',
                '/dades/nombre-alumnes/' => 'Nombre d’alumnes',
            ];
            $permissionRoute = $route === '/alumnes/validar-descomptes-alternatiu/'
                ? '/alumnes/validar-descomptes/' : $route;
            if ($route === PendingRefundRoute::FACTURACIO) {
                // The controller already checked FAC044 ACL and uniqueness. Match the actual
                // visible catalog row, including installations retaining the legacy URL.
                $visibleRefundRoutes = array_values(array_map(
                    static fn(array $s): string => (string) $s['URL'],
                    array_filter($sections, static fn(array $s): bool =>
                        PendingRefundRoute::matches((string) $s['URL']) && empty($s['structural_only']))
                ));
                $permissionRoute = PendingRefundRoute::unique($visibleRefundRoutes);
                $authorizedPage['route'] = $permissionRoute;
            }
            if (!is_string($route) || !isset($pageTitles[$route])
                || !is_string($content)
                || !array_filter($sections, static fn(array $s): bool => $s['URL'] === $permissionRoute && empty($s['structural_only']))) {
                throw new RuntimeException('INTRA_DEV_AUTHORIZED_PAGE_NOT_VISIBLE', 403);
            }
            $title = $pageTitles[$route];
            $body = $content;
        } elseif ($view === 'notificacions') {
            if (!$notificationsEnabled || count(array_filter($sections,
                static fn(array $section): bool => (string) $section['URL'] === '/notificacions/')) !== 1) {
                throw new RuntimeException('INTRA_NOTIFICATIONS_SECTION_FORBIDDEN', 403);
            }
            LegacyInvoiceReadAuthorization::assertCanView($user, '/notificacions/');
            require_once __DIR__ . '/pages/notificacions.php';
            $title = 'Notificacions';
            $body = IntranetNotificationsView::render();
        } elseif ($selected !== null) {
            if (!is_string($selected) || preg_match('/^[1-9][0-9]{0,9}$/D', $selected) !== 1) throw new RuntimeException('DEV_ACCESS_HOME_REQUEST_INVALID', 400);
            $s = $byId[(int) $selected] ?? null;
            if ($s === null || !empty($s['structural_only'])) throw new RuntimeException('DEV_ACCESS_HOME_FORBIDDEN', 403);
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
        } else $body = self::profile($profile, $rolesHtml);
        // The bell is a shortcut only: it never grants access independently of apartats.
        $notificationsShortcut = '';
        if ($notificationsEnabled && count(array_filter($sections,
            static fn(array $section): bool => (string)$section['URL'] === '/notificacions/')) === 1) {
            $notificationsShortcut = '<a class="intra-notifications-shortcut" href="/notificacions/"'
                . ' title="Notificacions" aria-label="Notificacions"><i class="material-icons" aria-hidden="true">notifications</i>'
                . '<span data-notificacions-badge hidden></span></a>';
        }
        $workspace = $authorizedPage !== null || $accessManagerContent !== null || $view === 'notificacions';
        $open = !$workspace && $user->getMenuExt() ? ' active' : '';
        return '<div class="contingut' . ($workspace ? ' intra-workspace' : '') . '"><aside id="dev-sidebar" class="sidebar' . $open . ' h-100 position-fixed bg-white" aria-label="Menú de la intranet"' . ($workspace ? ' inert aria-hidden="true"' : '') . '>'
            . '<div class="sidebar-background position-absolute h-100 w-100"></div><div class="sidebar-wrapper position-relative pb-5 ps">'
            . '<div class="user pb-3 mt-2 mb-4 position-relative"><a class="brand" href="/">PrisMa <small>INTRANET · DEV</small></a>'
            . '<a class="profile-link" href="/perfil/mostra-perfil/">' . self::avatar($profile['IMG_PERFIL'], $name ?: $username) . '<span class="sidebar-normal">' . self::e($name ?: $username) . '</span></a></div>'
            . '<ul class="nav">' . self::tree($sections, 0, 0,
                is_string($authorizedPage['route'] ?? null) ? $authorizedPage['route'] : null) . '</ul></div></aside>'
            . '<main class="mainpanel h-100 position-relative float-end ps"><header class="page-heading"><button id="dev-menu-toggle" type="button" class="btn-menu" aria-controls="dev-sidebar" aria-label="Obre o tanca el menú" aria-expanded="' . ($open ? 'true' : 'false') . '"><i class="material-icons" aria-hidden="true">menu</i></button>'
            . '<h1>' . self::e($title) . '</h1>' . $notificationsShortcut . '<span class="session-state">Sessió iniciada</span><a href="/perfil/mostra-perfil/" class="account-link">' . self::e($name ?: $username) . '</a>'
            . '<form method="post" action="/">' . $csrf . '<input type="hidden" name="action" value="logout"><button class="logout-button" aria-label="Tancar sessió"><i class="material-icons" aria-hidden="true">logout</i><span>Tancar sessió</span></button></form></header>'
            . '<div id="content-page" class="px-3 py-2">' . $body . '</div></main></div>';
    }
}

