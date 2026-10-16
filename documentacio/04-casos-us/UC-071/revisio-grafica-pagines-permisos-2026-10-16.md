# UC-071 · Contrast gràfic, pàgines i permisos

[Portada comuna](README.md) · [Fitxa funcional existent](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-071.md) · [UML integrat](../../../documentacio-pendent-validacio/07-uml-integrat/uc-071-registrar-canvi-curs-complet.md)

## 1. Abast i tall

`5693958af0e6f79311f35b75797d9f0b5db231cd` amb hashes LF de les fonts. `CODI_PARCIAL`. Lectura estàtica parcial, 2 superfícies HTTP relacionades. Cap evidència de desplegament. Les associacions per símbol compartit no identifiquen necessàriament la pàgina pròpia de la UC.

## 2. Correspondència funcional i UML

El command compara fingerprint i procedència de fons, bloqueja factura múltiple/estat ambigu i coordina phases; els executors econòmics i el binding al destí han de completar-se abans de declarar el canvi íntegre.

Hi ha 2 superfícies HTTP relacionades al tall local, amb 0 tancaments incondicionals. Cal llegir cada frontera i delegació; una associació per component compartit no atribueix la pàgina a la UC.

**Fragment PHP localitzat:** [CourseChangeCommandService::confirm()](../../../sif/src/Service/CourseChangeCommandService.php#L40). La seva signatura no acredita l’orquestració completa de la UC.

- classes: [SVG](uml/04-classes-contrast-grafic-2026-10-16.svg) · [font editable](uml/04-classes-contrast-grafic-2026-10-16.mmd) · `FRAGMENT_PARCIAL`.
- sequencia: [SVG](uml/05-sequencia-contrast-grafic-2026-10-16.svg) · [font editable](uml/05-sequencia-contrast-grafic-2026-10-16.mmd) · `FRAGMENT_PARCIAL`.
- activitats: [SVG](uml/06-activitats-contrast-grafic-2026-10-16.svg) · [font editable](uml/06-activitats-contrast-grafic-2026-10-16.mmd) · `FRAGMENT_PARCIAL`.

## 3. Pàgines i permisos per frontera

### sif/public/api/course-changes/preview.php

[Codi local](../../../sif/public/api/course-changes/preview.php) · `HTTP` · `FRONTERA_LOCAL_CONDICIONAL`.

**Associació:** Referència documental explícita, que pot correspondre a dependència compartida.

**Autenticació:** POST i HMAC intern amb timestamp, request UUID i anti-replay. Actor i rols formen part del missatge signat.

**Sessió/CSRF:** Frontera servidor-servidor HMAC. El CSRF/sessió del navegador pertany al proxy i s’ha de contrastar separadament.

**Abast/autorització:** Configuració de rols referenciada: write_roles. HMAC no substitueix autorització sobre factura, inscripció, operació o ordre.

| Línia | Evidència local (presència, no prova de totes les branques) |
| --- | --- |
| [20](../../../sif/public/api/course-changes/preview.php#L20) | `if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {` |
| [41](../../../sif/public/api/course-changes/preview.php#L41) | `))->authenticate(` |
| [77](../../../sif/public/api/course-changes/preview.php#L77) | `(array) ($configCourse['write_roles'] ?? [])` |

### sif/public/api/course-changes/manage.php

[Codi local](../../../sif/public/api/course-changes/manage.php) · `HTTP` · `FRONTERA_LOCAL_CONDICIONAL`.

**Associació:** referencia a component compartit; no atribueix propietat de la pagina

**Autenticació:** POST i HMAC intern amb timestamp, request UUID i anti-replay. Actor i rols formen part del missatge signat.

**Sessió/CSRF:** Frontera servidor-servidor HMAC. El CSRF/sessió del navegador pertany al proxy i s’ha de contrastar separadament.

**Abast/autorització:** Configuració de rols referenciada: write_roles. HMAC no substitueix autorització sobre factura, inscripció, operació o ordre.

| Línia | Evidència local (presència, no prova de totes les branques) |
| --- | --- |
| [40](../../../sif/public/api/course-changes/manage.php#L40) | `if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {` |
| [62](../../../sif/public/api/course-changes/manage.php#L62) | `))->authenticate(` |
| [116](../../../sif/public/api/course-changes/manage.php#L116) | `(array) (($config['course_change'] ?? [])['write_roles'] ?? []),` |

## 4. Components i traça de signatures

| Font | Declaracions públiques localitzades | SHA-256-LF |
| --- | --- | --- |
| [CourseChangeCommandService](../../../sif/src/Service/CourseChangeCommandService.php#L9) | [preview](../../../sif/src/Service/CourseChangeCommandService.php#L23), [confirm](../../../sif/src/Service/CourseChangeCommandService.php#L40), [completeFiscal](../../../sif/src/Service/CourseChangeCommandService.php#L229), [completeEconomic](../../../sif/src/Service/CourseChangeCommandService.php#L500), [completeAcademic](../../../sif/src/Service/CourseChangeCommandService.php#L523), [status](../../../sif/src/Service/CourseChangeCommandService.php#L628) | `7f33351cf26a384b0a69808a0b02a418ac7943e0cacc1788e122c926c0ce6f3f` |
| [CourseChangeEconomicExecutionService](../../../sif/src/Service/CourseChangeEconomicExecutionService.php#L10) | [execute](../../../sif/src/Service/CourseChangeEconomicExecutionService.php#L24) | `c8d7efc3b8649ac4a9a791ace5353b4e98fa47f0f26276c0471d925b64a08f36` |

## 5. Proves i evidències

Tres SVG renderitzats amb l’estil compartit, fonts editables i hashes al manifest de fragments. Les proves de permisos i dels stubs terminals són acotades i es detallen al [registre global](../../00-governanca-documental/contrast-grafic-pagines-permisos-129-uc-2026-10-16.json). No es declaren executades totes les acceptacions del cas.

## 6. Pendents i criteri de tancament

Contrastar les branques i els callers restants, configurar i provar permisos positius/negatius per recurs, comprovar les dependències de sessió del canal, i validar el recorregut d’entorn abans de tancar. Els diagrames de casos d’ús, estats i components antics continuen amb el seu tall i límits: els tres fragments nous no equivalen a sis peces íntegrament revalidades. No hi ha regles de negoci noves ni canvis de codi en aquest lot.
