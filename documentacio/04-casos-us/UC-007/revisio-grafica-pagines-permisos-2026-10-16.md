# UC-007 · Contrast gràfic, pàgines i permisos

[Portada comuna](README.md) · [Fitxa funcional existent](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-007.md) · [UML integrat](../../../documentacio-pendent-validacio/07-uml-integrat/uc-007-consultar-factura-estat-document.md)

## 1. Abast i tall

`5693958af0e6f79311f35b75797d9f0b5db231cd` amb hashes LF de les fonts. `CODI_PARCIAL`. Lectura estàtica parcial, 7 superfícies HTTP relacionades. Cap evidència de desplegament. Les associacions per símbol compartit no identifiquen necessàriament la pàgina pròpia de la UC.

## 2. Correspondència funcional i UML

InvoiceQueryService valida criteris, consulta factura i relacions resoltes, aplica canView i project; search filtra cada candidat; els bytes d'un document es demanen separadament a InvoiceDocumentAccessService.

Hi ha 7 superfícies HTTP relacionades al tall local, amb 1 tancaments incondicionals. Cal llegir cada frontera i delegació; una associació per component compartit no atribueix la pàgina a la UC.

**Fragment PHP localitzat:** [InvoiceQueryService::view()](../../../sif/src/Service/InvoiceQueryService.php#L20). La seva signatura no acredita l’orquestració completa de la UC.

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

### sif/public/api/factures/query.php

[Codi local](../../../sif/public/api/factures/query.php) · `HTTP` · `FRONTERA_LOCAL_CONDICIONAL`.

**Associació:** Referència documental explícita, que pot correspondre a dependència compartida.

**Autenticació:** POST i HMAC intern amb timestamp, request UUID i anti-replay. Actor i rols formen part del missatge signat.

**Sessió/CSRF:** Frontera servidor-servidor HMAC. El CSRF/sessió del navegador pertany al proxy i s’ha de contrastar separadament.

**Abast/autorització:** Configuració de rols referenciada: full_read_roles, minimal_read_roles. HMAC no substitueix autorització sobre factura, inscripció, operació o ordre.

| Línia | Evidència local (presència, no prova de totes les branques) |
| --- | --- |
| [20](../../../sif/public/api/factures/query.php#L20) | `if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {` |
| [44](../../../sif/public/api/factures/query.php#L44) | `$actor = $authenticator->authenticate(` |
| [59](../../../sif/public/api/factures/query.php#L59) | `(array) ($queryConfig['full_read_roles'] ?? []),` |
| [60](../../../sif/public/api/factures/query.php#L60) | `(array) ($queryConfig['minimal_read_roles'] ?? [])` |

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

### intranet/alumnes-factura.php

[Codi local](../../../intranet/alumnes-factura.php) · `HTTP` · `FRONTERA_LOCAL_CONDICIONAL`.

**Associació:** Superfície relacionada revisada en aquest lot; la cobertura efectiva es delimita al seu estat i permisos.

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

### intranet/ajax/alumnes/sifDocument.php

[Codi local](../../../intranet/ajax/alumnes/sifDocument.php) · `HTTP` · `FRONTERA_LOCAL_CONDICIONAL`.

**Associació:** Superfície relacionada revisada en aquest lot; la cobertura efectiva es delimita al seu estat i permisos.

**Autenticació:** Gate de canal, same-origin i SifInvoiceReadContext::authenticate; comprova bootstrap de sessió i permís de pàgina.

**Sessió/CSRF:** Lectura POST amb same-origin; no s’hi declara un assertCsrf explícit. El client intern signa la petició al SIF.

**Abast/autorització:** SIF aplica projecció/accés documental. Bootstrap intranet/inc/comprovarSessio.php no localitzat al canal parcial: no declarar pàgina autònoma desplegable.

| Línia | Evidència local (presència, no prova de totes les branques) |
| --- | --- |
| [12](../../../intranet/ajax/alumnes/sifDocument.php#L12) | `http_response_code(503);` |
| [18](../../../intranet/ajax/alumnes/sifDocument.php#L18) | `if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {` |
| [32](../../../intranet/ajax/alumnes/sifDocument.php#L32) | `Uc001ReadChannelGate::assertReady('SIF_UC080_DOCUMENT_ENABLED');` |
| [33](../../../intranet/ajax/alumnes/sifDocument.php#L33) | `LegacyInvoiceMutationAuthorization::assertSameOrigin();` |
| [34](../../../intranet/ajax/alumnes/sifDocument.php#L34) | `[$actorId, $roles] = SifInvoiceReadContext::authenticate();` |
| [88](../../../intranet/ajax/alumnes/sifDocument.php#L88) | `http_response_code(503);` |

## 4. Components i traça de signatures

| Font | Declaracions públiques localitzades | SHA-256-LF |
| --- | --- | --- |
| [InvoiceQueryService](../../../sif/src/Service/InvoiceQueryService.php#L9) | [view](../../../sif/src/Service/InvoiceQueryService.php#L20), [search](../../../sif/src/Service/InvoiceQueryService.php#L47) | `7eac96427a735ba34b679ccc3d71a0260d4486b1c03e038e91ebcfeb14ee7822` |
| [InvoiceDocumentAccessService](../../../sif/src/Service/InvoiceDocumentAccessService.php#L11) | [download](../../../sif/src/Service/InvoiceDocumentAccessService.php#L23) | `6106e38b51b93d4b4c8d56693726ae18e61e6a53b92677e996f7916d29e6f026` |

## 5. Proves i evidències

Tres SVG renderitzats amb l’estil compartit, fonts editables i hashes al manifest de fragments. Les proves de permisos i dels stubs terminals són acotades i es detallen al [registre global](../../00-governanca-documental/contrast-grafic-pagines-permisos-129-uc-2026-10-16.json). No es declaren executades totes les acceptacions del cas.

## 6. Pendents i criteri de tancament

Contrastar les branques i els callers restants, configurar i provar permisos positius/negatius per recurs, comprovar les dependències de sessió del canal, i validar el recorregut d’entorn abans de tancar. Els diagrames de casos d’ús, estats i components antics continuen amb el seu tall i límits: els tres fragments nous no equivalen a sis peces íntegrament revalidades. No hi ha regles de negoci noves ni canvis de codi en aquest lot.
