# UC-036 · Contrast gràfic, pàgines i permisos

[Portada comuna](README.md) · [Fitxa funcional existent](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-036.md) · [UML integrat](../../../documentacio-pendent-validacio/07-uml-integrat/uc-036-generar-consultar-documents.md)

## 1. Abast i tall

`5693958af0e6f79311f35b75797d9f0b5db231cd` amb hashes LF de les fonts. `CODI_PARCIAL`. Lectura estàtica parcial, 2 superfícies HTTP relacionades. Cap evidència de desplegament. Les associacions per símbol compartit no identifiquen necessàriament la pàgina pròpia de la UC.

## 2. Correspondència funcional i UML

El worker reclama job i carrega snapshot congelat; recupera bytes publicats o invoca renderer i verifica extensió/contingut/storage; la consulta de metadades i la descàrrega autoritzada són passos diferents de generar.

Hi ha 2 superfícies HTTP relacionades al tall local, amb 1 tancaments incondicionals. Cal llegir cada frontera i delegació; una associació per component compartit no atribueix la pàgina a la UC.

**Fragment PHP localitzat:** [FiscalDocumentJobProcessor::processNext()](../../../sif/src/Service/FiscalDocumentJobProcessor.php#L37). La seva signatura no acredita l’orquestració completa de la UC.

- classes: [SVG](uml/04-classes-contrast-grafic-2026-10-16.svg) · [font editable](uml/04-classes-contrast-grafic-2026-10-16.mmd) · `FRAGMENT_PARCIAL`.
- sequencia: [SVG](uml/05-sequencia-contrast-grafic-2026-10-16.svg) · [font editable](uml/05-sequencia-contrast-grafic-2026-10-16.mmd) · `FRAGMENT_PARCIAL`.
- activitats: [SVG](uml/06-activitats-contrast-grafic-2026-10-16.svg) · [font editable](uml/06-activitats-contrast-grafic-2026-10-16.mmd) · `FRAGMENT_PARCIAL`.

## 3. Pàgines i permisos per frontera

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

## 4. Components i traça de signatures

| Font | Declaracions públiques localitzades | SHA-256-LF |
| --- | --- | --- |
| [FiscalDocumentJobProcessor](../../../sif/src/Service/FiscalDocumentJobProcessor.php#L14) | [processNext](../../../sif/src/Service/FiscalDocumentJobProcessor.php#L37) | `380d25f9561ab7bd7b2f4b5167e4cfb897ed5ecb6300dbcb13085c4ad1c896c4` |
| [InvoiceDocumentAccessService](../../../sif/src/Service/InvoiceDocumentAccessService.php#L11) | [download](../../../sif/src/Service/InvoiceDocumentAccessService.php#L23) | `6106e38b51b93d4b4c8d56693726ae18e61e6a53b92677e996f7916d29e6f026` |

## 5. Proves i evidències

Tres SVG renderitzats amb l’estil compartit, fonts editables i hashes al manifest de fragments. Les proves de permisos i dels stubs terminals són acotades i es detallen al [registre global](../../00-governanca-documental/contrast-grafic-pagines-permisos-129-uc-2026-10-16.json). No es declaren executades totes les acceptacions del cas.

## 6. Pendents i criteri de tancament

Contrastar les branques i els callers restants, configurar i provar permisos positius/negatius per recurs, comprovar les dependències de sessió del canal, i validar el recorregut d’entorn abans de tancar. Els diagrames de casos d’ús, estats i components antics continuen amb el seu tall i límits: els tres fragments nous no equivalen a sis peces íntegrament revalidades. No hi ha regles de negoci noves ni canvis de codi en aquest lot.
