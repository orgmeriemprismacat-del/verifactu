# UC-081 · Contrast gràfic, pàgines i permisos

[Portada comuna](README.md) · [Fitxa funcional existent](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-081.md) · [UML integrat](../../../documentacio-pendent-validacio/07-uml-integrat/uc-081-cicle-complet-incidencia.md)

## 1. Abast i tall

`5693958af0e6f79311f35b75797d9f0b5db231cd` amb hashes LF de les fonts. `CODI_PARCIAL`. Lectura estàtica parcial, 2 superfícies HTTP relacionades. Cap evidència de desplegament. Les associacions per símbol compartit no identifiquen necessàriament la pàgina pròpia de la UC.

## 2. Correspondència funcional i UML

El lifecycle compartit amb UC-008 aplica permisos i transicions, afegeix acció i evidencia resolució; tancar incidència no executa automàticament una correcció fiscal o econòmica del recurs associat.

Hi ha 2 superfícies HTTP relacionades al tall local, amb 0 tancaments incondicionals. Cal llegir cada frontera i delegació; una associació per component compartit no atribueix la pàgina a la UC.

**Fragment PHP localitzat:** [IncidentLifecycleService::resolve()](../../../sif/src/Service/IncidentLifecycleService.php#L265). La seva signatura no acredita l’orquestració completa de la UC.

- classes: [SVG](uml/04-classes-contrast-grafic-2026-10-16.svg) · [font editable](uml/04-classes-contrast-grafic-2026-10-16.mmd) · `FRAGMENT_PARCIAL`.
- sequencia: [SVG](uml/05-sequencia-contrast-grafic-2026-10-16.svg) · [font editable](uml/05-sequencia-contrast-grafic-2026-10-16.mmd) · `FRAGMENT_PARCIAL`.
- activitats: [SVG](uml/06-activitats-contrast-grafic-2026-10-16.svg) · [font editable](uml/06-activitats-contrast-grafic-2026-10-16.mmd) · `FRAGMENT_PARCIAL`.

## 3. Pàgines i permisos per frontera

### sif/public/api/incidents/manage.php

[Codi local](../../../sif/public/api/incidents/manage.php) · `HTTP` · `FRONTERA_LOCAL_CONDICIONAL`.

**Associació:** referencia a component compartit; no atribueix propietat de la pagina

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

**Associació:** referencia a component compartit; no atribueix propietat de la pagina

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

## 4. Components i traça de signatures

| Font | Declaracions públiques localitzades | SHA-256-LF |
| --- | --- | --- |
| [IncidentLifecycleService](../../../sif/src/Service/IncidentLifecycleService.php#L10) | [list](../../../sif/src/Service/IncidentLifecycleService.php#L32), [syncPage](../../../sif/src/Service/IncidentLifecycleService.php#L51), [summary](../../../sif/src/Service/IncidentLifecycleService.php#L57), [view](../../../sif/src/Service/IncidentLifecycleService.php#L67), [open](../../../sif/src/Service/IncidentLifecycleService.php#L85), [assign](../../../sif/src/Service/IncidentLifecycleService.php#L148), [addEvidence](../../../sif/src/Service/IncidentLifecycleService.php#L213), [resolve](../../../sif/src/Service/IncidentLifecycleService.php#L265), [dismiss](../../../sif/src/Service/IncidentLifecycleService.php#L270), [reopen](../../../sif/src/Service/IncidentLifecycleService.php#L275) | `9d0b49038e589cf7bc39553912b256f8ad0b7a1ad4377f26e8f9b25b59033914` |
| [IncidentActionRepository](../../../sif/src/Repository/IncidentActionRepository.php#L9) | [append](../../../sif/src/Repository/IncidentActionRepository.php#L16), [listForIncident](../../../sif/src/Repository/IncidentActionRepository.php#L137) | `de13baf61a27a6844cdfce3884a22171e9999a1032cdebc33584f825dbe9bd73` |

## 5. Proves i evidències

Tres SVG renderitzats amb l’estil compartit, fonts editables i hashes al manifest de fragments. Les proves de permisos i dels stubs terminals són acotades i es detallen al [registre global](../../00-governanca-documental/contrast-grafic-pagines-permisos-129-uc-2026-10-16.json). No es declaren executades totes les acceptacions del cas.

## 6. Pendents i criteri de tancament

Contrastar les branques i els callers restants, configurar i provar permisos positius/negatius per recurs, comprovar les dependències de sessió del canal, i validar el recorregut d’entorn abans de tancar. Els diagrames de casos d’ús, estats i components antics continuen amb el seu tall i límits: els tres fragments nous no equivalen a sis peces íntegrament revalidades. No hi ha regles de negoci noves ni canvis de codi en aquest lot.
