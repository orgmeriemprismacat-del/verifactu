# UC-005 · Contrast gràfic, pàgines i permisos

[Portada comuna](README.md) · [Fitxa funcional existent](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-005.md) · [UML integrat](../../../documentacio-pendent-validacio/07-uml-integrat/uc-005-aeat-rectificatives-contrast-2026-10-03.md)

## 1. Abast i tall

`5693958af0e6f79311f35b75797d9f0b5db231cd` amb hashes LF de les fonts. `CODI_PARCIAL`. Lectura estàtica parcial, 4 superfícies HTTP relacionades. Cap evidència de desplegament. Les associacions per símbol compartit no identifiquen necessàriament la pàgina pròpia de la UC.

## 2. Correspondència funcional i UML

RectificationCommandService separa preview i confirmació amb evidència; ManualRectificationService consulta l'original, construeix un payload nou i el passa al nucli; factura rectificativa i devolució monetària continuen essent execucions diferents.

Hi ha 4 superfícies HTTP relacionades al tall local, amb 0 tancaments incondicionals. Cal llegir cada frontera i delegació; una associació per component compartit no atribueix la pàgina a la UC.

**Fragment PHP localitzat:** [RectificationCommandService::confirm()](../../../sif/src/Service/RectificationCommandService.php#L72). La seva signatura no acredita l’orquestració completa de la UC.

- classes: [SVG](uml/04-classes-contrast-grafic-2026-10-16.svg) · [font editable](uml/04-classes-contrast-grafic-2026-10-16.mmd) · `FRAGMENT_PARCIAL`.
- sequencia: [SVG](uml/05-sequencia-contrast-grafic-2026-10-16.svg) · [font editable](uml/05-sequencia-contrast-grafic-2026-10-16.mmd) · `FRAGMENT_PARCIAL`.
- activitats: [SVG](uml/06-activitats-contrast-grafic-2026-10-16.svg) · [font editable](uml/06-activitats-contrast-grafic-2026-10-16.mmd) · `FRAGMENT_PARCIAL`.

## 3. Pàgines i permisos per frontera

### intranet/SifAuthenticatedActor.php

[Codi local](../../../intranet/SifAuthenticatedActor.php) · `HELPER` · `NO_ES_FRONTERA_HTTP`.

**Associació:** Referència documental explícita, que pot correspondre a dependència compartida.

**Autenticació:** No determinada en aquesta extracció; revisar bootstrap i delegacions.

**Sessió/CSRF:** No acreditat per la simple presència de POST.

**Abast/autorització:** Cal comprovar abast del recurs al servei/policy i tots els callers.

Sense senyals de control d’accés extrets en aquest fitxer. Això no prova l’absència d’un control extern o delegat.

### intranet/SifInternalApiClient.php

[Codi local](../../../intranet/SifInternalApiClient.php) · `HELPER` · `NO_ES_FRONTERA_HTTP`.

**Associació:** Referència documental explícita, que pot correspondre a dependència compartida.

**Autenticació:** No determinada en aquesta extracció; revisar bootstrap i delegacions.

**Sessió/CSRF:** No acreditat per la simple presència de POST.

**Abast/autorització:** Cal comprovar abast del recurs al servei/policy i tots els callers.

Sense senyals de control d’accés extrets en aquest fitxer. Això no prova l’absència d’un control extern o delegat.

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

### intranet/SifRectificationAccess.php

[Codi local](../../../intranet/SifRectificationAccess.php) · `HELPER` · `NO_ES_FRONTERA_HTTP`.

**Associació:** Referència documental explícita, que pot correspondre a dependència compartida.

**Autenticació:** No determinada en aquesta extracció; revisar bootstrap i delegacions.

**Sessió/CSRF:** No acreditat per la simple presència de POST.

**Abast/autorització:** Cal comprovar abast del recurs al servei/policy i tots els callers.

| Línia | Evidència local (presència, no prova de totes les branques) |
| --- | --- |
| [6](../../../intranet/SifRectificationAccess.php#L6) | `private const CSRF_SESSION_KEY = 'sif_uc005_csrf';` |
| [7](../../../intranet/SifRectificationAccess.php#L7) | `private const CSRF_CREATED_KEY = 'sif_uc005_csrf_created_at';` |
| [16](../../../intranet/SifRectificationAccess.php#L16) | `LegacyInvoiceMutationAuthorization::assertCanEdit($user, $intranet, self::PAGE_URL);` |
| [37](../../../intranet/SifRectificationAccess.php#L37) | `public static function csrfToken(): string` |
| [55](../../../intranet/SifRectificationAccess.php#L55) | `public static function assertCsrf(array $server): void` |
| [66](../../../intranet/SifRectificationAccess.php#L66) | `&#124;&#124; !hash_equals($expected, $received)` |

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

### intranet/ajax/alumnes/sifRectificarFactura.php

[Codi local](../../../intranet/ajax/alumnes/sifRectificarFactura.php) · `HTTP` · `FRONTERA_LOCAL_CONDICIONAL`.

**Associació:** Referència documental explícita, que pot correspondre a dependència compartida.

**Autenticació:** No determinada en aquesta extracció; revisar bootstrap i delegacions.

**Sessió/CSRF:** No acreditat per la simple presència de POST.

**Abast/autorització:** Cal comprovar abast del recurs al servei/policy i tots els callers.

| Línia | Evidència local (presència, no prova de totes les branques) |
| --- | --- |
| [11](../../../intranet/ajax/alumnes/sifRectificarFactura.php#L11) | `if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {` |
| [37](../../../intranet/ajax/alumnes/sifRectificarFactura.php#L37) | `LegacyInvoiceMutationAuthorization::assertSameOrigin();` |
| [39](../../../intranet/ajax/alumnes/sifRectificarFactura.php#L39) | `SifRectificationAccess::assertCsrf($_SERVER);` |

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

### sif/public/api/factures/rectify.php

[Codi local](../../../sif/public/api/factures/rectify.php) · `HTTP` · `FRONTERA_LOCAL_CONDICIONAL`.

**Associació:** Referència documental explícita, que pot correspondre a dependència compartida.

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

## 4. Components i traça de signatures

| Font | Declaracions públiques localitzades | SHA-256-LF |
| --- | --- | --- |
| [RectificationCommandService](../../../sif/src/Service/RectificationCommandService.php#L11) | [preview](../../../sif/src/Service/RectificationCommandService.php#L34), [confirm](../../../sif/src/Service/RectificationCommandService.php#L72) | `9ed20aebe72a538e9303ae73fa008bb6131a2cd7de6c7d1f1036a4649910a003` |
| [ManualRectificationService](../../../sif/src/Service/ManualRectificationService.php#L9) | [issueByUuid](../../../sif/src/Service/ManualRectificationService.php#L19), [issueByNumVisible](../../../sif/src/Service/ManualRectificationService.php#L34) | `182233be4575174e2a87f21203ddf20f98f81fc4a3df5888868ce4e907f9ae1d` |

## 5. Proves i evidències

Tres SVG renderitzats amb l’estil compartit, fonts editables i hashes al manifest de fragments. Les proves de permisos i dels stubs terminals són acotades i es detallen al [registre global](../../00-governanca-documental/contrast-grafic-pagines-permisos-129-uc-2026-10-16.json). No es declaren executades totes les acceptacions del cas.

## 6. Pendents i criteri de tancament

Contrastar les branques i els callers restants, configurar i provar permisos positius/negatius per recurs, comprovar les dependències de sessió del canal, i validar el recorregut d’entorn abans de tancar. Els diagrames de casos d’ús, estats i components antics continuen amb el seu tall i límits: els tres fragments nous no equivalen a sis peces íntegrament revalidades. No hi ha regles de negoci noves ni canvis de codi en aquest lot.
