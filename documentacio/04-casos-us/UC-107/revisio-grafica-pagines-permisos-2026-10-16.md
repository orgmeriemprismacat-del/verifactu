# UC-107 · Contrast gràfic, pàgines i permisos

[Portada comuna](README.md) · [Fitxa funcional existent](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-107.md) · [UML integrat](../../../documentacio-pendent-validacio/07-uml-integrat/uc-107-detectar-inscripcio-duplicada.md)

## 1. Abast i tall

`5693958af0e6f79311f35b75797d9f0b5db231cd` amb hashes LF de les fonts. `DISSENY_PARCIAL`. Lectura estàtica parcial, 7 superfícies HTTP relacionades. Cap evidència de desplegament. Les associacions per símbol compartit no identifiquen necessàriament la pàgina pròpia de la UC.

## 2. Correspondència funcional i UML

Definir identitat persona/producte/edició, bloquejar abans de generar efectes i recuperar doble POST és el flux requerit; idempotència per la mateixa DS_ORDER no cobreix dues ordres diferents.

inscripcioDuplicada.php accepta GET/POST i consulta DNI/curs/edició, sense autorització ni CSRF localitzats al handler; pot retornar ID i invoca num_rows() com a mètode. No aporta lock/unicitat per dues DS_ORDER diferents. És una bretxa documental i de codi pendent, no un flux corregit.

**Fragment PHP localitzat:** [RedsysPaymentIntentService::create()](../../../sif/src/Service/RedsysPaymentIntentService.php#L21). La seva signatura no acredita l’orquestració completa de la UC.

- classes: [SVG](uml/04-classes-contrast-grafic-2026-10-16.svg) · [font editable](uml/04-classes-contrast-grafic-2026-10-16.mmd) · `SUPORT_PHP_I_LIMITS_FINAL`.
- sequencia: [SVG](uml/05-sequencia-contrast-grafic-2026-10-16.svg) · [font editable](uml/05-sequencia-contrast-grafic-2026-10-16.mmd) · `SUPORT_PHP_I_LIMITS_FINAL`.
- activitats: [SVG](uml/06-activitats-contrast-grafic-2026-10-16.svg) · [font editable](uml/06-activitats-contrast-grafic-2026-10-16.mmd) · `SUPORT_PHP_I_LIMITS_FINAL`.

## 3. Pàgines i permisos per frontera

### sif/public/api/redsys/course-intent.php

[Codi local](../../../sif/public/api/redsys/course-intent.php) · `HTTP` · `FRONTERA_LOCAL_CONDICIONAL`.

**Associació:** referencia a component compartit; no atribueix propietat de la pagina

**Autenticació:** POST i HMAC intern amb timestamp, request UUID i anti-replay. Actor i rols formen part del missatge signat.

**Sessió/CSRF:** Frontera servidor-servidor HMAC. El CSRF/sessió del navegador pertany al proxy i s’ha de contrastar separadament.

**Abast/autorització:** Rol PAYMENT_CHANNEL explícit després de HMAC. Abast i coherència del recurs al servei invocat.

| Línia | Evidència local (presència, no prova de totes les branques) |
| --- | --- |
| [28](../../../sif/public/api/redsys/course-intent.php#L28) | `if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {` |
| [51](../../../sif/public/api/redsys/course-intent.php#L51) | `))->authenticate(` |

### sif/public/api/redsys/gift-intent.php

[Codi local](../../../sif/public/api/redsys/gift-intent.php) · `HTTP` · `FRONTERA_LOCAL_CONDICIONAL`.

**Associació:** referencia a component compartit; no atribueix propietat de la pagina

**Autenticació:** POST i HMAC intern amb timestamp, request UUID i anti-replay. Actor i rols formen part del missatge signat.

**Sessió/CSRF:** Frontera servidor-servidor HMAC. El CSRF/sessió del navegador pertany al proxy i s’ha de contrastar separadament.

**Abast/autorització:** Rol PAYMENT_CHANNEL explícit després de HMAC. Abast i coherència del recurs al servei invocat.

| Línia | Evidència local (presència, no prova de totes les branques) |
| --- | --- |
| [21](../../../sif/public/api/redsys/gift-intent.php#L21) | `if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {` |
| [44](../../../sif/public/api/redsys/gift-intent.php#L44) | `))->authenticate(` |

### sif/public/api/redsys/group-intent.php

[Codi local](../../../sif/public/api/redsys/group-intent.php) · `HTTP` · `FRONTERA_LOCAL_CONDICIONAL`.

**Associació:** referencia a component compartit; no atribueix propietat de la pagina

**Autenticació:** POST i HMAC intern amb timestamp, request UUID i anti-replay. Actor i rols formen part del missatge signat.

**Sessió/CSRF:** Frontera servidor-servidor HMAC. El CSRF/sessió del navegador pertany al proxy i s’ha de contrastar separadament.

**Abast/autorització:** Rol PAYMENT_CHANNEL explícit després de HMAC. Abast i coherència del recurs al servei invocat.

| Línia | Evidència local (presència, no prova de totes les branques) |
| --- | --- |
| [23](../../../sif/public/api/redsys/group-intent.php#L23) | `if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {` |
| [46](../../../sif/public/api/redsys/group-intent.php#L46) | `))->authenticate(` |

### sif/public/api/redsys/intents/create.php

[Codi local](../../../sif/public/api/redsys/intents/create.php) · `HTTP` · `FRONTERA_LOCAL_CONDICIONAL`.

**Associació:** referencia a component compartit; no atribueix propietat de la pagina

**Autenticació:** POST i HMAC intern amb timestamp, request UUID i anti-replay. Actor i rols formen part del missatge signat.

**Sessió/CSRF:** Frontera servidor-servidor HMAC. El CSRF/sessió del navegador pertany al proxy i s’ha de contrastar separadament.

**Abast/autorització:** Configuració de rols referenciada: intent_create_roles. HMAC no substitueix autorització sobre factura, inscripció, operació o ordre.

| Línia | Evidència local (presència, no prova de totes les branques) |
| --- | --- |
| [19](../../../sif/public/api/redsys/intents/create.php#L19) | `if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {` |
| [41](../../../sif/public/api/redsys/intents/create.php#L41) | `))->authenticate(` |
| [59](../../../sif/public/api/redsys/intents/create.php#L59) | `(array) ($config['redsys']['intent_create_roles'] ?? [])` |

### web/ajax/inscripcioDuplicada.php

[Codi local](../../../web/ajax/inscripcioDuplicada.php) · `HTTP` · `FRONTERA_LOCAL_CONDICIONAL`.

**Associació:** Superfície relacionada revisada en aquest lot; la cobertura efectiva es delimita al seu estat i permisos.

**Autenticació:** Accepta POST i GET. En aquest fitxer no hi ha autenticació, sessió, rol ni comprovació CSRF.

**Sessió/CSRF:** No localitzat al handler. És una consulta pública per DNI/producte/edició i pot retornar ID.

**Abast/autorització:** SELECT no és exclusió concurrent ni autorització del titular. num_rows() usat com a mètode requereix correcció/verificació de runtime, fora d’aquest lot documental.

| Línia | Evidència local (presència, no prova de totes les branques) |
| --- | --- |
| [3](../../../web/ajax/inscripcioDuplicada.php#L3) | `$requestMethod = $_SERVER['REQUEST_METHOD'] ?? 'GET';` |

### web/ajax/enviarInscripcio.php

[Codi local](../../../web/ajax/enviarInscripcio.php) · `HTTP` · `FRONTERA_LOCAL_CONDICIONAL`.

**Associació:** Superfície relacionada revisada en aquest lot; la cobertura efectiva es delimita al seu estat i permisos.

**Autenticació:** Canal WEB: cal distingir entrada pública, token de checkout i gates d’entorn. No s’infereix un rol d’intranet.

**Sessió/CSRF:** Comprovacions específiques del handler/confirmació citades a sota; no es generalitzen a totes les pàgines WEB.

**Abast/autorització:** Les superfícies públiques i components compartits no acrediten que la variant comercial tingui un camí complet habilitat.

| Línia | Evidència local (presència, no prova de totes les branques) |
| --- | --- |
| [16](../../../web/ajax/enviarInscripcio.php#L16) | `if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {` |
| [228](../../../web/ajax/enviarInscripcio.php#L228) | `http_response_code(503);` |
| [240](../../../web/ajax/enviarInscripcio.php#L240) | `http_response_code(503);` |

### web/ajax/enviarInscripcioPack.php

[Codi local](../../../web/ajax/enviarInscripcioPack.php) · `HTTP` · `FRONTERA_LOCAL_CONDICIONAL`.

**Associació:** Superfície relacionada revisada en aquest lot; la cobertura efectiva es delimita al seu estat i permisos.

**Autenticació:** Canal WEB: cal distingir entrada pública, token de checkout i gates d’entorn. No s’infereix un rol d’intranet.

**Sessió/CSRF:** Comprovacions específiques del handler/confirmació citades a sota; no es generalitzen a totes les pàgines WEB.

**Abast/autorització:** Les superfícies públiques i components compartits no acrediten que la variant comercial tingui un camí complet habilitat.

| Línia | Evidència local (presència, no prova de totes les branques) |
| --- | --- |
| [55](../../../web/ajax/enviarInscripcioPack.php#L55) | `if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {` |
| [63](../../../web/ajax/enviarInscripcioPack.php#L63) | `PublicWebMutationAuthorization::assertSameOriginAjax();` |
| [161](../../../web/ajax/enviarInscripcioPack.php#L161) | `else if (!hash_equals($existingHash, $currentHash)) {` |
| [183](../../../web/ajax/enviarInscripcioPack.php#L183) | `if ($existingHash === null &#124;&#124; !hash_equals($existingHash, $requestHash)) {` |

## 4. Components i traça de signatures

| Font | Declaracions públiques localitzades | SHA-256-LF |
| --- | --- | --- |
| [RedsysPaymentIntentService](../../../sif/src/Service/RedsysPaymentIntentService.php#L9) | [create](../../../sif/src/Service/RedsysPaymentIntentService.php#L21) | `f81244d3a9b924667e48c1b13e7ed2c91ac85090e0703b62e100298cd8f7dbee` |

## 5. Proves i evidències

Tres SVG renderitzats amb l’estil compartit, fonts editables i hashes al manifest de fragments. Les proves de permisos i dels stubs terminals són acotades i es detallen al [registre global](../../00-governanca-documental/contrast-grafic-pagines-permisos-129-uc-2026-10-16.json). No es declaren executades totes les acceptacions del cas.

## 6. Pendents i criteri de tancament

Contrastar les branques i els callers restants, configurar i provar permisos positius/negatius per recurs, comprovar les dependències de sessió del canal, i validar el recorregut d’entorn abans de tancar. Els diagrames de casos d’ús, estats i components antics continuen amb el seu tall i límits: els tres fragments nous no equivalen a sis peces íntegrament revalidades. No hi ha regles de negoci noves ni canvis de codi en aquest lot.
