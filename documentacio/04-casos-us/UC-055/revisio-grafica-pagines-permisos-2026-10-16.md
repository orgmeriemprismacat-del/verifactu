# UC-055 · Contrast gràfic, pàgines i permisos

[Portada comuna](README.md) · [Fitxa funcional existent](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-055.md) · [UML integrat](../../../documentacio-pendent-validacio/07-uml-integrat/uc-055-custodiar-reintentar-documents.md)

## 1. Abast i tall

`5693958af0e6f79311f35b75797d9f0b5db231cd` amb hashes LF de les fonts. `CODI_PARCIAL`. Lectura estàtica parcial, 2 superfícies HTTP relacionades. Cap evidència de desplegament. Les associacions per símbol compartit no identifiquen necessàriament la pàgina pròpia de la UC.

## 2. Correspondència funcional i UML

FiscalDocumentJobProcessor recupera publicació prèvia abans de netejar lease, reclama job i verifica snapshot/bytes; PrivateDocumentWriter publica i rellegeix hash; només després es pot completar metadada/job com disponible.

Hi ha 2 superfícies HTTP relacionades al tall local, amb 0 tancaments incondicionals. Cal llegir cada frontera i delegació; una associació per component compartit no atribueix la pàgina a la UC.

**Fragment PHP localitzat:** [FiscalDocumentJobProcessor::processNext()](../../../sif/src/Service/FiscalDocumentJobProcessor.php#L37). La seva signatura no acredita l’orquestració completa de la UC.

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

## 4. Components i traça de signatures

| Font | Declaracions públiques localitzades | SHA-256-LF |
| --- | --- | --- |
| [FiscalDocumentJobProcessor](../../../sif/src/Service/FiscalDocumentJobProcessor.php#L14) | [processNext](../../../sif/src/Service/FiscalDocumentJobProcessor.php#L37) | `380d25f9561ab7bd7b2f4b5167e4cfb897ed5ecb6300dbcb13085c4ad1c896c4` |
| [PrivateDocumentWriter](../../../sif/src/Service/PrivateDocumentWriter.php#L8) | [writeVerified](../../../sif/src/Service/PrivateDocumentWriter.php#L23), [readVerifiedIfExists](../../../sif/src/Service/PrivateDocumentWriter.php#L103) | `463ef1517cda19abbac7de5352bf0f1f7c2927db9861d6de6d216db6d1a7480a` |

## 5. Proves i evidències

Tres SVG renderitzats amb l’estil compartit, fonts editables i hashes al manifest de fragments. Les proves de permisos i dels stubs terminals són acotades i es detallen al [registre global](../../00-governanca-documental/contrast-grafic-pagines-permisos-129-uc-2026-10-16.json). No es declaren executades totes les acceptacions del cas.

## 6. Pendents i criteri de tancament

Contrastar les branques i els callers restants, configurar i provar permisos positius/negatius per recurs, comprovar les dependències de sessió del canal, i validar el recorregut d’entorn abans de tancar. Els diagrames de casos d’ús, estats i components antics continuen amb el seu tall i límits: els tres fragments nous no equivalen a sis peces íntegrament revalidades. No hi ha regles de negoci noves ni canvis de codi en aquest lot.
