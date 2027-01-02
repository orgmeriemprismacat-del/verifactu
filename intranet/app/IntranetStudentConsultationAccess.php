<?php
declare(strict_types=1);

/**
 * Consulta/Modifica alumne in DEV: one authenticated entrypoint for the
 * original student read model. No fiscal writer or lifecycle mutator here.
 */
final class IntranetStudentConsultationAccess
{
    public const ROUTE = '/alumnes/mostrar-alumne/';
    public const CSRF_SCOPE = 'alumne_consulta';

    // The legacy alias-based updates cannot run behind the projection fence.
    // Do not silently switch writers or enable a disabled audit profile.
    public static function editorAvailable(string $scope): bool
    {
        if (getenv('SIF_ENV')!=='development') return false;
        $audited=match($scope) {
            'general','enrollment'=>getenv('INTRA_CONSULTA_INFO_EDIT_DEV')==='1',
            'payment'=>getenv('INTRA_PAYMENT_AUDIT_DEV')==='1' || getenv('INTRA_COURSE_TERMS_DEV')==='1',
            default=>null,
        };
        return $audited!==null && ($audited || getenv('SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_DEV')!=='1');
    }

    public static function requireEditor(string $scope): void
    {
        if (!self::editorAvailable($scope))
            throw new RuntimeException('Edició no disponible. Actualitza la pàgina i consulta la configuració amb administració.',403);
    }

    /** @return array{0:Usuari,1:string,2:bool} */
    public static function open(bool $write): array
    {
        require_once __DIR__.'/IntranetRuntimeEnvironment.php';
        IntranetRuntimeEnvironment::load();
        $host=self::host();
        if (!in_array($_SERVER['HTTP_HOST']??'',[$host,$host.':443'],true)) {
            throw new RuntimeException('Canal no disponible', 404);
        }
        if ((string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') !== 'XMLHttpRequest') {
            throw new RuntimeException('Cal una petició AJAX', 403);
        }
        $site = strtolower((string) ($_SERVER['HTTP_SEC_FETCH_SITE'] ?? ''));
        if ($site !== '' && !in_array($site, ['same-origin', 'none'], true)) {
            throw new RuntimeException('Origen no permès', 403);
        }
        $origin = (string) ($_SERVER['HTTP_ORIGIN'] ?? '');
        $referer = (string) ($_SERVER['HTTP_REFERER'] ?? '');
        if ($origin !== '' && $origin !== 'https://'.$host) {
            throw new RuntimeException('Origen no permès', 403);
        }
        if ($referer !== '' && preg_match('~^https://'.preg_quote($host,'~').'/[^#]*$~D', $referer) !== 1) {
            throw new RuntimeException('Origen no permès', 403);
        }
        require __DIR__ . '/inc/comprovarSessio.php';
        if (!($configOk ?? false)) {
            $stage = $intraSessionStage ?? 'SESSION_BOOTSTRAP';
            $status = ($intraSessionFailureStatus ?? 503) === 401 ? 401 : 503;
            error_log('INTRA_DEV_STUDENT_SESSION_DENIED stage=' . $stage . ' status=' . $status);
            throw new RuntimeException('Sessió no disponible', $status);
        }
        require_once __DIR__ . '/SifAuthenticatedActor.php';
        require_once __DIR__ . '/LegacyInvoiceReadAuthorization.php';
        $user = SifAuthenticatedActor::fromSerializedSession($_SESSION['usuari'] ?? null);
        [$actor] = SifAuthenticatedActor::fromUser($user);
        LegacyInvoiceReadAuthorization::assertCanView($user, self::ROUTE);

        $canEdit = false;
        if ($write) {
            self::requireEditPermission($user);
            require_once __DIR__ . '/IntranetMutationCsrf.php';
            IntranetMutationCsrf::assertValid(self::CSRF_SCOPE, $_SERVER);
            $canEdit = true;
        }
        return [$user, $actor, $canEdit];
    }

    public static function host():string
    {
        require_once __DIR__.'/EnrollmentCancellationRuntime.php';
        if (getenv('SIF_ENV')==='development') return 'intranet-dev.prisma.cat';
        if (getenv('SIF_ENV')==='preproduction' && EnrollmentCancellationRuntime::transitionalEnabled())
            return 'intranet-pre.prisma.cat';
        throw new RuntimeException('Canal no disponible',503);
    }

    /** Only the authenticated operator pinned in the existing DEV access configuration.
     * This is display policy, not a grant of any READ/WRITE capability. */
    public static function technicalNotices(string $actor): bool
    {
        return getenv('SIF_ENV')==='development' && hash_equals('meriem_developer',$actor);
    }

    /**
     * Check the same current permission for academic INSCRIT previews,
     * which the original UI exposed only to editors. No CSRF is required
     * for a strictly read-only preview; PDF downloads separately use POST.
     */
    public static function requireEditPermission(Usuari $user): void
    {
        [$actor] = SifAuthenticatedActor::fromUser($user);
        if (getenv('INTRA_RBAC_NORMALIZED_READ_WRITE_ENABLED')) {
            require_once __DIR__ . '/IntranetRbacAuthorization.php';
            IntranetRbacAuthorization::withConnection(
                static function (IntranetRbacAuthorization $reader) use ($actor): void {
                    $reader->assertUsernameRoute($actor, self::ROUTE, 'WRITE');
                }
            );
            return;
        }
        $db = new ConnexioIntranet();
        $db->connectarBD();
        try {
            $stmt = $db->prepare('SELECT ROLS_EDITAR FROM apartats WHERE URL = ? LIMIT 2');
            $route = self::ROUTE;
            $stmt->bind_param('s', $route);
            $stmt->execute();
            $stmt->store_result();
            if ($stmt->num_rows !== 1) {
                throw new RuntimeException('Política d’edició absent', 403);
            }
            $stmt->bind_result($editRoles);
            $stmt->fetch();
            $db->closeStmt();
            if (trim((string) $editRoles) === ''
                || !$user->tePermisVisualitzacio((string) $editRoles)) {
                throw new RuntimeException('Sense permís per editar', 403);
            }
        } finally {
            if ($db->connexio instanceof mysqli) $db->desconectarBD();
        }
    }

    /**
     * The legacy renderer mixes values from the academic WEB database with
     * HTML. Sanitize that HTML before injecting it into the live document.
     * Also strip unsupported course-change/cancellation and economic writes.
     */
    public static function readOnlyHtml(string $html, string $view, ?array $certificateModes = null): string
    {
        if (strlen($html) > 2500000 || !class_exists(DOMDocument::class)) {
            throw new RuntimeException('Resposta de consulta no disponible', 503);
        }
        $dom = new DOMDocument('1.0', 'UTF-8');
        $prior = libxml_use_internal_errors(true);
        try {
            $ok = $dom->loadHTML(
                '<!DOCTYPE html><html><head><meta charset="utf-8"></head><body>'
                . '<div id="prisma-consulta-safe-fragment">' . $html . '</div>'
                . '</body></html>',
                LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING
            );
            if (!$ok) throw new RuntimeException('No es pot mostrar el resultat', 503);
            $xpath = new DOMXPath($dom);
            foreach (iterator_to_array($xpath->query('//*[@id="modalCanviCurs" or @id="modalConfirmacioCanvi" or @id="modalDonarBaixa" or @id="modalConsultaInformacio"]')) as $node) {
                $node->parentNode?->removeChild($node);
            }
            if ($view === 'student') {
                // A single independent modal replaces the repeated legacy
                // infoPag dialogs embedded after each table row.
                foreach (iterator_to_array($xpath->query('//*[starts-with(@id, "infoPag") or starts-with(@id, "#infoPag")]')) as $node) {
                    $node->parentNode?->removeChild($node);
                }
            }
            foreach (iterator_to_array($xpath->query('//*[@class]')) as $node) {
                $classes = preg_split('/\s+/', $node->getAttribute('class')) ?: [];
                // The original list category is not an academic certificate status
                // (all records and active jornadas can carry a final icon).
                if ($view === 'student' && $certificateModes !== null && $node instanceof DOMElement
                    && strtolower($node->tagName) === 'i'
                    && array_intersect($classes, ['cns-certificat','cns-certificat-inscrit','cns-certificat-hide','cns-certificat-inscrit-hide'])
                    && preg_match('/^certificat-([1-9][0-9]{0,9})$/D', $node->getAttribute('id'), $match) === 1) {
                    $mode = $certificateModes[(int)$match[1]] ?? null;
                    $class = $mode === 'INSCRIT' ? 'cns-certificat-inscrit'
                        : ($mode === 'FINAL' ? 'cns-certificat' : 'cns-certificat-hide no-disponible');
                    $label = $mode === 'INSCRIT' ? 'Consulta el certificat d’inscripció'
                        : ($mode === 'FINAL' ? 'Consulta el certificat de finalització' : 'El certificat no està disponible');
                    $node->setAttribute('class', 'fa-solid fa-file-signature ms-2 ' . $class);
                    $node->setAttribute('title', $label);
                }
                // Replace, rather than enable, the legacy icon: other UC002
                // and UC106 scripts must never see the original modal/control.
                if ($view === 'student' && $node instanceof DOMElement
                    && strtolower($node->tagName) === 'i'
                    && in_array('cns-informacio', $classes, true)
                    && preg_match('/^info-([1-9][0-9]{0,9})$/D', $node->getAttribute('id'), $match) === 1
                    && (int) $match[1] <= 2147483647) {
                    $button = $dom->createElement('button', 'info');
                    $button->setAttribute('type', 'button');
                    $button->setAttribute('class', 'material-icons btn p-0 border-0 cns-academic-enrollment');
                    $button->setAttribute('id', 'info-academic-' . $match[1]);
                    $button->setAttribute('title', 'Consulta la informació');
                    $button->setAttribute('aria-label', 'Consulta la informació de la matrícula');
                    $node->parentNode?->replaceChild($button, $node);
                    continue;
                }
                // The original type label used IDPAG (or an enrollment ID
                // mistaken for a gift ID). The new button always carries
                // only the canonical selected enrollment ID.
                if ($view === 'student' && $node instanceof DOMElement
                    && strtolower($node->tagName) === 'label'
                    && in_array('tipus', $classes, true)) {
                    $id = $node->getAttribute('data-enrollment-id');
                    $styles = [
                        'lightBlue' => ['Inscripció individual', 'material-icons', 'person'],
                        'lightPurple' => ['Inscripció PACK', 'fas fa-cubes', ''],
                        'lightOrange' => ['Inscripció GRUP', 'material-icons', 'group'],
                        'lightGreen' => ['Inscripció REGAL (tipus WEB, pendent de contrast)', 'fas fa-gift', ''],
                    ];
                    $matches = array_intersect(array_keys($styles), $classes);
                    if (preg_match('/^[1-9][0-9]{0,9}$/D', $id) === 1
                        && (int) $id <= 2147483647 && count($matches) === 1) {
                        $style = reset($matches);
                        [$label, $iconClass, $iconText] = $styles[$style];
                        $button = $dom->createElement('button');
                        $button->setAttribute('type', 'button');
                        $button->setAttribute('id', 'enrollment-kind-' . $id);
                        $button->setAttribute('class', 'label ' . $style . ' prisma-enrollment-kind d-flex justify-content-center align-items-center position-relative font-weight-bold px-2 py-2 pointer border-0');
                        $button->setAttribute('aria-label', $label . ': consulta la informació');
                        $button->setAttribute('title', $label);
                        $icon = $dom->createElement('i', $iconText);
                        $icon->setAttribute('class', $iconClass);
                        $icon->setAttribute('aria-hidden', 'true');
                        $button->appendChild($icon);
                        $node->parentNode?->replaceChild($button, $node);
                    } else {
                        $node->removeAttribute('id');
                        $node->removeAttribute('data-enrollment-id');
                        $node->setAttribute('class', 'label text-muted');
                    }
                    continue;
                }
                // #2007: replace only the available original icon. The old
                // class/handler and its mutating route remain blocked.
                if ($view === 'student' && $node instanceof DOMElement
                    && strtolower($node->tagName) === 'i'
                    && in_array('canvi-curs', $classes, true)
                    && !array_intersect($classes, ['disabled', 'no-disponible'])
                    && preg_match('/^canvi-([1-9][0-9]{0,9})$/D', $node->getAttribute('id'), $match) === 1
                    && (int) $match[1] <= 2147483647) {
                    $button = $dom->createElement('button', 'swap_horizontal_circle');
                    $button->setAttribute('type', 'button');
                    $button->setAttribute('class', 'material-icons btn p-0 border-0 ms-2 prisma-course-change-context');
                    $button->setAttribute('id', 'course-change-context-' . $match[1]);
                    $button->setAttribute('style', 'display:none');
                    $button->setAttribute('title', 'Canvi de curs o edició · consulta preparatòria');
                    $button->setAttribute('aria-label', 'Consulta preparatòria del canvi de curs o edició');
                    $node->parentNode?->replaceChild($button, $node);
                    continue;
                }
                // #2008: replace the legacy action, never restore its handler.
                // Keep the new control hidden until the current UI ACL is known.
                if ($view === 'student' && $node instanceof DOMElement
                    && in_array('donar-baixa', $classes, true)
                    && !array_intersect($classes, ['disabled', 'no-disponible'])
                    && preg_match('/^baixa-([1-9][0-9]{0,9})$/D', $node->getAttribute('id'), $match) === 1
                    && (int) $match[1] <= 2147483647) {
                    $button = $dom->createElement('button', 'cancel');
                    $button->setAttribute('type', 'button');
                    $button->setAttribute('class', 'material-icons btn p-0 border-0 prisma-cancellation-context');
                    $button->setAttribute('id', 'cancellation-context-' . $match[1]);
                    $button->setAttribute('style', 'display:none');
                    $button->setAttribute('title', 'Consulta preparatòria de baixa');
                    $button->setAttribute('aria-label', 'Consulta preparatòria de baixa de la matrícula');
                    $node->parentNode?->replaceChild($button, $node);
                    continue;
                }
                // The original general-profile edit control is replaced by
                // a distinct bounded editor, not the legacy GET writer.
                if ($view === 'student' && $node instanceof DOMElement
                    && strtolower($node->tagName) === 'i'
                    && in_array('editar-apartat', $classes, true)
                    && $xpath->evaluate('boolean(ancestor::*[@id="dades-personals"])', $node)) {
                    $button = $dom->createElement('button', 'edit');
                    $button->setAttribute('type', 'button');
                    $button->setAttribute('class', 'material-icons btn p-0 border-0 ms-2 prisma-edit-general');
                    $button->setAttribute('style', 'display:none');
                    $button->setAttribute('aria-label', 'Edita les dades personals de l’alumne');
                    $node->parentNode?->replaceChild($button, $node);
                    continue;
                }
                if (array_filter($classes, static fn (string $class): bool =>
                    $class === 'canvi-curs' || str_starts_with($class, 'canvi-curs-')
                    || $class === 'donar-baixa' || str_starts_with($class, 'donar-baixa-')
                    || $class === 'cns-informacio' || $class === 'editar-apartat'
                    || $class === 'save-result' || $class === 'cancelar-apartat')) {
                    $node->parentNode?->removeChild($node);
                }
            }
            if ($view === 'enrollment' || $view === 'student') {
                foreach (iterator_to_array($xpath->query('//*[@id="dades-pagament"]//*[@class or @id] | //*[@id="dades-inscripcio"]//*[@class]')) as $node) {
                    $classes = preg_split('/\s+/', $node->getAttribute('class')) ?: [];
                    if (array_intersect($classes, ['editar-apartat', 'save-result', 'send-result', 'cancelar-apartat'])
                        || $node->getAttribute('id') === 'recordatoriPagament-insc') {
                        $node->parentNode?->removeChild($node);
                    }
                }
            }
            $root = $xpath->query('//*[@id="prisma-consulta-safe-fragment"]')->item(0);
            if (!$root instanceof DOMElement) throw new RuntimeException('HTML de consulta invàlid', 503);
            if ($view === 'certificate') {
                // The original certificate background pointed to PROD. Keep
                // its appearance with a fixed local CSS class, not an
                // untrusted url(...) in a database-backed style attribute.
                $legacyBackground = "url('https://intranet.prisma.cat/img/fons_certificat_prisma_sense_adreca.jpg')";
                foreach (iterator_to_array($xpath->query('//*[@style]')) as $element) {
                    if (!$element instanceof DOMElement) continue;
                    $style = $element->getAttribute('style');
                    if (!str_contains($style, $legacyBackground)) continue;
                    $element->setAttribute('style', str_replace(
                        ['background-image:', $legacyBackground],
                        ['background-image:', "url('/img/fons_certificat_prisma_sense_adreca.jpg')"],
                        $style
                    ));
                    // The sanitizer drops the inline url(), and a fixed CSS
                    // class supplies the same reviewed image from DEV.
                    $element->setAttribute('class',
                        trim($element->getAttribute('class') . ' prisma-certificat-fons'));
                    $element->setAttribute('style', preg_replace(
                        "~background-image:\\s*url\\([^)]*\\)\\s*;?~i",
                        '',
                        $element->getAttribute('style')
                    ) ?? '');
                }
            }
            if ($view === 'page') {
                // Preserve original selector markup and old bank labels;
                // append methods that exist only in the new SIF.
                require_once __DIR__ . '/IntranetStudentPaymentMethodFilter.php';
                $list = $xpath->query('//*[@id="com-ha-pagat"]//ul')->item(0);
                if ($list instanceof DOMElement) {
                    $existing = [];
                    foreach ($list->getElementsByTagName('a') as $option) {
                        $existing[mb_strtolower(trim($option->textContent),'UTF-8')] = true;
                    }
                    foreach (IntranetStudentPaymentMethodFilter::OPTIONS as $label) {
                        if (isset($existing[mb_strtolower($label,'UTF-8')])) continue;
                        $item=$dom->createElement('li');
                        $item->setAttribute('class','border-bottom');
                        $link=$dom->createElement('a');
                        $link->setAttribute('href','#');
                        $link->appendChild($dom->createTextNode($label));
                        $item->appendChild($link);
                        $list->appendChild($item);
                    }
                }
            }
            self::sanitizeNode($root);
            if ($view === 'enrollment') {
                $box = $dom->createElement('p');
                $box->setAttribute('class', 'small text-muted mt-2');
                $box->appendChild($dom->createTextNode(
                    'Imports i estat de pagament: dades històriques WEB de consulta. '
                    . 'No es poden modificar aquí; les factures i cobraments es consulten al circuit SIF.'
                ));
                $root->appendChild($box);
            }
            $result = '';
            foreach ($root->childNodes as $child) {
                $result .= (string) $dom->saveHTML($child);
            }
            return $result;
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($prior);
        }
    }

    private static function sanitizeNode(DOMNode $node): void
    {
        $allowedTags = [
            'div', 'span', 'p', 'a', 'i', 'b', 'strong', 'em', 'small',
            'button', 'label', 'table', 'thead', 'tbody', 'tfoot', 'tr',
            'td', 'th', 'ul', 'li', 'ol', 'dl', 'dt', 'dd', 'input', 'br', 'hr', 'section',
            'article', 'nav', 'output', 'h1', 'h2', 'h3', 'h4', 'h5',
            'h6', 'select', 'option', 'textarea', 'sup', 'sub',
        ];
        foreach (iterator_to_array($node->childNodes) as $child) {
            if (!$child instanceof DOMElement) {
                if ($child instanceof DOMComment || $child instanceof DOMProcessingInstruction) {
                    $node->removeChild($child);
                }
                continue;
            }
            $tag = strtolower($child->tagName);
            if (!in_array($tag, $allowedTags, true)) {
                $node->removeChild($child);
                continue;
            }
            foreach (iterator_to_array($child->attributes) as $attribute) {
                $key = strtolower($attribute->name);
                $value = (string) $attribute->value;
                $allowed = in_array($key, [
                    'class', 'id', 'title', 'role', 'style', 'href', 'target',
                    'rel', 'type', 'value', 'name', 'placeholder', 'disabled',
                    'readonly', 'selected', 'tabindex', 'for', 'colspan',
                    'rowspan', 'width', 'height', 'scope', 'aria-label',
                    'aria-hidden', 'aria-expanded', 'aria-labelledby',
                ], true) || str_starts_with($key, 'aria-');
                if (str_starts_with($key, 'data-')) {
                    $allowed = (in_array($key, ['data-toggle', 'data-bs-toggle'], true)
                            && in_array($value, ['tooltip', 'collapse'], true))
                        || ($key === 'data-bs-dismiss' && $value === 'modal');
                }
                if ($key === 'href') {
                    $allowed = (str_starts_with($value, '/') && !str_starts_with($value, '//')
                            && !str_contains($value, '\\'))
                        || preg_match('~^https://([a-z0-9-]+\.)*prisma\.cat(?::443)?(?:/|$)~iD', $value) === 1
                        || preg_match('~^mailto:[^\s<>]+$~iD', $value) === 1;
                }
                if ($key === 'style' && preg_match('/url\s*\(|expression\s*\(|@|behavior\s*:|-moz-binding|[<>]/i', $value)) {
                    $allowed = false;
                }
                if ($key === 'target' && $value !== '_blank' && $value !== '_self') {
                    $allowed = false;
                }
                if (!$allowed || strlen($value) > 1024) $child->removeAttributeNode($attribute);
            }
            if ($tag === 'a' && $child->getAttribute('target') === '_blank') {
                $child->setAttribute('rel', 'noopener noreferrer');
            }
            self::sanitizeNode($child);
        }
    }
}
