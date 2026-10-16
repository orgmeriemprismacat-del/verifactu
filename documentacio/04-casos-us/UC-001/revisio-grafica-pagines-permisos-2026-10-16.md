# UC-001 · Contrast gràfic, pàgines i permisos

[Portada comuna](README.md) · [Fitxa funcional existent](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-001.md) · [UML integrat](../../../documentacio-pendent-validacio/07-uml-integrat/uc-001-emetre-o-reutilitzar-factura.md)

## 1. Abast i tall

`5693958af0e6f79311f35b75797d9f0b5db231cd` amb hashes LF de les fonts. `CODI_PARCIAL`. Lectura estàtica parcial, 8 superfícies HTTP relacionades. Cap evidència de desplegament. Les associacions per símbol compartit no identifiquen necessàriament la pàgina pròpia de la UC.

## 2. Correspondència funcional i UML

InvoiceService valida el payload; dins TransactionRunner bloqueja orígens, cerca reús i comprova cobertura; reserva número i cadena només en emissió nova; crea graf, pagament inicial si existeix, job PDF i auditoria abans de retornar projeccions separades.

Hi ha 8 superfícies HTTP relacionades al tall local, amb 2 tancaments incondicionals. Cal llegir cada frontera i delegació; una associació per component compartit no atribueix la pàgina a la UC.

**Fragment PHP localitzat:** [InvoiceService::issueInvoice()](../../../sif/src/Service/InvoiceService.php#L73). La seva signatura no acredita l’orquestració completa de la UC.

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

### intranet/LegacyInvoiceMutationAuthorization.php

[Codi local](../../../intranet/LegacyInvoiceMutationAuthorization.php) · `HELPER` · `NO_ES_FRONTERA_HTTP`.

**Associació:** Referència documental explícita, que pot correspondre a dependència compartida.

**Autenticació:** No determinada en aquesta extracció; revisar bootstrap i delegacions.

**Sessió/CSRF:** No acreditat per la simple presència de POST.

**Abast/autorització:** Cal comprovar abast del recurs al servei/policy i tots els callers.

| Línia | Evidència local (presència, no prova de totes les branques) |
| --- | --- |
| [5](../../../intranet/LegacyInvoiceMutationAuthorization.php#L5) | `public static function assertCanEdit($user, $intranet, string $page = '/alumnes/factura/'): void` |
| [20](../../../intranet/LegacyInvoiceMutationAuthorization.php#L20) | `public static function assertSameOrigin(): void` |

### intranet/LegacyInvoiceReadAuthorization.php

[Codi local](../../../intranet/LegacyInvoiceReadAuthorization.php) · `HELPER` · `NO_ES_FRONTERA_HTTP`.

**Associació:** Referència documental explícita, que pot correspondre a dependència compartida.

**Autenticació:** No determinada en aquesta extracció; revisar bootstrap i delegacions.

**Sessió/CSRF:** No acreditat per la simple presència de POST.

**Abast/autorització:** Cal comprovar abast del recurs al servei/policy i tots els callers.

| Línia | Evidència local (presència, no prova de totes les branques) |
| --- | --- |
| [5](../../../intranet/LegacyInvoiceReadAuthorization.php#L5) | `public static function assertCanView($user, string $page = '/alumnes/factura/'): void` |

### intranet/SifInternalApiClient.php

[Codi local](../../../intranet/SifInternalApiClient.php) · `HELPER` · `NO_ES_FRONTERA_HTTP`.

**Associació:** Referència documental explícita, que pot correspondre a dependència compartida.

**Autenticació:** No determinada en aquesta extracció; revisar bootstrap i delegacions.

**Sessió/CSRF:** No acreditat per la simple presència de POST.

**Abast/autorització:** Cal comprovar abast del recurs al servei/policy i tots els callers.

Sense senyals de control d’accés extrets en aquest fitxer. Això no prova l’absència d’un control extern o delegat.

### intranet/SifInvoiceReadContext.php

[Codi local](../../../intranet/SifInvoiceReadContext.php) · `HELPER` · `NO_ES_FRONTERA_HTTP`.

**Associació:** Referència documental explícita, que pot correspondre a dependència compartida.

**Autenticació:** No determinada en aquesta extracció; revisar bootstrap i delegacions.

**Sessió/CSRF:** No acreditat per la simple presència de POST.

**Abast/autorització:** Cal comprovar abast del recurs al servei/policy i tots els callers.

| Línia | Evidència local (presència, no prova de totes les branques) |
| --- | --- |
| [9](../../../intranet/SifInvoiceReadContext.php#L9) | `public static function authenticate(string $page = '/alumnes/factura/'): array` |
| [16](../../../intranet/SifInvoiceReadContext.php#L16) | `$bootstrap = $root . '/inc/comprovarSessio.php';` |
| [50](../../../intranet/SifInvoiceReadContext.php#L50) | `LegacyInvoiceReadAuthorization::assertCanView($user, $page);` |

### intranet/SifLegacyInvoiceMutationGuard.php

[Codi local](../../../intranet/SifLegacyInvoiceMutationGuard.php) · `HELPER` · `NO_ES_FRONTERA_HTTP`.

**Associació:** Referència documental explícita, que pot correspondre a dependència compartida.

**Autenticació:** No determinada en aquesta extracció; revisar bootstrap i delegacions.

**Sessió/CSRF:** No acreditat per la simple presència de POST.

**Abast/autorització:** Cal comprovar abast del recurs al servei/policy i tots els callers.

| Línia | Evidència local (presència, no prova de totes les branques) |
| --- | --- |
| [23](../../../intranet/SifLegacyInvoiceMutationGuard.php#L23) | `[$actorId, $roles] = $this->actor($user);` |
| [61](../../../intranet/SifLegacyInvoiceMutationGuard.php#L61) | `[$actorId, $roles] = $this->actor($user);` |
| [99](../../../intranet/SifLegacyInvoiceMutationGuard.php#L99) | `[$actorId, $roles] = $this->actor($user);` |

### intranet/Uc001InvoicePageActorMode.php

[Codi local](../../../intranet/Uc001InvoicePageActorMode.php) · `HELPER` · `NO_ES_FRONTERA_HTTP`.

**Associació:** Referència documental explícita, que pot correspondre a dependència compartida.

**Autenticació:** No determinada en aquesta extracció; revisar bootstrap i delegacions.

**Sessió/CSRF:** No acreditat per la simple presència de POST.

**Abast/autorització:** Cal comprovar abast del recurs al servei/policy i tots els callers.

| Línia | Evidència local (presència, no prova de totes les branques) |
| --- | --- |
| [15](../../../intranet/Uc001InvoicePageActorMode.php#L15) | `* @param callable():mixed $assertCanRectify` |
| [17](../../../intranet/Uc001InvoicePageActorMode.php#L17) | `* @return array{enabled:bool,csrf:string}` |
| [20](../../../intranet/Uc001InvoicePageActorMode.php#L20) | `callable $assertCanRectify,` |
| [24](../../../intranet/Uc001InvoicePageActorMode.php#L24) | `$assertCanRectify();` |
| [27](../../../intranet/Uc001InvoicePageActorMode.php#L27) | `return ['enabled' => false, 'csrf' => ''];` |
| [38](../../../intranet/Uc001InvoicePageActorMode.php#L38) | `return ['enabled' => true, 'csrf' => $token];` |

### intranet/Uc001InvoicePageCutoverGate.php

[Codi local](../../../intranet/Uc001InvoicePageCutoverGate.php) · `HELPER` · `NO_ES_FRONTERA_HTTP`.

**Associació:** Referència documental explícita, que pot correspondre a dependència compartida.

**Autenticació:** No determinada en aquesta extracció; revisar bootstrap i delegacions.

**Sessió/CSRF:** No acreditat per la simple presència de POST.

**Abast/autorització:** Cal comprovar abast del recurs al servei/policy i tots els callers.

| Línia | Evidència local (presència, no prova de totes les branques) |
| --- | --- |
| [47](../../../intranet/Uc001InvoicePageCutoverGate.php#L47) | `'inc/comprovarSessio.php',` |
| [82](../../../intranet/Uc001InvoicePageCutoverGate.php#L82) | `'inc/comprovarSessio.php' => 'SIF_UC001_APPROVED_SESSION_BOOTSTRAP_BLOB',` |
| [105](../../../intranet/Uc001InvoicePageCutoverGate.php#L105) | `$approved = hash_equals(self::INVOICE_JS_BLOB, $approvedBlob);` |
| [145](../../../intranet/Uc001InvoicePageCutoverGate.php#L145) | `if (!hash_equals($pinnedBlobs[$relative], $sha)) {` |

### intranet/ajax/alumnes/guardarDadesFactura_Factures.php

[Codi local](../../../intranet/ajax/alumnes/guardarDadesFactura_Factures.php) · `HTTP` · `RETIRAT_410`.

**Associació:** Referència documental explícita, que pot correspondre a dependència compartida.

**Autenticació:** No arriba a autenticació ni a mutació: resposta incondicional 410.

**Sessió/CSRF:** No aplicable al stub terminal; controls posteriors inabastables.

**Abast/autorització:** El codi posterior al retorn no acredita un circuit disponible.

| Línia | Evidència local (posterior al retorn inabastable quan pertoqui) |
| --- | --- |
| [12](../../../intranet/ajax/alumnes/guardarDadesFactura_Factures.php#L12) | `http_response_code(410);` |

### intranet/alumnes-factura.php

[Codi local](../../../intranet/alumnes-factura.php) · `HTTP` · `FRONTERA_LOCAL_CONDICIONAL`.

**Associació:** Referència documental explícita, que pot correspondre a dependència compartida.

**Autenticació:** No determinada en aquesta extracció; revisar bootstrap i delegacions.

**Sessió/CSRF:** No acreditat per la simple presència de POST.

**Abast/autorització:** Cal comprovar abast del recurs al servei/policy i tots els callers.

| Línia | Evidència local (presència, no prova de totes les branques) |
| --- | --- |
| [20](../../../intranet/alumnes-factura.php#L20) | `http_response_code(503);` |
| [33](../../../intranet/alumnes-factura.php#L33) | `if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) !== 'GET') {` |
| [47](../../../intranet/alumnes-factura.php#L47) | `$browserConfig = ['enabled' => false, 'csrf' => ''];` |
| [65](../../../intranet/alumnes-factura.php#L65) | `static fn (): string => SifRectificationAccess::csrfToken()` |
| [71](../../../intranet/alumnes-factura.php#L71) | `LegacyInvoiceReadAuthorization::assertCanView($user, '/alumnes/factura/');` |

### intranet/js/alumnes-factura.js

[Codi local](../../../intranet/js/alumnes-factura.js) · `CLIENT_JS` · `NO_ES_FRONTERA_HTTP`.

**Associació:** Referència documental explícita, que pot correspondre a dependència compartida.

**Autenticació:** No determinada en aquesta extracció; revisar bootstrap i delegacions.

**Sessió/CSRF:** No acreditat per la simple presència de POST.

**Abast/autorització:** Cal comprovar abast del recurs al servei/policy i tots els callers.

| Línia | Evidència local (presència, no prova de totes les branques) |
| --- | --- |
| [7](../../../intranet/js/alumnes-factura.js#L7) | `let uc005RectificationConfig = window.sifUc005RectificationConfig &#124;&#124; { enabled: false, csrf: '' };` |
| [19](../../../intranet/js/alumnes-factura.js#L19) | `!/^[a-f0-9]{64}$/i.test(String(uc005RectificationConfig.csrf &#124;&#124; ''))) {` |
| [42](../../../intranet/js/alumnes-factura.js#L42) | `"X-CSRF-Token": uc005RectificationConfig.csrf,` |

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

### sif/public/api/factures/rectify.php

[Codi local](../../../sif/public/api/factures/rectify.php) · `HTTP` · `FRONTERA_LOCAL_CONDICIONAL`.

**Associació:** referencia a component compartit; no atribueix propietat de la pagina

**Autenticació:** POST i HMAC intern amb timestamp, request UUID i anti-replay. Actor i rols formen part del missatge signat.

**Sessió/CSRF:** Frontera servidor-servidor HMAC. El CSRF/sessió del navegador pertany al proxy i s’ha de contrastar separadament.

**Abast/autorització:** Configuració de rols referenciada: write_roles. HMAC no substitueix autorització sobre factura, inscripció, operació o ordre.

| Línia | Evidència local (presència, no prova de totes les branques) |
| --- | --- |
| [42](../../../sif/public/api/factures/rectify.php#L42) | `if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {` |
| [67](../../../sif/public/api/factures/rectify.php#L67) | `))->authenticate(` |
| [89](../../../sif/public/api/factures/rectify.php#L89) | `(array) ($fiscalConfig['write_roles'] ?? [])` |
| [124](../../../sif/public/api/factures/rectify.php#L124) | `(array) ($rectificationConfig['write_roles'] ?? [])` |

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

### intranet/ajax/alumnes/sifFactures.php

[Codi local](../../../intranet/ajax/alumnes/sifFactures.php) · `HTTP` · `FRONTERA_LOCAL_CONDICIONAL`.

**Associació:** Superfície relacionada revisada en aquest lot; la cobertura efectiva es delimita al seu estat i permisos.

**Autenticació:** Gate de canal, same-origin i SifInvoiceReadContext::authenticate; comprova bootstrap de sessió i permís de pàgina.

**Sessió/CSRF:** Lectura POST amb same-origin; no s’hi declara un assertCsrf explícit. El client intern signa la petició al SIF.

**Abast/autorització:** SIF aplica projecció/accés documental. Bootstrap intranet/inc/comprovarSessio.php no localitzat al canal parcial: no declarar pàgina autònoma desplegable.

| Línia | Evidència local (presència, no prova de totes les branques) |
| --- | --- |
| [24](../../../intranet/ajax/alumnes/sifFactures.php#L24) | `if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {` |
| [37](../../../intranet/ajax/alumnes/sifFactures.php#L37) | `Uc001ReadChannelGate::assertReady('SIF_UC007_QUERY_ENABLED');` |
| [38](../../../intranet/ajax/alumnes/sifFactures.php#L38) | `LegacyInvoiceMutationAuthorization::assertSameOrigin();` |
| [41](../../../intranet/ajax/alumnes/sifFactures.php#L41) | `[$actorId, $roles] = SifInvoiceReadContext::authenticate();` |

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
| [InvoiceService](../../../sif/src/Service/InvoiceService.php#L27) | [issueInvoice](../../../sif/src/Service/InvoiceService.php#L73), [issueCourseInstallmentInvoice](../../../sif/src/Service/InvoiceService.php#L123), [settleSharedConfirmedReceipt](../../../sif/src/Service/InvoiceService.php#L181) | `65aa84ac7b7a6e09e67af17a4a3f0e85de7b46e31f46c6003d7dfc89173f7cdb` |
| [InvoiceRepository](../../../sif/src/Repository/InvoiceRepository.php#L13) | [findByIdempotencyKey](../../../sif/src/Repository/InvoiceRepository.php#L28), [statusProjection](../../../sif/src/Repository/InvoiceRepository.php#L42), [lockChainState](../../../sif/src/Repository/InvoiceRepository.php#L105), [createInvoiceGraph](../../../sif/src/Repository/InvoiceRepository.php#L121) | `7bbe4af54a8f1fa75bc833948d9487a8b4d9f0ab80ffe64e9575414ab865a9f4` |
| [InvoicePayloadValidator](../../../sif/src/Service/InvoicePayloadValidator.php#L8) | [validate](../../../sif/src/Service/InvoicePayloadValidator.php#L10) | `b732528611968c57ffd9f2c43b424c64bbc928d16d5694b985de18972e2160ee` |

## 5. Proves i evidències

Tres SVG renderitzats amb l’estil compartit, fonts editables i hashes al manifest de fragments. Les proves de permisos i dels stubs terminals són acotades i es detallen al [registre global](../../00-governanca-documental/contrast-grafic-pagines-permisos-129-uc-2026-10-16.json). No es declaren executades totes les acceptacions del cas.

## 6. Pendents i criteri de tancament

Contrastar les branques i els callers restants, configurar i provar permisos positius/negatius per recurs, comprovar les dependències de sessió del canal, i validar el recorregut d’entorn abans de tancar. Els diagrames de casos d’ús, estats i components antics continuen amb el seu tall i límits: els tres fragments nous no equivalen a sis peces íntegrament revalidades. No hi ha regles de negoci noves ni canvis de codi en aquest lot.
