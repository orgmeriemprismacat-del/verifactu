# UC-008 · Contrast gràfic, pàgines i permisos

[Portada comuna](README.md) · [Fitxa funcional existent](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-008.md) · [UML integrat](../../../documentacio-pendent-validacio/07-uml-integrat/uc-008-gestionar-incidencia-sif.md)

## 1. Abast i tall

`5693958af0e6f79311f35b75797d9f0b5db231cd` amb hashes LF de les fonts. `CODI_PARCIAL`. Lectura estàtica parcial, 6 superfícies HTTP relacionades. Cap evidència de desplegament. Les associacions per símbol compartit no identifiquen necessàriament la pàgina pròpia de la UC.

## 2. Correspondència funcional i UML

IncidentLifecycleService comprova actor i acció, consulta/obre o transiciona la incidència i registra accions; cada transició conserva estat i història; reparar el recurs causant exigeix el seu servei específic.

Hi ha 6 superfícies HTTP relacionades al tall local, amb 0 tancaments incondicionals. Cal llegir cada frontera i delegació; una associació per component compartit no atribueix la pàgina a la UC.

**Fragment PHP localitzat:** [IncidentLifecycleService::resolve()](../../../sif/src/Service/IncidentLifecycleService.php#L265). La seva signatura no acredita l’orquestració completa de la UC.

- classes: [SVG](uml/04-classes-contrast-grafic-2026-10-16.svg) · [font editable](uml/04-classes-contrast-grafic-2026-10-16.mmd) · `FRAGMENT_PARCIAL`.
- sequencia: [SVG](uml/05-sequencia-contrast-grafic-2026-10-16.svg) · [font editable](uml/05-sequencia-contrast-grafic-2026-10-16.mmd) · `FRAGMENT_PARCIAL`.
- activitats: [SVG](uml/06-activitats-contrast-grafic-2026-10-16.svg) · [font editable](uml/06-activitats-contrast-grafic-2026-10-16.mmd) · `FRAGMENT_PARCIAL`.

## 3. Pàgines i permisos per frontera

### intranet/ajax/sif/sifIncidents.php

[Codi local](../../../intranet/ajax/sif/sifIncidents.php) · `HTTP` · `FRONTERA_LOCAL_CONDICIONAL`.

**Associació:** Referència documental explícita, que pot correspondre a dependència compartida.

**Autenticació:** No determinada en aquesta extracció; revisar bootstrap i delegacions.

**Sessió/CSRF:** No acreditat per la simple presència de POST.

**Abast/autorització:** Cal comprovar abast del recurs al servei/policy i tots els callers.

| Línia | Evidència local (presència, no prova de totes les branques) |
| --- | --- |
| [15](../../../intranet/ajax/sif/sifIncidents.php#L15) | `if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {` |
| [22](../../../intranet/ajax/sif/sifIncidents.php#L22) | `require_once $root . '/inc/comprovarSessio.php';` |
| [44](../../../intranet/ajax/sif/sifIncidents.php#L44) | `$csrf = (string) ($payload['csrf_token'] ?? '');` |
| [45](../../../intranet/ajax/sif/sifIncidents.php#L45) | `$stored = (string) ($_SESSION['sif_verifactu_csrf'] ?? '');` |
| [46](../../../intranet/ajax/sif/sifIncidents.php#L46) | `if ($stored === '' &#124;&#124; $csrf === '' &#124;&#124; !hash_equals($stored, $csrf)) {` |
| [51](../../../intranet/ajax/sif/sifIncidents.php#L51) | `unset($payload['csrf_token']);` |

### intranet/ajax/sif/sifPanelLaunch.php

[Codi local](../../../intranet/ajax/sif/sifPanelLaunch.php) · `HTTP` · `FRONTERA_LOCAL_CONDICIONAL`.

**Associació:** Referència documental explícita, que pot correspondre a dependència compartida.

**Autenticació:** No determinada en aquesta extracció; revisar bootstrap i delegacions.

**Sessió/CSRF:** No acreditat per la simple presència de POST.

**Abast/autorització:** Cal comprovar abast del recurs al servei/policy i tots els callers.

| Línia | Evidència local (presència, no prova de totes les branques) |
| --- | --- |
| [15](../../../intranet/ajax/sif/sifPanelLaunch.php#L15) | `if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {` |
| [22](../../../intranet/ajax/sif/sifPanelLaunch.php#L22) | `require_once $root . '/inc/comprovarSessio.php';` |
| [44](../../../intranet/ajax/sif/sifPanelLaunch.php#L44) | `$csrf = (string) ($payload['csrf_token'] ?? '');` |
| [45](../../../intranet/ajax/sif/sifPanelLaunch.php#L45) | `$stored = (string) ($_SESSION['sif_verifactu_csrf'] ?? '');` |
| [46](../../../intranet/ajax/sif/sifPanelLaunch.php#L46) | `if ($stored === '' &#124;&#124; $csrf === '' &#124;&#124; !hash_equals($stored, $csrf)) {` |

### intranet/css/sif-verifactu.css

[Codi local](../../../intranet/css/sif-verifactu.css) · `HELPER` · `NO_ES_FRONTERA_HTTP`.

**Associació:** Referència documental explícita, que pot correspondre a dependència compartida.

**Autenticació:** No determinada en aquesta extracció; revisar bootstrap i delegacions.

**Sessió/CSRF:** No acreditat per la simple presència de POST.

**Abast/autorització:** Cal comprovar abast del recurs al servei/policy i tots els callers.

Sense senyals de control d’accés extrets en aquest fitxer. Això no prova l’absència d’un control extern o delegat.

### intranet/sif-verifactu.php

[Codi local](../../../intranet/sif-verifactu.php) · `HTTP` · `FRONTERA_LOCAL_CONDICIONAL`.

**Associació:** Referència documental explícita, que pot correspondre a dependència compartida.

**Autenticació:** No determinada en aquesta extracció; revisar bootstrap i delegacions.

**Sessió/CSRF:** No acreditat per la simple presència de POST.

**Abast/autorització:** Cal comprovar abast del recurs al servei/policy i tots els callers.

| Línia | Evidència local (presència, no prova de totes les branques) |
| --- | --- |
| [6](../../../intranet/sif-verifactu.php#L6) | `include("inc/comprovarSessio.php");` |
| [13](../../../intranet/sif-verifactu.php#L13) | `if (!isset($_SESSION['sif_verifactu_csrf']) &#124;&#124; !is_string($_SESSION['sif_verifactu_csrf'])) {` |
| [14](../../../intranet/sif-verifactu.php#L14) | `$_SESSION['sif_verifactu_csrf'] = bin2hex(random_bytes(32));` |
| [16](../../../intranet/sif-verifactu.php#L16) | `$csrf = htmlspecialchars($_SESSION['sif_verifactu_csrf'], ENT_QUOTES, 'UTF-8');` |
| [39](../../../intranet/sif-verifactu.php#L39) | `<main class="mainpanel h-100 position-relative float-end ps" data-csrf="<?= $csrf ?>">` |

### sif/public/api/incidents/manage.php

[Codi local](../../../sif/public/api/incidents/manage.php) · `HTTP` · `FRONTERA_LOCAL_CONDICIONAL`.

**Associació:** Referència documental explícita, que pot correspondre a dependència compartida.

**Autenticació:** POST i HMAC intern amb timestamp, request UUID i anti-replay. Actor i rols formen part del missatge signat.

**Sessió/CSRF:** Frontera servidor-servidor HMAC. El CSRF/sessió del navegador pertany al proxy i s’ha de contrastar separadament.

**Abast/autorització:** Configuració de rols referenciada: manage_roles, read_roles. HMAC no substitueix autorització sobre factura, inscripció, operació o ordre.

| Línia | Evidència local (presència, no prova de totes les branques) |
| --- | --- |
| [15](../../../sif/public/api/incidents/manage.php#L15) | `if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {` |
| [37](../../../sif/public/api/incidents/manage.php#L37) | `))->authenticate(` |
| [55](../../../sif/public/api/incidents/manage.php#L55) | `(array) ($incidentConfig['read_roles'] ?? []),` |
| [56](../../../sif/public/api/incidents/manage.php#L56) | `(array) ($incidentConfig['manage_roles'] ?? []),` |

### sif/public/sif/incidencies/actions.php

[Codi local](../../../sif/public/sif/incidencies/actions.php) · `HTTP` · `FRONTERA_LOCAL_CONDICIONAL`.

**Associació:** Referència documental explícita, que pot correspondre a dependència compartida.

**Autenticació:** Panell amb sessió pròpia i llançament autenticat; el servei aplica els rols de lectura/gestió.

**Sessió/CSRF:** actions.php comprova POST i X-CSRF-Token contra sessió; index.php gestiona el llançament.

**Abast/autorització:** No atribuir el TTL de VersionPanelSession a IncidentPanelSession. Comprovar rol per acció al servei.

| Línia | Evidència local (presència, no prova de totes les branques) |
| --- | --- |
| [14](../../../sif/public/sif/incidencies/actions.php#L14) | `if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {` |
| [24](../../../sif/public/sif/incidencies/actions.php#L24) | `$actor = $session->actor();` |
| [25](../../../sif/public/sif/incidencies/actions.php#L25) | `$session->assertCsrf((string) ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ''));` |
| [46](../../../sif/public/sif/incidencies/actions.php#L46) | `(array) ($incidentConfig['read_roles'] ?? []),` |
| [47](../../../sif/public/sif/incidencies/actions.php#L47) | `(array) ($incidentConfig['manage_roles'] ?? [])` |

### sif/public/sif/incidencies/app.js

[Codi local](../../../sif/public/sif/incidencies/app.js) · `CLIENT_JS` · `NO_ES_FRONTERA_HTTP`.

**Associació:** Referència documental explícita, que pot correspondre a dependència compartida.

**Autenticació:** Panell amb sessió pròpia i llançament autenticat; el servei aplica els rols de lectura/gestió.

**Sessió/CSRF:** actions.php comprova POST i X-CSRF-Token contra sessió; index.php gestiona el llançament.

**Abast/autorització:** No atribuir el TTL de VersionPanelSession a IncidentPanelSession. Comprovar rol per acció al servei.

| Línia | Evidència local (presència, no prova de totes les branques) |
| --- | --- |
| [7](../../../sif/public/sif/incidencies/app.js#L7) | `const csrf = app.dataset.csrf &#124;&#124; '';` |
| [64](../../../sif/public/sif/incidencies/app.js#L64) | `'X-CSRF-Token': csrf` |

### sif/public/sif/incidencies/index.php

[Codi local](../../../sif/public/sif/incidencies/index.php) · `HTTP` · `FRONTERA_LOCAL_CONDICIONAL`.

**Associació:** Referència documental explícita, que pot correspondre a dependència compartida.

**Autenticació:** Panell amb sessió pròpia i llançament autenticat; el servei aplica els rols de lectura/gestió.

**Sessió/CSRF:** actions.php comprova POST i X-CSRF-Token contra sessió; index.php gestiona el llançament.

**Abast/autorització:** No atribuir el TTL de VersionPanelSession a IncidentPanelSession. Comprovar rol per acció al servei.

| Línia | Evidència local (presència, no prova de totes les branques) |
| --- | --- |
| [29](../../../sif/public/sif/incidencies/index.php#L29) | `if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) === 'POST') {` |
| [38](../../../sif/public/sif/incidencies/index.php#L38) | `))->authenticate($_POST, (string) ($panelConfig['launch_path'] ?? '/sif/incidencies/'));` |
| [51](../../../sif/public/sif/incidencies/index.php#L51) | `$actor = $session->actor();` |
| [70](../../../sif/public/sif/incidencies/index.php#L70) | `$manageRoles = array_map(static fn ($role): string => strtoupper(trim((string) $role)), (array) (($config['incidents']['manage_roles'] ?? [])));` |
| [72](../../../sif/public/sif/incidencies/index.php#L72) | `$csrf = $session->csrfToken();` |
| [96](../../../sif/public/sif/incidencies/index.php#L96) | `data-csrf="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>"` |

## 4. Components i traça de signatures

| Font | Declaracions públiques localitzades | SHA-256-LF |
| --- | --- | --- |
| [IncidentLifecycleService](../../../sif/src/Service/IncidentLifecycleService.php#L10) | [list](../../../sif/src/Service/IncidentLifecycleService.php#L32), [syncPage](../../../sif/src/Service/IncidentLifecycleService.php#L51), [summary](../../../sif/src/Service/IncidentLifecycleService.php#L57), [view](../../../sif/src/Service/IncidentLifecycleService.php#L67), [open](../../../sif/src/Service/IncidentLifecycleService.php#L85), [assign](../../../sif/src/Service/IncidentLifecycleService.php#L148), [addEvidence](../../../sif/src/Service/IncidentLifecycleService.php#L213), [resolve](../../../sif/src/Service/IncidentLifecycleService.php#L265), [dismiss](../../../sif/src/Service/IncidentLifecycleService.php#L270), [reopen](../../../sif/src/Service/IncidentLifecycleService.php#L275) | `9d0b49038e589cf7bc39553912b256f8ad0b7a1ad4377f26e8f9b25b59033914` |
| [IncidentActionRepository](../../../sif/src/Repository/IncidentActionRepository.php#L9) | [append](../../../sif/src/Repository/IncidentActionRepository.php#L16), [listForIncident](../../../sif/src/Repository/IncidentActionRepository.php#L137) | `de13baf61a27a6844cdfce3884a22171e9999a1032cdebc33584f825dbe9bd73` |

## 5. Proves i evidències

Tres SVG renderitzats amb l’estil compartit, fonts editables i hashes al manifest de fragments. Les proves de permisos i dels stubs terminals són acotades i es detallen al [registre global](../../00-governanca-documental/contrast-grafic-pagines-permisos-129-uc-2026-10-16.json). No es declaren executades totes les acceptacions del cas.

## 6. Pendents i criteri de tancament

Contrastar les branques i els callers restants, configurar i provar permisos positius/negatius per recurs, comprovar les dependències de sessió del canal, i validar el recorregut d’entorn abans de tancar. Els diagrames de casos d’ús, estats i components antics continuen amb el seu tall i límits: els tres fragments nous no equivalen a sis peces íntegrament revalidades. No hi ha regles de negoci noves ni canvis de codi en aquest lot.
