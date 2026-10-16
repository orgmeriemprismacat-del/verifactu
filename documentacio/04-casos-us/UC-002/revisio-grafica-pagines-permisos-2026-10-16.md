# UC-002 · Contrast gràfic, pàgines i permisos

[Portada comuna](README.md) · [Fitxa funcional existent](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-002.md) · [UML integrat](../../../documentacio-pendent-validacio/07-uml-integrat/uc-002-registrar-cobrament-factura.md)

## 1. Abast i tall

`5693958af0e6f79311f35b75797d9f0b5db231cd` amb hashes LF de les fonts. `CODI_PARCIAL`. Lectura estàtica parcial, 12 superfícies HTTP relacionades. Cap evidència de desplegament. Les associacions per símbol compartit no identifiquen necessàriament la pàgina pròpia de la UC.

## 2. Correspondència funcional i UML

register.php exigeix POST, HMAC i rol d'escriptura; restringeix moviments i canals; PaymentActionGateway envolta la mutació; PaymentService valida, cerca clau/rebut extern i crea o reutilitza sota transacció amb comparació del payload.

Hi ha 12 superfícies HTTP relacionades al tall local, amb 3 tancaments incondicionals. Cal llegir cada frontera i delegació; una associació per component compartit no atribueix la pàgina a la UC.

**Fragment PHP localitzat:** [PaymentService::registerPayment()](../../../sif/src/Service/PaymentService.php#L20). La seva signatura no acredita l’orquestració completa de la UC.

- classes: [SVG](uml/04-classes-contrast-grafic-2026-10-16.svg) · [font editable](uml/04-classes-contrast-grafic-2026-10-16.mmd) · `FRAGMENT_PARCIAL`.
- sequencia: [SVG](uml/05-sequencia-contrast-grafic-2026-10-16.svg) · [font editable](uml/05-sequencia-contrast-grafic-2026-10-16.mmd) · `FRAGMENT_PARCIAL`.
- activitats: [SVG](uml/06-activitats-contrast-grafic-2026-10-16.svg) · [font editable](uml/06-activitats-contrast-grafic-2026-10-16.mmd) · `FRAGMENT_PARCIAL`.

## 3. Pàgines i permisos per frontera

### intranet/IntranetMutationCsrf.php

[Codi local](../../../intranet/IntranetMutationCsrf.php) · `HELPER` · `NO_ES_FRONTERA_HTTP`.

**Associació:** Referència documental explícita, que pot correspondre a dependència compartida.

**Autenticació:** No determinada en aquesta extracció; revisar bootstrap i delegacions.

**Sessió/CSRF:** No acreditat per la simple presència de POST.

**Abast/autorització:** Cal comprovar abast del recurs al servei/policy i tots els callers.

| Línia | Evidència local (presència, no prova de totes les branques) |
| --- | --- |
| [12](../../../intranet/IntranetMutationCsrf.php#L12) | `private const SESSION_KEY = '_sif_intranet_mutation_csrf';` |
| [37](../../../intranet/IntranetMutationCsrf.php#L37) | `if (strtoupper((string) ($server['REQUEST_METHOD'] ?? '')) !== 'POST') {` |
| [46](../../../intranet/IntranetMutationCsrf.php#L46) | `&#124;&#124; !hash_equals($entry['token'], $header)) {` |

### sif/public/api/claim-payments/register.php

[Codi local](../../../sif/public/api/claim-payments/register.php) · `HTTP` · `BLOQUEJAT_503`.

**Associació:** Referència documental explícita, que pot correspondre a dependència compartida.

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

### sif/public/api/payments/bank-receipt.php

[Codi local](../../../sif/public/api/payments/bank-receipt.php) · `HTTP` · `FRONTERA_LOCAL_CONDICIONAL`.

**Associació:** Referència documental explícita, que pot correspondre a dependència compartida.

**Autenticació:** POST i HMAC intern amb timestamp, request UUID i anti-replay. Actor i rols formen part del missatge signat.

**Sessió/CSRF:** Frontera servidor-servidor HMAC. El CSRF/sessió del navegador pertany al proxy i s’ha de contrastar separadament.

**Abast/autorització:** Configuració de rols referenciada: reconcile_roles. HMAC no substitueix autorització sobre factura, inscripció, operació o ordre.

| Línia | Evidència local (presència, no prova de totes les branques) |
| --- | --- |
| [27](../../../sif/public/api/payments/bank-receipt.php#L27) | `if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {` |
| [49](../../../sif/public/api/payments/bank-receipt.php#L49) | `))->authenticate(` |
| [74](../../../sif/public/api/payments/bank-receipt.php#L74) | `(array) ($config['payments']['reconcile_roles'] ?? [])` |

### sif/public/api/payments/installment.php

[Codi local](../../../sif/public/api/payments/installment.php) · `HTTP` · `FRONTERA_LOCAL_CONDICIONAL`.

**Associació:** Referència documental explícita, que pot correspondre a dependència compartida.

**Autenticació:** POST i HMAC intern amb timestamp, request UUID i anti-replay. Actor i rols formen part del missatge signat.

**Sessió/CSRF:** Frontera servidor-servidor HMAC. El CSRF/sessió del navegador pertany al proxy i s’ha de contrastar separadament.

**Abast/autorització:** Configuració de rols referenciada: write_roles. HMAC no substitueix autorització sobre factura, inscripció, operació o ordre.

| Línia | Evidència local (presència, no prova de totes les branques) |
| --- | --- |
| [29](../../../sif/public/api/payments/installment.php#L29) | `if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {` |
| [53](../../../sif/public/api/payments/installment.php#L53) | `$actor = $authenticator->authenticate(` |
| [87](../../../sif/public/api/payments/installment.php#L87) | `(array) (($config['installment_payment'] ?? [])['write_roles'] ?? []),` |

### sif/public/api/payments/reconcile.php

[Codi local](../../../sif/public/api/payments/reconcile.php) · `HTTP` · `FRONTERA_LOCAL_CONDICIONAL`.

**Associació:** Referència documental explícita, que pot correspondre a dependència compartida.

**Autenticació:** POST i HMAC intern amb timestamp, request UUID i anti-replay. Actor i rols formen part del missatge signat.

**Sessió/CSRF:** Frontera servidor-servidor HMAC. El CSRF/sessió del navegador pertany al proxy i s’ha de contrastar separadament.

**Abast/autorització:** Configuració de rols referenciada: reconcile_roles. HMAC no substitueix autorització sobre factura, inscripció, operació o ordre.

| Línia | Evidència local (presència, no prova de totes les branques) |
| --- | --- |
| [19](../../../sif/public/api/payments/reconcile.php#L19) | `if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {` |
| [41](../../../sif/public/api/payments/reconcile.php#L41) | `))->authenticate(` |
| [53](../../../sif/public/api/payments/reconcile.php#L53) | `(array) (($config['payments']['reconcile_roles'] ?? []))` |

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

### sif/public/api/factures/issue.php

[Codi local](../../../sif/public/api/factures/issue.php) · `HTTP` · `FRONTERA_LOCAL_CONDICIONAL`.

**Associació:** referencia a component compartit; no atribueix propietat de la pagina

**Autenticació:** POST i HMAC intern amb timestamp, request UUID i anti-replay. Actor i rols formen part del missatge signat.

**Sessió/CSRF:** Frontera servidor-servidor HMAC. El CSRF/sessió del navegador pertany al proxy i s’ha de contrastar separadament.

**Abast/autorització:** Configuració de rols referenciada: write_roles. HMAC no substitueix autorització sobre factura, inscripció, operació o ordre.

| Línia | Evidència local (presència, no prova de totes les branques) |
| --- | --- |
| [27](../../../sif/public/api/factures/issue.php#L27) | `if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {` |
| [49](../../../sif/public/api/factures/issue.php#L49) | `))->authenticate(` |
| [58](../../../sif/public/api/factures/issue.php#L58) | `(array) ($issueConfig['write_roles'] ?? [])` |

### sif/public/api/usoc/manage.php

[Codi local](../../../sif/public/api/usoc/manage.php) · `HTTP` · `FRONTERA_LOCAL_CONDICIONAL`.

**Associació:** referencia a component compartit; no atribueix propietat de la pagina

**Autenticació:** POST i HMAC intern amb timestamp, request UUID i anti-replay. Actor i rols formen part del missatge signat.

**Sessió/CSRF:** Frontera servidor-servidor HMAC. El CSRF/sessió del navegador pertany al proxy i s’ha de contrastar separadament.

**Abast/autorització:** Configuració de rols referenciada: manage_roles, read_roles, write_roles. HMAC no substitueix autorització sobre factura, inscripció, operació o ordre.

| Línia | Evidència local (presència, no prova de totes les branques) |
| --- | --- |
| [59](../../../sif/public/api/usoc/manage.php#L59) | `if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {` |
| [81](../../../sif/public/api/usoc/manage.php#L81) | `))->authenticate(` |
| [95](../../../sif/public/api/usoc/manage.php#L95) | `$readRoles = (array) ($usocConfig['read_roles'] ?? []);` |
| [96](../../../sif/public/api/usoc/manage.php#L96) | `$manageRoles = (array) ($usocConfig['manage_roles'] ?? []);` |
| [253](../../../sif/public/api/usoc/manage.php#L253) | `(new UsocCancellationExecutionScopeGuard())->assertAllowed(` |
| [281](../../../sif/public/api/usoc/manage.php#L281) | `(array) ($fiscalConfig['write_roles'] ?? [])` |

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
| [PaymentService](../../../sif/src/Service/PaymentService.php#L9) | [registerPayment](../../../sif/src/Service/PaymentService.php#L20), [registerPaymentInTransaction](../../../sif/src/Service/PaymentService.php#L28) | `34377de4d7768fc6d9cc86ac7caf80bcbf7802bed3475a6bc1314cc81f529552` |
| [PaymentPayloadValidator](../../../sif/src/Service/PaymentPayloadValidator.php#L7) | [validateIdempotencyKey](../../../sif/src/Service/PaymentPayloadValidator.php#L9), [validate](../../../sif/src/Service/PaymentPayloadValidator.php#L27) | `70048e5599834e264060511b718d7e3b7f052bd5f330053158ed73677a55caf7` |
| [PaymentActionGateway](../../../sif/src/Service/PaymentActionGateway.php#L8) | [run](../../../sif/src/Service/PaymentActionGateway.php#L17) | `c57e4869a7ba1b8c5b5fdfcbba952c5d2507b93977be7cf5bc2d87beeb5556f4` |

## 5. Proves i evidències

Tres SVG renderitzats amb l’estil compartit, fonts editables i hashes al manifest de fragments. Les proves de permisos i dels stubs terminals són acotades i es detallen al [registre global](../../00-governanca-documental/contrast-grafic-pagines-permisos-129-uc-2026-10-16.json). No es declaren executades totes les acceptacions del cas.

## 6. Pendents i criteri de tancament

Contrastar les branques i els callers restants, configurar i provar permisos positius/negatius per recurs, comprovar les dependències de sessió del canal, i validar el recorregut d’entorn abans de tancar. Els diagrames de casos d’ús, estats i components antics continuen amb el seu tall i límits: els tres fragments nous no equivalen a sis peces íntegrament revalidades. No hi ha regles de negoci noves ni canvis de codi en aquest lot.
