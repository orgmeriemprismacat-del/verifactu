# UC-004 · Contrast gràfic, pàgines i permisos

[Portada comuna](README.md) · [Fitxa funcional existent](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-004.md) · [UML integrat](../../../documentacio-pendent-validacio/07-uml-integrat/uc-004-cas-us-actual-final.md)

## 1. Abast i tall

`5693958af0e6f79311f35b75797d9f0b5db231cd` amb hashes LF de les fonts. `CODI_PARCIAL`. Lectura estàtica parcial, 7 superfícies HTTP relacionades. Cap evidència de desplegament. Les associacions per símbol compartit no identifiquen necessàriament la pàgina pròpia de la UC.

## 2. Correspondència funcional i UML

El command separa preview i confirmació; el builder prepara factura sense cobrament; InvoiceBeforePaymentService crida el nucli d'emissió; l'adaptador de documents retorna error documental separat si la factura ja està confirmada.

InvoiceBeforePaymentService i command existeixen, però pàgina/handler d’intranet i before-payment-document.php retornen 503 abans de l’autenticació. before-payment.php és una API interna diferenciada amb POST, HMAC i rol.

**Fragment PHP localitzat:** [InvoiceBeforePaymentCommandService::confirm()](../../../sif/src/Service/InvoiceBeforePaymentCommandService.php#L72). La seva signatura no acredita l’orquestració completa de la UC.

- classes: [SVG](uml/04-classes-contrast-grafic-2026-10-16.svg) · [font editable](uml/04-classes-contrast-grafic-2026-10-16.mmd) · `FRAGMENT_PARCIAL`.
- sequencia: [SVG](uml/05-sequencia-contrast-grafic-2026-10-16.svg) · [font editable](uml/05-sequencia-contrast-grafic-2026-10-16.mmd) · `FRAGMENT_PARCIAL`.
- activitats: [SVG](uml/06-activitats-contrast-grafic-2026-10-16.svg) · [font editable](uml/06-activitats-contrast-grafic-2026-10-16.mmd) · `FRAGMENT_PARCIAL`.

## 3. Pàgines i permisos per frontera

### sif/public/api/documents/download.php

[Codi local](../../../sif/public/api/documents/download.php) · `HTTP` · `FRONTERA_LOCAL_CONDICIONAL`.

**Associació:** Referència documental explícita, que pot correspondre a dependència compartida.

**Autenticació:** POST i HMAC intern amb timestamp, request UUID i anti-replay. Actor i rols formen part del missatge signat.

**Sessió/CSRF:** Frontera servidor-servidor HMAC. El CSRF/sessió del navegador pertany al proxy i s’ha de contrastar separadament.

**Abast/autorització:** Configuració de rols referenciada: full_read_roles, minimal_read_roles. HMAC no substitueix autorització sobre factura, inscripció, operació o ordre.

| Línia | Evidència local (presència, no prova de totes les branques) |
| --- | --- |
| [19](../../../sif/public/api/documents/download.php#L19) | `if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {` |
| [41](../../../sif/public/api/documents/download.php#L41) | `))->authenticate(` |
| [60](../../../sif/public/api/documents/download.php#L60) | `(array) ($queryConfig['full_read_roles'] ?? []),` |
| [61](../../../sif/public/api/documents/download.php#L61) | `(array) ($queryConfig['minimal_read_roles'] ?? [])` |

### sif/public/api/factures/before-payment.php

[Codi local](../../../sif/public/api/factures/before-payment.php) · `HTTP` · `FRONTERA_LOCAL_CONDICIONAL`.

**Associació:** Referència documental explícita, que pot correspondre a dependència compartida.

**Autenticació:** POST i HMAC intern amb timestamp, request UUID i anti-replay. Actor i rols formen part del missatge signat.

**Sessió/CSRF:** Frontera servidor-servidor HMAC. El CSRF/sessió del navegador pertany al proxy i s’ha de contrastar separadament.

**Abast/autorització:** Configuració de rols referenciada: write_roles. HMAC no substitueix autorització sobre factura, inscripció, operació o ordre.

| Línia | Evidència local (presència, no prova de totes les branques) |
| --- | --- |
| [32](../../../sif/public/api/factures/before-payment.php#L32) | `if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {` |
| [54](../../../sif/public/api/factures/before-payment.php#L54) | `))->authenticate(` |
| [66](../../../sif/public/api/factures/before-payment.php#L66) | `(array) ($writeConfig['write_roles'] ?? [])` |

### sif/public/api/factures/issue.php

[Codi local](../../../sif/public/api/factures/issue.php) · `HTTP` · `FRONTERA_LOCAL_CONDICIONAL`.

**Associació:** Referència documental explícita, que pot correspondre a dependència compartida.

**Autenticació:** POST i HMAC intern amb timestamp, request UUID i anti-replay. Actor i rols formen part del missatge signat.

**Sessió/CSRF:** Frontera servidor-servidor HMAC. El CSRF/sessió del navegador pertany al proxy i s’ha de contrastar separadament.

**Abast/autorització:** Configuració de rols referenciada: write_roles. HMAC no substitueix autorització sobre factura, inscripció, operació o ordre.

| Línia | Evidència local (presència, no prova de totes les branques) |
| --- | --- |
| [27](../../../sif/public/api/factures/issue.php#L27) | `if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {` |
| [49](../../../sif/public/api/factures/issue.php#L49) | `))->authenticate(` |
| [58](../../../sif/public/api/factures/issue.php#L58) | `(array) ($issueConfig['write_roles'] ?? [])` |

### intranet/alumnes-genera-factura-abans-pagar.php

[Codi local](../../../intranet/alumnes-genera-factura-abans-pagar.php) · `HTTP` · `BLOQUEJAT_503`.

**Associació:** Superfície relacionada revisada en aquest lot; la cobertura efectiva es delimita al seu estat i permisos.

**Autenticació:** No arriba a autenticació ni a mutació: resposta incondicional 503.

**Sessió/CSRF:** No aplicable al stub terminal; controls posteriors inabastables.

**Abast/autorització:** El codi posterior al retorn no acredita un circuit disponible.

| Línia | Evidència local (posterior al retorn inabastable quan pertoqui) |
| --- | --- |
| [5](../../../intranet/alumnes-genera-factura-abans-pagar.php#L5) | `http_response_code(503);` |
| [10](../../../intranet/alumnes-genera-factura-abans-pagar.php#L10) | `include("inc/comprovarSessio.php");` |

### intranet/ajax/alumnes/sifFacturaAbansPagar.php

[Codi local](../../../intranet/ajax/alumnes/sifFacturaAbansPagar.php) · `HTTP` · `BLOQUEJAT_503`.

**Associació:** Superfície relacionada revisada en aquest lot; la cobertura efectiva es delimita al seu estat i permisos.

**Autenticació:** No arriba a autenticació ni a mutació: resposta incondicional 503.

**Sessió/CSRF:** No aplicable al stub terminal; controls posteriors inabastables.

**Abast/autorització:** El codi posterior al retorn no acredita un circuit disponible.

| Línia | Evidència local (posterior al retorn inabastable quan pertoqui) |
| --- | --- |
| [5](../../../intranet/ajax/alumnes/sifFacturaAbansPagar.php#L5) | `http_response_code(503);` |
| [16](../../../intranet/ajax/alumnes/sifFacturaAbansPagar.php#L16) | `if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {` |
| [23](../../../intranet/ajax/alumnes/sifFacturaAbansPagar.php#L23) | `require_once $root . '/inc/comprovarSessio.php';` |
| [56](../../../intranet/ajax/alumnes/sifFacturaAbansPagar.php#L56) | `SifInvoiceBeforePaymentAccess::assertCsrf($_SERVER);` |

### intranet/ajax/alumnes/sifFacturaAbansPagarDocument.php

[Codi local](../../../intranet/ajax/alumnes/sifFacturaAbansPagarDocument.php) · `HTTP` · `BLOQUEJAT_503`.

**Associació:** Superfície relacionada revisada en aquest lot; la cobertura efectiva es delimita al seu estat i permisos.

**Autenticació:** No arriba a autenticació ni a mutació: resposta incondicional 503.

**Sessió/CSRF:** No aplicable al stub terminal; controls posteriors inabastables.

**Abast/autorització:** El codi posterior al retorn no acredita un circuit disponible.

| Línia | Evidència local (posterior al retorn inabastable quan pertoqui) |
| --- | --- |
| [5](../../../intranet/ajax/alumnes/sifFacturaAbansPagarDocument.php#L5) | `http_response_code(503);` |
| [17](../../../intranet/ajax/alumnes/sifFacturaAbansPagarDocument.php#L17) | `if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {` |
| [25](../../../intranet/ajax/alumnes/sifFacturaAbansPagarDocument.php#L25) | `require_once $root . '/inc/comprovarSessio.php';` |
| [59](../../../intranet/ajax/alumnes/sifFacturaAbansPagarDocument.php#L59) | `SifInvoiceBeforePaymentAccess::assertCsrf($_SERVER);` |

### sif/public/api/factures/before-payment-document.php

[Codi local](../../../sif/public/api/factures/before-payment-document.php) · `HTTP` · `BLOQUEJAT_503`.

**Associació:** Superfície relacionada revisada en aquest lot; la cobertura efectiva es delimita al seu estat i permisos.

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

## 4. Components i traça de signatures

| Font | Declaracions públiques localitzades | SHA-256-LF |
| --- | --- | --- |
| [InvoiceBeforePaymentService](../../../sif/src/Service/InvoiceBeforePaymentService.php#L7) | [issueBeforePayment](../../../sif/src/Service/InvoiceBeforePaymentService.php#L16) | `60515b7db931becd2b3e2a929c2fd244ce2c93e501255e12360f97d3fe53741a` |
| [InvoiceBeforePaymentCommandService](../../../sif/src/Service/InvoiceBeforePaymentCommandService.php#L8) | [preview](../../../sif/src/Service/InvoiceBeforePaymentCommandService.php#L20), [confirm](../../../sif/src/Service/InvoiceBeforePaymentCommandService.php#L72) | `276b58d274818f570a721a0e28bfa395a4bbe06173897cb51558ca5e1ee38117` |

## 5. Proves i evidències

Tres SVG renderitzats amb l’estil compartit, fonts editables i hashes al manifest de fragments. Les proves de permisos i dels stubs terminals són acotades i es detallen al [registre global](../../00-governanca-documental/contrast-grafic-pagines-permisos-129-uc-2026-10-16.json). No es declaren executades totes les acceptacions del cas.

## 6. Pendents i criteri de tancament

Contrastar les branques i els callers restants, configurar i provar permisos positius/negatius per recurs, comprovar les dependències de sessió del canal, i validar el recorregut d’entorn abans de tancar. Els diagrames de casos d’ús, estats i components antics continuen amb el seu tall i límits: els tres fragments nous no equivalen a sis peces íntegrament revalidades. No hi ha regles de negoci noves ni canvis de codi en aquest lot.
