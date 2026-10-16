# UC-080 · Contrast gràfic, pàgines i permisos

[Portada comuna](README.md) · [Fitxa funcional existent](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-080.md) · [UML integrat](../../../documentacio-pendent-validacio/07-uml-integrat/uc-080-servir-registrar-acces-document-fiscal.md)

## 1. Abast i tall

`5693958af0e6f79311f35b75797d9f0b5db231cd` amb hashes LF de les fonts. `CODI_PARCIAL`. Lectura estàtica parcial, 5 superfícies HTTP relacionades. Cap evidència de desplegament. Les associacions per símbol compartit no identifiquen necessàriament la pàgina pròpia de la UC.

## 2. Correspondència funcional i UML

download resol document i factura, aplica canDownload i estat disponible, llegeix bytes privats i comprova hash; registra DENIED/FAILED/ALLOWED en els camins implementats abans de retornar contingut.

Hi ha 5 superfícies HTTP relacionades al tall local, amb 1 tancaments incondicionals. Cal llegir cada frontera i delegació; una associació per component compartit no atribueix la pàgina a la UC.

**Fragment PHP localitzat:** [InvoiceDocumentAccessService::download()](../../../sif/src/Service/InvoiceDocumentAccessService.php#L23). La seva signatura no acredita l’orquestració completa de la UC.

- classes: [SVG](uml/04-classes-contrast-grafic-2026-10-16.svg) · [font editable](uml/04-classes-contrast-grafic-2026-10-16.mmd) · `FRAGMENT_PARCIAL`.
- sequencia: [SVG](uml/05-sequencia-contrast-grafic-2026-10-16.svg) · [font editable](uml/05-sequencia-contrast-grafic-2026-10-16.mmd) · `FRAGMENT_PARCIAL`.
- activitats: [SVG](uml/06-activitats-contrast-grafic-2026-10-16.svg) · [font editable](uml/06-activitats-contrast-grafic-2026-10-16.mmd) · `FRAGMENT_PARCIAL`.

## 3. Pàgines i permisos per frontera

### sif/public/maintenance/verifactu-document-runtime.php

[Codi local](../../../sif/public/maintenance/verifactu-document-runtime.php) · `HTTP` · `FRONTERA_LOCAL_CONDICIONAL`.

**Associació:** referencia a component compartit; no atribueix propietat de la pagina

**Autenticació:** Superfície de manteniment: HTTPS i token privat específic, segons les línies del fitxer. No és un panell d’operador ordinari.

**Sessió/CSRF:** GET de presentació i POST d’execució sintètica segons handler; no extrapolar permisos d’API de negoci.

**Abast/autorització:** Cal comprovar abast del recurs al servei/policy i tots els callers.

| Línia | Evidència local (presència, no prova de totes les branques) |
| --- | --- |
| [27](../../../sif/public/maintenance/verifactu-document-runtime.php#L27) | `$method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));` |
| [70](../../../sif/public/maintenance/verifactu-document-runtime.php#L70) | `http_response_code(410);` |
| [77](../../../sif/public/maintenance/verifactu-document-runtime.php#L77) | `if (!$tokenReady &#124;&#124; $submittedToken === '' &#124;&#124; !hash_equals($token, $submittedToken)) {` |

### sif/public/maintenance/verify-fiscal-pdf-synthetic.php

[Codi local](../../../sif/public/maintenance/verify-fiscal-pdf-synthetic.php) · `HTTP` · `FRONTERA_LOCAL_CONDICIONAL`.

**Associació:** referencia a component compartit; no atribueix propietat de la pagina

**Autenticació:** Superfície de manteniment: HTTPS i token privat específic, segons les línies del fitxer. No és un panell d’operador ordinari.

**Sessió/CSRF:** GET de presentació i POST d’execució sintètica segons handler; no extrapolar permisos d’API de negoci.

**Abast/autorització:** Cal comprovar abast del recurs al servei/policy i tots els callers.

| Línia | Evidència local (presència, no prova de totes les branques) |
| --- | --- |
| [42](../../../sif/public/maintenance/verify-fiscal-pdf-synthetic.php#L42) | `$method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));` |
| [80](../../../sif/public/maintenance/verify-fiscal-pdf-synthetic.php#L80) | `if (strlen($token) < 32 &#124;&#124; $providedToken === '' &#124;&#124; !hash_equals($token, $providedToken)) {` |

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
| [InvoiceDocumentAccessService](../../../sif/src/Service/InvoiceDocumentAccessService.php#L11) | [download](../../../sif/src/Service/InvoiceDocumentAccessService.php#L23) | `6106e38b51b93d4b4c8d56693726ae18e61e6a53b92677e996f7916d29e6f026` |
| [PrivateDocumentStore](../../../sif/src/Service/PrivateDocumentStore.php#L7) | [readVerified](../../../sif/src/Service/PrivateDocumentStore.php#L22) | `bec0de6ffb2bb005fd4bbfbe204f465eeeb7beabeb3f048b8ecab405b93e472b` |

## 5. Proves i evidències

Tres SVG renderitzats amb l’estil compartit, fonts editables i hashes al manifest de fragments. Les proves de permisos i dels stubs terminals són acotades i es detallen al [registre global](../../00-governanca-documental/contrast-grafic-pagines-permisos-129-uc-2026-10-16.json). No es declaren executades totes les acceptacions del cas.

## 6. Pendents i criteri de tancament

Contrastar les branques i els callers restants, configurar i provar permisos positius/negatius per recurs, comprovar les dependències de sessió del canal, i validar el recorregut d’entorn abans de tancar. Els diagrames de casos d’ús, estats i components antics continuen amb el seu tall i límits: els tres fragments nous no equivalen a sis peces íntegrament revalidades. No hi ha regles de negoci noves ni canvis de codi en aquest lot.
