# UC-084 · Contrast gràfic, pàgines i permisos

[Portada comuna](README.md) · [Fitxa funcional existent](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-084.md) · [UML integrat](../../../documentacio-pendent-validacio/07-uml-integrat/uc-084-crear-paquet-fiscal-auditoria.md)

## 1. Abast i tall

`5693958af0e6f79311f35b75797d9f0b5db231cd` amb hashes LF de les fonts. `DISSENY_PARCIAL`. Lectura estàtica parcial, 2 superfícies HTTP relacionades. Cap evidència de desplegament. Les associacions per símbol compartit no identifiquen necessàriament la pàgina pròpia de la UC.

## 2. Correspondència funcional i UML

Seleccionar emissor/període i recursos, generar manifest immutable i autoritzar paquet temporal són requisits; repositoris de consulta i logs documentals no acrediten generador complet de paquet fiscal.

Hi ha 2 superfícies HTTP relacionades al tall local, amb 1 tancaments incondicionals. Cal llegir cada frontera i delegació; una associació per component compartit no atribueix la pàgina a la UC.

**Fragment PHP localitzat:** [FiscalRecordRepository::findQueuedResult()](../../../sif/src/Repository/FiscalRecordRepository.php#L13). La seva signatura no acredita l’orquestració completa de la UC.

- classes: [SVG](uml/04-classes-contrast-grafic-2026-10-16.svg) · [font editable](uml/04-classes-contrast-grafic-2026-10-16.mmd) · `SUPORT_PHP_I_LIMITS_FINAL`.
- sequencia: [SVG](uml/05-sequencia-contrast-grafic-2026-10-16.svg) · [font editable](uml/05-sequencia-contrast-grafic-2026-10-16.mmd) · `SUPORT_PHP_I_LIMITS_FINAL`.
- activitats: [SVG](uml/06-activitats-contrast-grafic-2026-10-16.svg) · [font editable](uml/06-activitats-contrast-grafic-2026-10-16.mmd) · `SUPORT_PHP_I_LIMITS_FINAL`.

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
| [FiscalRecordRepository](../../../sif/src/Repository/FiscalRecordRepository.php#L7) | [findQueuedResult](../../../sif/src/Repository/FiscalRecordRepository.php#L13), [latestForInvoice](../../../sif/src/Repository/FiscalRecordRepository.php#L52), [queueStateForRecord](../../../sif/src/Repository/FiscalRecordRepository.php#L66), [create](../../../sif/src/Repository/FiscalRecordRepository.php#L98), [previewPayload](../../../sif/src/Repository/FiscalRecordRepository.php#L134) | `e42729f0b21ec1a7ff370f8c56f055dde03bc13a51cfa63747b447f13a1df0c6` |
| [FiscalDocumentAccessRepository](../../../sif/src/Repository/FiscalDocumentAccessRepository.php#L7) | [append](../../../sif/src/Repository/FiscalDocumentAccessRepository.php#L13) | `1a844f11068b19622bf0e85665053378d734fdb1f9b3737c490cfc47ea6ac88d` |

## 5. Proves i evidències

Tres SVG renderitzats amb l’estil compartit, fonts editables i hashes al manifest de fragments. Les proves de permisos i dels stubs terminals són acotades i es detallen al [registre global](../../00-governanca-documental/contrast-grafic-pagines-permisos-129-uc-2026-10-16.json). No es declaren executades totes les acceptacions del cas.

## 6. Pendents i criteri de tancament

Contrastar les branques i els callers restants, configurar i provar permisos positius/negatius per recurs, comprovar les dependències de sessió del canal, i validar el recorregut d’entorn abans de tancar. Els diagrames de casos d’ús, estats i components antics continuen amb el seu tall i límits: els tres fragments nous no equivalen a sis peces íntegrament revalidades. No hi ha regles de negoci noves ni canvis de codi en aquest lot.
