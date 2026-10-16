# UC-049 · Contrast gràfic, pàgines i permisos

[Portada comuna](README.md) · [Fitxa funcional existent](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-049.md) · [UML integrat](../../../documentacio-pendent-validacio/07-uml-integrat/uc-049-enviar-factura-document-avis-correu.md)

## 1. Abast i tall

`5693958af0e6f79311f35b75797d9f0b5db231cd` amb hashes LF de les fonts. `CODI_PARCIAL`. Lectura estàtica parcial, 5 superfícies HTTP relacionades. Cap evidència de desplegament. Les associacions per símbol compartit no identifiquen necessàriament la pàgina pròpia de la UC.

## 2. Correspondència funcional i UML

El productor tria destinatari/document/plantilla autoritzats; l'outbox persisteix l'ordre; claim reserva intent, el transport extern envia i complete confirma resultat. La classe de delivery no tria ni autoritza el contingut per si sola.

Hi ha 5 superfícies HTTP relacionades al tall local, amb 2 tancaments incondicionals. Cal llegir cada frontera i delegació; una associació per component compartit no atribueix la pàgina a la UC.

**Fragment PHP localitzat:** [NotificationOutboxDeliveryService::claim()](../../../sif/src/Service/NotificationOutboxDeliveryService.php#L24). La seva signatura no acredita l’orquestració completa de la UC.

- classes: [SVG](uml/04-classes-contrast-grafic-2026-10-16.svg) · [font editable](uml/04-classes-contrast-grafic-2026-10-16.mmd) · `FRAGMENT_PARCIAL`.
- sequencia: [SVG](uml/05-sequencia-contrast-grafic-2026-10-16.svg) · [font editable](uml/05-sequencia-contrast-grafic-2026-10-16.mmd) · `FRAGMENT_PARCIAL`.
- activitats: [SVG](uml/06-activitats-contrast-grafic-2026-10-16.svg) · [font editable](uml/06-activitats-contrast-grafic-2026-10-16.mmd) · `FRAGMENT_PARCIAL`.

## 3. Pàgines i permisos per frontera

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

### sif/public/api/documents/download.php

[Codi local](../../../sif/public/api/documents/download.php) · `HTTP` · `FRONTERA_LOCAL_CONDICIONAL`.

**Associació:** referencia a component compartit; no atribueix propietat de la pagina

**Autenticació:** POST i HMAC intern amb timestamp, request UUID i anti-replay. Actor i rols formen part del missatge signat.

**Sessió/CSRF:** Frontera servidor-servidor HMAC. El CSRF/sessió del navegador pertany al proxy i s’ha de contrastar separadament.

**Abast/autorització:** Configuració de rols referenciada: full_read_roles, minimal_read_roles. HMAC no substitueix autorització sobre factura, inscripció, operació o ordre.

| Línia | Evidència local (presència, no prova de totes les branques) |
| --- | --- |
| [19](../../../sif/public/api/documents/download.php#L19) | `if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {` |
| [41](../../../sif/public/api/documents/download.php#L41) | `))->authenticate(` |
| [60](../../../sif/public/api/documents/download.php#L60) | `(array) ($queryConfig['full_read_roles'] ?? []),` |
| [61](../../../sif/public/api/documents/download.php#L61) | `(array) ($queryConfig['minimal_read_roles'] ?? [])` |

### sif/public/api/factures/before-payment-document.php

[Codi local](../../../sif/public/api/factures/before-payment-document.php) · `HTTP` · `BLOQUEJAT_503`.

**Associació:** referencia a component compartit; no atribueix propietat de la pagina

**Autenticació:** No arriba a autenticació ni a mutació: resposta incondicional 503.

**Sessió/CSRF:** No aplicable al stub terminal; controls posteriors inabastables.

**Abast/autorització:** El codi posterior al retorn no acredita un circuit disponible.

| Línia | Evidència local (posterior al retorn inabastable quan pertoqui) |
| --- | --- |
| [5](../../../sif/public/api/factures/before-payment-document.php#L5) | `http_response_code(503);` |
| [31](../../../sif/public/api/factures/before-payment-document.php#L31) | `if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {` |
| [53](../../../sif/public/api/factures/before-payment-document.php#L53) | `))->authenticate(` |
| [65](../../../sif/public/api/factures/before-payment-document.php#L65) | `(array) ($writeConfig['write_roles'] ?? [])` |
| [144](../../../sif/public/api/factures/before-payment-document.php#L144) | `if (!hash_equals(` |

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
| [InvoiceDocumentAccessService](../../../sif/src/Service/InvoiceDocumentAccessService.php#L11) | [download](../../../sif/src/Service/InvoiceDocumentAccessService.php#L23) | `6106e38b51b93d4b4c8d56693726ae18e61e6a53b92677e996f7916d29e6f026` |

## 5. Proves i evidències

Tres SVG renderitzats amb l’estil compartit, fonts editables i hashes al manifest de fragments. Les proves de permisos i dels stubs terminals són acotades i es detallen al [registre global](../../00-governanca-documental/contrast-grafic-pagines-permisos-129-uc-2026-10-16.json). No es declaren executades totes les acceptacions del cas.

## 6. Pendents i criteri de tancament

Contrastar les branques i els callers restants, configurar i provar permisos positius/negatius per recurs, comprovar les dependències de sessió del canal, i validar el recorregut d’entorn abans de tancar. Els diagrames de casos d’ús, estats i components antics continuen amb el seu tall i límits: els tres fragments nous no equivalen a sis peces íntegrament revalidades. No hi ha regles de negoci noves ni canvis de codi en aquest lot.
