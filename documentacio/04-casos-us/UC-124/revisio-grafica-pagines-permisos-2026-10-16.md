# UC-124 · Contrast gràfic, pàgines i permisos

[Portada comuna](README.md) · [Fitxa funcional existent](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-124.md) · [UML integrat](../../../documentacio-pendent-validacio/07-uml-integrat/uc-124-reconciliar-acces-certificat-baixa-deute.md)

## 1. Abast i tall

`5693958af0e6f79311f35b75797d9f0b5db231cd` amb hashes LF de les fonts. `CODI_PARCIAL`. Lectura estàtica parcial, 2 superfícies HTTP relacionades. Cap evidència de desplegament. Les associacions per símbol compartit no identifiquen necessàriament la pàgina pròpia de la UC.

## 2. Correspondència funcional i UML

El lector econòmic resol inscripcions/factures/fons i el writer d'estats registra transicions; aplicar regla de Moodle/certificat segons deute, baixa i pagador de grup necessita contracte i adaptador acadèmic propis.

Hi ha 2 superfícies HTTP relacionades al tall local, amb 0 tancaments incondicionals. Cal llegir cada frontera i delegació; una associació per component compartit no atribueix la pàgina a la UC.

**Fragment PHP localitzat:** [StudentEconomicReadService::view()](../../../sif/src/Service/StudentEconomicReadService.php#L22). La seva signatura no acredita l’orquestració completa de la UC.

- classes: [SVG](uml/04-classes-contrast-grafic-2026-10-16.svg) · [font editable](uml/04-classes-contrast-grafic-2026-10-16.mmd) · `FRAGMENT_PARCIAL`.
- sequencia: [SVG](uml/05-sequencia-contrast-grafic-2026-10-16.svg) · [font editable](uml/05-sequencia-contrast-grafic-2026-10-16.mmd) · `FRAGMENT_PARCIAL`.
- activitats: [SVG](uml/06-activitats-contrast-grafic-2026-10-16.svg) · [font editable](uml/06-activitats-contrast-grafic-2026-10-16.mmd) · `FRAGMENT_PARCIAL`.

## 3. Pàgines i permisos per frontera

### sif/public/api/enrollment-cancellations/manage.php

[Codi local](../../../sif/public/api/enrollment-cancellations/manage.php) · `HTTP` · `FRONTERA_LOCAL_CONDICIONAL`.

**Associació:** referencia a component compartit; no atribueix propietat de la pagina

**Autenticació:** POST i HMAC intern amb timestamp, request UUID i anti-replay. Actor i rols formen part del missatge signat.

**Sessió/CSRF:** Frontera servidor-servidor HMAC. El CSRF/sessió del navegador pertany al proxy i s’ha de contrastar separadament.

**Abast/autorització:** Configuració de rols referenciada: manage_roles. HMAC no substitueix autorització sobre factura, inscripció, operació o ordre.

| Línia | Evidència local (presència, no prova de totes les branques) |
| --- | --- |
| [42](../../../sif/public/api/enrollment-cancellations/manage.php#L42) | `if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {` |
| [67](../../../sif/public/api/enrollment-cancellations/manage.php#L67) | `))->authenticate(` |
| [88](../../../sif/public/api/enrollment-cancellations/manage.php#L88) | `$cancellationConfig['manage_roles'] ?? []` |
| [106](../../../sif/public/api/enrollment-cancellations/manage.php#L106) | `assertCancellationRole(` |
| [136](../../../sif/public/api/enrollment-cancellations/manage.php#L136) | `assertCancellationRole($actor, $manageRoles, 'manage');` |
| [312](../../../sif/public/api/enrollment-cancellations/manage.php#L312) | `function assertCancellationRole(` |

### sif/public/api/students/economics.php

[Codi local](../../../sif/public/api/students/economics.php) · `HTTP` · `FRONTERA_LOCAL_CONDICIONAL`.

**Associació:** referencia a component compartit; no atribueix propietat de la pagina

**Autenticació:** POST i HMAC intern amb timestamp, request UUID i anti-replay. Actor i rols formen part del missatge signat.

**Sessió/CSRF:** Frontera servidor-servidor HMAC. El CSRF/sessió del navegador pertany al proxy i s’ha de contrastar separadament.

**Abast/autorització:** Configuració de rols referenciada: full_read_roles, minimal_read_roles. HMAC no substitueix autorització sobre factura, inscripció, operació o ordre.

| Línia | Evidència local (presència, no prova de totes les branques) |
| --- | --- |
| [25](../../../sif/public/api/students/economics.php#L25) | `if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {` |
| [54](../../../sif/public/api/students/economics.php#L54) | `$actor = $authenticator->authenticate(` |
| [80](../../../sif/public/api/students/economics.php#L80) | `(array) ($queryConfig['full_read_roles'] ?? []),` |
| [81](../../../sif/public/api/students/economics.php#L81) | `(array) ($queryConfig['minimal_read_roles'] ?? [])` |

## 4. Components i traça de signatures

| Font | Declaracions públiques localitzades | SHA-256-LF |
| --- | --- | --- |
| [AcademicEconomicStateEventRepository](../../../sif/src/Repository/AcademicEconomicStateEventRepository.php#L8) | [append](../../../sif/src/Repository/AcademicEconomicStateEventRepository.php#L14) | `f85b55e4c573b83a5e1a03d1d50eace09745c74d6002f11784da707eb37222ce` |
| [StudentEconomicReadService](../../../sif/src/Service/StudentEconomicReadService.php#L10) | [view](../../../sif/src/Service/StudentEconomicReadService.php#L22) | `bb48cf7fec0e85416604015a970b10f30f95dce156198b0f55a909c21a70a885` |

## 5. Proves i evidències

Tres SVG renderitzats amb l’estil compartit, fonts editables i hashes al manifest de fragments. Les proves de permisos i dels stubs terminals són acotades i es detallen al [registre global](../../00-governanca-documental/contrast-grafic-pagines-permisos-129-uc-2026-10-16.json). No es declaren executades totes les acceptacions del cas.

## 6. Pendents i criteri de tancament

Contrastar les branques i els callers restants, configurar i provar permisos positius/negatius per recurs, comprovar les dependències de sessió del canal, i validar el recorregut d’entorn abans de tancar. Els diagrames de casos d’ús, estats i components antics continuen amb el seu tall i límits: els tres fragments nous no equivalen a sis peces íntegrament revalidades. No hi ha regles de negoci noves ni canvis de codi en aquest lot.
