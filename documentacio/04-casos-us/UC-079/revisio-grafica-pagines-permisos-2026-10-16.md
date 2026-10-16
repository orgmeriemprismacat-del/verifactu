# UC-079 · Contrast gràfic, pàgines i permisos

[Portada comuna](README.md) · [Fitxa funcional existent](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-079.md) · [UML integrat](../../../documentacio-pendent-validacio/07-uml-integrat/uc-079-comunicacio-fiscal-auditable.md)

## 1. Abast i tall

`5693958af0e6f79311f35b75797d9f0b5db231cd` amb hashes LF de les fonts. `CODI_PARCIAL`. Lectura estàtica parcial, 7 superfícies HTTP relacionades. Cap evidència de desplegament. Les associacions per símbol compartit no identifiquen necessàriament la pàgina pròpia de la UC.

## 2. Correspondència funcional i UML

La comunicació fiscal necessita productor amb destinatari i contingut autoritzats; l'outbox reserva intent i confirma resultat de transport; ni el missatge ni SENT equivalen a remissió AEAT o format electrònic acceptat.

Hi ha 7 superfícies HTTP relacionades al tall local, amb 1 tancaments incondicionals. Cal llegir cada frontera i delegació; una associació per component compartit no atribueix la pàgina a la UC.

**Fragment PHP localitzat:** [NotificationOutboxDeliveryService::claim()](../../../sif/src/Service/NotificationOutboxDeliveryService.php#L24). La seva signatura no acredita l’orquestració completa de la UC.

- classes: [SVG](uml/04-classes-contrast-grafic-2026-10-16.svg) · [font editable](uml/04-classes-contrast-grafic-2026-10-16.mmd) · `FRAGMENT_PARCIAL`.
- sequencia: [SVG](uml/05-sequencia-contrast-grafic-2026-10-16.svg) · [font editable](uml/05-sequencia-contrast-grafic-2026-10-16.mmd) · `FRAGMENT_PARCIAL`.
- activitats: [SVG](uml/06-activitats-contrast-grafic-2026-10-16.svg) · [font editable](uml/06-activitats-contrast-grafic-2026-10-16.mmd) · `FRAGMENT_PARCIAL`.

## 3. Pàgines i permisos per frontera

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

### sif/public/api/course-changes/preview.php

[Codi local](../../../sif/public/api/course-changes/preview.php) · `HTTP` · `FRONTERA_LOCAL_CONDICIONAL`.

**Associació:** referencia a component compartit; no atribueix propietat de la pagina

**Autenticació:** POST i HMAC intern amb timestamp, request UUID i anti-replay. Actor i rols formen part del missatge signat.

**Sessió/CSRF:** Frontera servidor-servidor HMAC. El CSRF/sessió del navegador pertany al proxy i s’ha de contrastar separadament.

**Abast/autorització:** Configuració de rols referenciada: write_roles. HMAC no substitueix autorització sobre factura, inscripció, operació o ordre.

| Línia | Evidència local (presència, no prova de totes les branques) |
| --- | --- |
| [20](../../../sif/public/api/course-changes/preview.php#L20) | `if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {` |
| [41](../../../sif/public/api/course-changes/preview.php#L41) | `))->authenticate(` |
| [77](../../../sif/public/api/course-changes/preview.php#L77) | `(array) ($configCourse['write_roles'] ?? [])` |

### sif/public/api/debt-claims/manage.php

[Codi local](../../../sif/public/api/debt-claims/manage.php) · `HTTP` · `BLOQUEJAT_503`.

**Associació:** referencia a component compartit; no atribueix propietat de la pagina

**Autenticació:** No arriba a autenticació ni a mutació: resposta incondicional 503.

**Sessió/CSRF:** No aplicable al stub terminal; controls posteriors inabastables.

**Abast/autorització:** El codi posterior al retorn no acredita un circuit disponible.

| Línia | Evidència local (posterior al retorn inabastable quan pertoqui) |
| --- | --- |
| [7](../../../sif/public/api/debt-claims/manage.php#L7) | `http_response_code(503);` |
| [33](../../../sif/public/api/debt-claims/manage.php#L33) | `if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {` |
| [55](../../../sif/public/api/debt-claims/manage.php#L55) | `))->authenticate(` |
| [90](../../../sif/public/api/debt-claims/manage.php#L90) | `(array) ($claimConfig['manage_roles'] ?? []),` |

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

### sif/public/api/gifts/redemption/notifications.php

[Codi local](../../../sif/public/api/gifts/redemption/notifications.php) · `HTTP` · `FRONTERA_LOCAL_CONDICIONAL`.

**Associació:** referencia a component compartit; no atribueix propietat de la pagina

**Autenticació:** POST i HMAC intern amb timestamp, request UUID i anti-replay. Actor i rols formen part del missatge signat.

**Sessió/CSRF:** Frontera servidor-servidor HMAC. El CSRF/sessió del navegador pertany al proxy i s’ha de contrastar separadament.

**Abast/autorització:** Configuració de rols referenciada: manage_roles. HMAC no substitueix autorització sobre factura, inscripció, operació o ordre.

| Línia | Evidència local (presència, no prova de totes les branques) |
| --- | --- |
| [19](../../../sif/public/api/gifts/redemption/notifications.php#L19) | `if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {` |
| [41](../../../sif/public/api/gifts/redemption/notifications.php#L41) | `))->authenticate(` |
| [58](../../../sif/public/api/gifts/redemption/notifications.php#L58) | `(array) (($config['gift_redemption'] ?? [])['manage_roles'] ?? [])` |

### sif/public/api/gifts/redemption/redeem.php

[Codi local](../../../sif/public/api/gifts/redemption/redeem.php) · `HTTP` · `FRONTERA_LOCAL_CONDICIONAL`.

**Associació:** referencia a component compartit; no atribueix propietat de la pagina

**Autenticació:** POST i HMAC intern amb timestamp, request UUID i anti-replay. Actor i rols formen part del missatge signat.

**Sessió/CSRF:** Frontera servidor-servidor HMAC. El CSRF/sessió del navegador pertany al proxy i s’ha de contrastar separadament.

**Abast/autorització:** Configuració de rols referenciada: manage_roles. HMAC no substitueix autorització sobre factura, inscripció, operació o ordre.

| Línia | Evidència local (presència, no prova de totes les branques) |
| --- | --- |
| [27](../../../sif/public/api/gifts/redemption/redeem.php#L27) | `if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {` |
| [49](../../../sif/public/api/gifts/redemption/redeem.php#L49) | `))->authenticate(` |
| [66](../../../sif/public/api/gifts/redemption/redeem.php#L66) | `(array) (($config['gift_redemption'] ?? [])['manage_roles'] ?? [])` |

### sif/public/api/gifts/reservation/notifications.php

[Codi local](../../../sif/public/api/gifts/reservation/notifications.php) · `HTTP` · `FRONTERA_LOCAL_CONDICIONAL`.

**Associació:** referencia a component compartit; no atribueix propietat de la pagina

**Autenticació:** POST i HMAC intern amb timestamp, request UUID i anti-replay. Actor i rols formen part del missatge signat.

**Sessió/CSRF:** Frontera servidor-servidor HMAC. El CSRF/sessió del navegador pertany al proxy i s’ha de contrastar separadament.

**Abast/autorització:** Rol PAYMENT_CHANNEL explícit després de HMAC. Abast i coherència del recurs al servei invocat.

| Línia | Evidència local (presència, no prova de totes les branques) |
| --- | --- |
| [22](../../../sif/public/api/gifts/reservation/notifications.php#L22) | `if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {` |
| [44](../../../sif/public/api/gifts/reservation/notifications.php#L44) | `))->authenticate(` |

## 4. Components i traça de signatures

| Font | Declaracions públiques localitzades | SHA-256-LF |
| --- | --- | --- |
| [NotificationOutboxDeliveryService](../../../sif/src/Service/NotificationOutboxDeliveryService.php#L18) | [claim](../../../sif/src/Service/NotificationOutboxDeliveryService.php#L24), [cancelPending](../../../sif/src/Service/NotificationOutboxDeliveryService.php#L221), [complete](../../../sif/src/Service/NotificationOutboxDeliveryService.php#L351) | `72c32b04f084e5498e6aa767ccb6312169d48cb77f3290bd2612497d12d16284` |
| [NotificationOutboxRepository](../../../sif/src/Repository/NotificationOutboxRepository.php#L8) | [enqueue](../../../sif/src/Repository/NotificationOutboxRepository.php#L14), [findByIdempotencyKey](../../../sif/src/Repository/NotificationOutboxRepository.php#L105) | `8e4e075e9d69f28a2101af0d26bad55101882564c0106ab72da6cfd8554abb6b` |

## 5. Proves i evidències

Tres SVG renderitzats amb l’estil compartit, fonts editables i hashes al manifest de fragments. Les proves de permisos i dels stubs terminals són acotades i es detallen al [registre global](../../00-governanca-documental/contrast-grafic-pagines-permisos-129-uc-2026-10-16.json). No es declaren executades totes les acceptacions del cas.

## 6. Pendents i criteri de tancament

Contrastar les branques i els callers restants, configurar i provar permisos positius/negatius per recurs, comprovar les dependències de sessió del canal, i validar el recorregut d’entorn abans de tancar. Els diagrames de casos d’ús, estats i components antics continuen amb el seu tall i límits: els tres fragments nous no equivalen a sis peces íntegrament revalidades. No hi ha regles de negoci noves ni canvis de codi en aquest lot.
