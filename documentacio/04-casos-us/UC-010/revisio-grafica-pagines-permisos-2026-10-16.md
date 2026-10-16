# UC-010 · Contrast gràfic, pàgines i permisos

[Portada comuna](README.md) · [Fitxa funcional existent](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-010.md) · [UML integrat](../../../documentacio-pendent-validacio/07-uml-integrat/uc-010-gestionar-configuracio-versio.md)

## 1. Abast i tall

`5693958af0e6f79311f35b75797d9f0b5db231cd` amb hashes LF de les fonts. `CODI_PARCIAL`. Lectura estàtica parcial, 3 superfícies HTTP relacionades. Cap evidència de desplegament. Les associacions per símbol compartit no identifiquen necessàriament la pàgina pròpia de la UC.

## 2. Correspondència funcional i UML

SifVersionService consulta runtime, registra candidata i declaració i construeix preflight; activate serialitza l'estat de versió, revalida evidències, activa i afegeix journal/auditoria, sense desplegar fitxers.

Hi ha 3 superfícies HTTP relacionades al tall local, amb 0 tancaments incondicionals. Cal llegir cada frontera i delegació; una associació per component compartit no atribueix la pàgina a la UC.

**Fragment PHP localitzat:** [SifVersionService::activate()](../../../sif/src/Service/SifVersionService.php#L275). La seva signatura no acredita l’orquestració completa de la UC.

- classes: [SVG](uml/04-classes-contrast-grafic-2026-10-16.svg) · [font editable](uml/04-classes-contrast-grafic-2026-10-16.mmd) · `FRAGMENT_PARCIAL`.
- sequencia: [SVG](uml/05-sequencia-contrast-grafic-2026-10-16.svg) · [font editable](uml/05-sequencia-contrast-grafic-2026-10-16.mmd) · `FRAGMENT_PARCIAL`.
- activitats: [SVG](uml/06-activitats-contrast-grafic-2026-10-16.svg) · [font editable](uml/06-activitats-contrast-grafic-2026-10-16.mmd) · `FRAGMENT_PARCIAL`.

## 3. Pàgines i permisos per frontera

### intranet/js/sif-verifactu.js

[Codi local](../../../intranet/js/sif-verifactu.js) · `CLIENT_JS` · `NO_ES_FRONTERA_HTTP`.

**Associació:** Referència documental explícita, que pot correspondre a dependència compartida.

**Autenticació:** No determinada en aquesta extracció; revisar bootstrap i delegacions.

**Sessió/CSRF:** No acreditat per la simple presència de POST.

**Abast/autorització:** Cal comprovar abast del recurs al servei/policy i tots els callers.

| Línia | Evidència local (presència, no prova de totes les branques) |
| --- | --- |
| [7](../../../intranet/js/sif-verifactu.js#L7) | `const csrf = document.querySelector('.mainpanel')?.dataset.csrf &#124;&#124; '';` |
| [34](../../../intranet/js/sif-verifactu.js#L34) | `body: JSON.stringify({...payload, csrf_token: csrf})` |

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

### sif/public/sif/versions/actions.php

[Codi local](../../../sif/public/sif/versions/actions.php) · `HTTP` · `FRONTERA_LOCAL_CONDICIONAL`.

**Associació:** Referència documental explícita, que pot correspondre a dependència compartida.

**Autenticació:** Panell amb sessió pròpia i llançament autenticat; el servei aplica els rols de lectura/gestió.

**Sessió/CSRF:** actions.php comprova POST i X-CSRF-Token contra sessió; index.php gestiona el llançament.

**Abast/autorització:** No atribuir el TTL de VersionPanelSession a IncidentPanelSession. Comprovar rol per acció al servei.

| Línia | Evidència local (presència, no prova de totes les branques) |
| --- | --- |
| [23](../../../sif/public/sif/versions/actions.php#L23) | `if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {` |
| [37](../../../sif/public/sif/versions/actions.php#L37) | `$actor = $session->actor();` |
| [38](../../../sif/public/sif/versions/actions.php#L38) | `$session->assertCsrf((string) ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ''));` |

### sif/public/sif/versions/app.js

[Codi local](../../../sif/public/sif/versions/app.js) · `CLIENT_JS` · `NO_ES_FRONTERA_HTTP`.

**Associació:** Referència documental explícita, que pot correspondre a dependència compartida.

**Autenticació:** Panell amb sessió pròpia i llançament autenticat; el servei aplica els rols de lectura/gestió.

**Sessió/CSRF:** actions.php comprova POST i X-CSRF-Token contra sessió; index.php gestiona el llançament.

**Abast/autorització:** No atribuir el TTL de VersionPanelSession a IncidentPanelSession. Comprovar rol per acció al servei.

| Línia | Evidència local (presència, no prova de totes les branques) |
| --- | --- |
| [7](../../../sif/public/sif/versions/app.js#L7) | `const csrf = root.dataset.csrf &#124;&#124; '';` |
| [33](../../../sif/public/sif/versions/app.js#L33) | `headers: {'Content-Type': 'application/json', 'X-CSRF-Token': csrf},` |

### sif/public/sif/versions/index.php

[Codi local](../../../sif/public/sif/versions/index.php) · `HTTP` · `FRONTERA_LOCAL_CONDICIONAL`.

**Associació:** Referència documental explícita, que pot correspondre a dependència compartida.

**Autenticació:** Panell amb sessió pròpia i llançament autenticat; el servei aplica els rols de lectura/gestió.

**Sessió/CSRF:** actions.php comprova POST i X-CSRF-Token contra sessió; index.php gestiona el llançament.

**Abast/autorització:** No atribuir el TTL de VersionPanelSession a IncidentPanelSession. Comprovar rol per acció al servei.

| Línia | Evidència local (presència, no prova de totes les branques) |
| --- | --- |
| [28](../../../sif/public/sif/versions/index.php#L28) | `if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) === 'POST') {` |
| [37](../../../sif/public/sif/versions/index.php#L37) | `))->authenticate($_POST, $launchPath);` |
| [50](../../../sif/public/sif/versions/index.php#L50) | `$actor = $session->actor();` |
| [74](../../../sif/public/sif/versions/index.php#L74) | `(array) ($versionConfig['read_roles'] ?? [])` |
| [78](../../../sif/public/sif/versions/index.php#L78) | `(array) ($versionConfig['manage_roles'] ?? [])` |
| [92](../../../sif/public/sif/versions/index.php#L92) | `$csrf = $session->csrfToken();` |
| [111](../../../sif/public/sif/versions/index.php#L111) | `data-csrf="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>"` |

## 4. Components i traça de signatures

| Font | Declaracions públiques localitzades | SHA-256-LF |
| --- | --- | --- |
| [SifVersionService](../../../sif/src/Service/SifVersionService.php#L15) | [runtime](../../../sif/src/Service/SifVersionService.php#L33), [list](../../../sif/src/Service/SifVersionService.php#L43), [view](../../../sif/src/Service/SifVersionService.php#L58), [registerCurrentRuntime](../../../sif/src/Service/SifVersionService.php#L79), [attachDeclaration](../../../sif/src/Service/SifVersionService.php#L153), [preflight](../../../sif/src/Service/SifVersionService.php#L263), [activate](../../../sif/src/Service/SifVersionService.php#L275) | `4563c67f88fb75e09c1b34b552891e0bb4a30b57aa8b4e279c8fe4ac5f7eeccd` |
| [RuntimeVersionInspector](../../../sif/src/Service/RuntimeVersionInspector.php#L7) | [inspect](../../../sif/src/Service/RuntimeVersionInspector.php#L19) | `daaf966283e75b8ee0bbf3bbe437500c2c7a6b917029615fb36774df29df89a9` |

## 5. Proves i evidències

Tres SVG renderitzats amb l’estil compartit, fonts editables i hashes al manifest de fragments. Les proves de permisos i dels stubs terminals són acotades i es detallen al [registre global](../../00-governanca-documental/contrast-grafic-pagines-permisos-129-uc-2026-10-16.json). No es declaren executades totes les acceptacions del cas.

## 6. Pendents i criteri de tancament

Contrastar les branques i els callers restants, configurar i provar permisos positius/negatius per recurs, comprovar les dependències de sessió del canal, i validar el recorregut d’entorn abans de tancar. Els diagrames de casos d’ús, estats i components antics continuen amb el seu tall i límits: els tres fragments nous no equivalen a sis peces íntegrament revalidades. No hi ha regles de negoci noves ni canvis de codi en aquest lot.
