# UC-062 · Contrast gràfic, pàgines i permisos

[Portada comuna](README.md) · [Fitxa funcional existent](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-062.md) · [UML integrat](../../../documentacio-pendent-validacio/07-uml-integrat/uc-062-iniciar-factura-cobrament-intranet.md)

## 1. Abast i tall

`5693958af0e6f79311f35b75797d9f0b5db231cd` amb hashes LF de les fonts. `CODI_PARCIAL`. Lectura estàtica parcial, 9 superfícies HTTP relacionades. Cap evidència de desplegament. Les associacions per símbol compartit no identifiquen necessàriament la pàgina pròpia de la UC.

## 2. Correspondència funcional i UML

L'adaptador ha de resoldre actor i seleccionar ordre concreta; els commands d'emissió i el gateway de pagaments tenen contractes diferents; verificar cada caller abans d'afirmar cutover complet de la intranet.

Hi ha 9 superfícies HTTP relacionades al tall local, amb 5 tancaments incondicionals. Cal llegir cada frontera i delegació; una associació per component compartit no atribueix la pàgina a la UC.

**Fragment PHP localitzat:** [InvoiceBeforePaymentCommandService::confirm()](../../../sif/src/Service/InvoiceBeforePaymentCommandService.php#L72). La seva signatura no acredita l’orquestració completa de la UC.

- classes: [SVG](uml/04-classes-contrast-grafic-2026-10-16.svg) · [font editable](uml/04-classes-contrast-grafic-2026-10-16.mmd) · `FRAGMENT_PARCIAL`.
- sequencia: [SVG](uml/05-sequencia-contrast-grafic-2026-10-16.svg) · [font editable](uml/05-sequencia-contrast-grafic-2026-10-16.mmd) · `FRAGMENT_PARCIAL`.
- activitats: [SVG](uml/06-activitats-contrast-grafic-2026-10-16.svg) · [font editable](uml/06-activitats-contrast-grafic-2026-10-16.mmd) · `FRAGMENT_PARCIAL`.

## 3. Pàgines i permisos per frontera

### sif/public/api/payments/register.php

[Codi local](../../../sif/public/api/payments/register.php) · `HTTP` · `FRONTERA_LOCAL_CONDICIONAL`.

**Associació:** Referència documental explícita, que pot correspondre a dependència compartida.

**Autenticació:** POST i HMAC intern amb timestamp, request UUID i anti-replay. Actor i rols formen part del missatge signat.

**Sessió/CSRF:** Frontera servidor-servidor HMAC. El CSRF/sessió del navegador pertany al proxy i s’ha de contrastar separadament.

**Abast/autorització:** Configuració de rols referenciada: write_roles. HMAC no substitueix autorització sobre factura, inscripció, operació o ordre.

| Línia | Evidència local (presència, no prova de totes les branques) |
| --- | --- |
| [29](../../../sif/public/api/payments/register.php#L29) | `if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {` |
| [53](../../../sif/public/api/payments/register.php#L53) | `))->authenticate(` |
| [93](../../../sif/public/api/payments/register.php#L93) | `(array) ($config['payments']['write_roles'] ?? [])` |

### sif/public/api/claim-payments/register.php

[Codi local](../../../sif/public/api/claim-payments/register.php) · `HTTP` · `BLOQUEJAT_503`.

**Associació:** referencia a component compartit; no atribueix propietat de la pagina

**Autenticació:** No arriba a autenticació ni a mutació: resposta incondicional 503.

**Sessió/CSRF:** No aplicable al stub terminal; controls posteriors inabastables.

**Abast/autorització:** El codi posterior al retorn no acredita un circuit disponible.

| Línia | Evidència local (posterior al retorn inabastable quan pertoqui) |
| --- | --- |
| [6](../../../sif/public/api/claim-payments/register.php#L6) | `http_response_code(503);` |
| [43](../../../sif/public/api/claim-payments/register.php#L43) | `if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {` |
| [65](../../../sif/public/api/claim-payments/register.php#L65) | `))->authenticate(` |
| [78](../../../sif/public/api/claim-payments/register.php#L78) | `$manageRoles = (array) ($claimConfig['manage_roles'] ?? []);` |
| [308](../../../sif/public/api/claim-payments/register.php#L308) | `(array) ($debtClaimConfig['manage_roles'] ?? [])` |

### sif/public/api/credits/apply.php

[Codi local](../../../sif/public/api/credits/apply.php) · `HTTP` · `FRONTERA_LOCAL_CONDICIONAL`.

**Associació:** referencia a component compartit; no atribueix propietat de la pagina

**Autenticació:** POST i HMAC intern amb timestamp, request UUID i anti-replay. Actor i rols formen part del missatge signat.

**Sessió/CSRF:** Frontera servidor-servidor HMAC. El CSRF/sessió del navegador pertany al proxy i s’ha de contrastar separadament.

**Abast/autorització:** Configuració de rols referenciada: write_roles. HMAC no substitueix autorització sobre factura, inscripció, operació o ordre.

| Línia | Evidència local (presència, no prova de totes les branques) |
| --- | --- |
| [28](../../../sif/public/api/credits/apply.php#L28) | `if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {` |
| [50](../../../sif/public/api/credits/apply.php#L50) | `))->authenticate(` |
| [62](../../../sif/public/api/credits/apply.php#L62) | `(array) (($config['payments']['write_roles'] ?? []))` |

### sif/public/api/factures/before-payment.php

[Codi local](../../../sif/public/api/factures/before-payment.php) · `HTTP` · `FRONTERA_LOCAL_CONDICIONAL`.

**Associació:** referencia a component compartit; no atribueix propietat de la pagina

**Autenticació:** POST i HMAC intern amb timestamp, request UUID i anti-replay. Actor i rols formen part del missatge signat.

**Sessió/CSRF:** Frontera servidor-servidor HMAC. El CSRF/sessió del navegador pertany al proxy i s’ha de contrastar separadament.

**Abast/autorització:** Configuració de rols referenciada: write_roles. HMAC no substitueix autorització sobre factura, inscripció, operació o ordre.

| Línia | Evidència local (presència, no prova de totes les branques) |
| --- | --- |
| [32](../../../sif/public/api/factures/before-payment.php#L32) | `if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {` |
| [54](../../../sif/public/api/factures/before-payment.php#L54) | `))->authenticate(` |
| [66](../../../sif/public/api/factures/before-payment.php#L66) | `(array) ($writeConfig['write_roles'] ?? [])` |

### sif/public/api/payments/bank-receipt.php

[Codi local](../../../sif/public/api/payments/bank-receipt.php) · `HTTP` · `FRONTERA_LOCAL_CONDICIONAL`.

**Associació:** referencia a component compartit; no atribueix propietat de la pagina

**Autenticació:** POST i HMAC intern amb timestamp, request UUID i anti-replay. Actor i rols formen part del missatge signat.

**Sessió/CSRF:** Frontera servidor-servidor HMAC. El CSRF/sessió del navegador pertany al proxy i s’ha de contrastar separadament.

**Abast/autorització:** Configuració de rols referenciada: reconcile_roles. HMAC no substitueix autorització sobre factura, inscripció, operació o ordre.

| Línia | Evidència local (presència, no prova de totes les branques) |
| --- | --- |
| [27](../../../sif/public/api/payments/bank-receipt.php#L27) | `if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {` |
| [49](../../../sif/public/api/payments/bank-receipt.php#L49) | `))->authenticate(` |
| [74](../../../sif/public/api/payments/bank-receipt.php#L74) | `(array) ($config['payments']['reconcile_roles'] ?? [])` |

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

### intranet/alumnes-pagaments.php

[Codi local](../../../intranet/alumnes-pagaments.php) · `HTTP` · `BLOQUEJAT_503`.

**Associació:** Superfície relacionada revisada en aquest lot; la cobertura efectiva es delimita al seu estat i permisos.

**Autenticació:** No arriba a autenticació ni a mutació: resposta incondicional 503.

**Sessió/CSRF:** No aplicable al stub terminal; controls posteriors inabastables.

**Abast/autorització:** El codi posterior al retorn no acredita un circuit disponible.

| Línia | Evidència local (posterior al retorn inabastable quan pertoqui) |
| --- | --- |
| [6](../../../intranet/alumnes-pagaments.php#L6) | `http_response_code(503);` |
| [11](../../../intranet/alumnes-pagaments.php#L11) | `include("inc/comprovarSessio.php");` |
| [14](../../../intranet/alumnes-pagaments.php#L14) | `if (!isset($_SESSION['csrf_alumnes_pagaments'])` |
| [15](../../../intranet/alumnes-pagaments.php#L15) | `&#124;&#124; !is_string($_SESSION['csrf_alumnes_pagaments'])` |
| [16](../../../intranet/alumnes-pagaments.php#L16) | `&#124;&#124; strlen($_SESSION['csrf_alumnes_pagaments']) !== 64` |
| [18](../../../intranet/alumnes-pagaments.php#L18) | `$_SESSION['csrf_alumnes_pagaments'] = bin2hex(random_bytes(32));` |
| [20](../../../intranet/alumnes-pagaments.php#L20) | `$csrfAlumnesPagaments = $_SESSION['csrf_alumnes_pagaments'];` |
| [36](../../../intranet/alumnes-pagaments.php#L36) | `<meta name="csrf-token-alumnes-pagaments" content="<?php echo htmlspecialchars($csrfAlumnesPagaments, ENT_QUOTES, 'UTF-8'); ?>">` |

### intranet/ajax/alumnes/efectuarPagament.php

[Codi local](../../../intranet/ajax/alumnes/efectuarPagament.php) · `HTTP` · `BLOQUEJAT_503`.

**Associació:** Superfície relacionada revisada en aquest lot; la cobertura efectiva es delimita al seu estat i permisos.

**Autenticació:** No arriba a autenticació ni a mutació: resposta incondicional 503.

**Sessió/CSRF:** No aplicable al stub terminal; controls posteriors inabastables.

**Abast/autorització:** El codi posterior al retorn no acredita un circuit disponible.

| Línia | Evidència local (posterior al retorn inabastable quan pertoqui) |
| --- | --- |
| [6](../../../intranet/ajax/alumnes/efectuarPagament.php#L6) | `http_response_code(503);` |
| [19](../../../intranet/ajax/alumnes/efectuarPagament.php#L19) | `if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {` |
| [36](../../../intranet/ajax/alumnes/efectuarPagament.php#L36) | `LegacyInvoiceMutationAuthorization::assertSameOrigin();` |
| [37](../../../intranet/ajax/alumnes/efectuarPagament.php#L37) | `LegacyInvoiceMutationAuthorization::assertCanEdit(` |
| [43](../../../intranet/ajax/alumnes/efectuarPagament.php#L43) | `$csrfSession = trim((string) ($_SESSION['csrf_alumnes_pagaments'] ?? ''));` |
| [44](../../../intranet/ajax/alumnes/efectuarPagament.php#L44) | `$csrfReceived = trim((string) ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ''));` |
| [45](../../../intranet/ajax/alumnes/efectuarPagament.php#L45) | `if ($csrfSession === ''` |
| [46](../../../intranet/ajax/alumnes/efectuarPagament.php#L46) | `&#124;&#124; $csrfReceived === ''` |
| [47](../../../intranet/ajax/alumnes/efectuarPagament.php#L47) | `&#124;&#124; !hash_equals($csrfSession, $csrfReceived)` |

## 4. Components i traça de signatures

| Font | Declaracions públiques localitzades | SHA-256-LF |
| --- | --- | --- |
| [InvoiceBeforePaymentCommandService](../../../sif/src/Service/InvoiceBeforePaymentCommandService.php#L8) | [preview](../../../sif/src/Service/InvoiceBeforePaymentCommandService.php#L20), [confirm](../../../sif/src/Service/InvoiceBeforePaymentCommandService.php#L72) | `276b58d274818f570a721a0e28bfa395a4bbe06173897cb51558ca5e1ee38117` |
| [PaymentActionGateway](../../../sif/src/Service/PaymentActionGateway.php#L8) | [run](../../../sif/src/Service/PaymentActionGateway.php#L17) | `c57e4869a7ba1b8c5b5fdfcbba952c5d2507b93977be7cf5bc2d87beeb5556f4` |

## 5. Proves i evidències

Tres SVG renderitzats amb l’estil compartit, fonts editables i hashes al manifest de fragments. Les proves de permisos i dels stubs terminals són acotades i es detallen al [registre global](../../00-governanca-documental/contrast-grafic-pagines-permisos-129-uc-2026-10-16.json). No es declaren executades totes les acceptacions del cas.

## 6. Pendents i criteri de tancament

Contrastar les branques i els callers restants, configurar i provar permisos positius/negatius per recurs, comprovar les dependències de sessió del canal, i validar el recorregut d’entorn abans de tancar. Els diagrames de casos d’ús, estats i components antics continuen amb el seu tall i límits: els tres fragments nous no equivalen a sis peces íntegrament revalidades. No hi ha regles de negoci noves ni canvis de codi en aquest lot.
