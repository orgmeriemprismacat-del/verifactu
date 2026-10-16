# UC-106 · Contrast gràfic, pàgines i permisos

[Portada comuna](README.md) · [Fitxa funcional existent](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-106.md) · [UML integrat](../../../documentacio-pendent-validacio/07-uml-integrat/uc-106-crear-reserva-abans-pagament.md)

## 1. Abast i tall

`5693958af0e6f79311f35b75797d9f0b5db231cd` amb hashes LF de les fonts. `CODI_PARCIAL`. Lectura estàtica parcial, 1 superfícies HTTP relacionades. Cap evidència de desplegament. Les associacions per símbol compartit no identifiquen necessàriament la pàgina pròpia de la UC.

## 2. Correspondència funcional i UML

CommercialOfferService crea/reutilitza operació i validació de descompte amb event; això no materialitza tota matrícula o reserva de plaça; l'alta WEB i la recuperació d'IDPAG tenen contractes propis.

Hi ha 1 superfícies HTTP relacionades al tall local, amb 0 tancaments incondicionals. Cal llegir cada frontera i delegació; una associació per component compartit no atribueix la pàgina a la UC.

**Fragment PHP localitzat:** [CommercialOfferService::createOrReuse()](../../../sif/src/Service/CommercialOfferService.php#L23). La seva signatura no acredita l’orquestració completa de la UC.

- classes: [SVG](uml/04-classes-contrast-grafic-2026-10-16.svg) · [font editable](uml/04-classes-contrast-grafic-2026-10-16.mmd) · `FRAGMENT_PARCIAL`.
- sequencia: [SVG](uml/05-sequencia-contrast-grafic-2026-10-16.svg) · [font editable](uml/05-sequencia-contrast-grafic-2026-10-16.mmd) · `FRAGMENT_PARCIAL`.
- activitats: [SVG](uml/06-activitats-contrast-grafic-2026-10-16.svg) · [font editable](uml/06-activitats-contrast-grafic-2026-10-16.mmd) · `FRAGMENT_PARCIAL`.

## 3. Pàgines i permisos per frontera

### web/ajax/enviarInscripcio.php

[Codi local](../../../web/ajax/enviarInscripcio.php) · `HTTP` · `FRONTERA_LOCAL_CONDICIONAL`.

**Associació:** Superfície relacionada revisada en aquest lot; la cobertura efectiva es delimita al seu estat i permisos.

**Autenticació:** Canal WEB: cal distingir entrada pública, token de checkout i gates d’entorn. No s’infereix un rol d’intranet.

**Sessió/CSRF:** Comprovacions específiques del handler/confirmació citades a sota; no es generalitzen a totes les pàgines WEB.

**Abast/autorització:** Les superfícies públiques i components compartits no acrediten que la variant comercial tingui un camí complet habilitat.

| Línia | Evidència local (presència, no prova de totes les branques) |
| --- | --- |
| [16](../../../web/ajax/enviarInscripcio.php#L16) | `if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {` |
| [228](../../../web/ajax/enviarInscripcio.php#L228) | `http_response_code(503);` |
| [240](../../../web/ajax/enviarInscripcio.php#L240) | `http_response_code(503);` |

## 4. Components i traça de signatures

| Font | Declaracions públiques localitzades | SHA-256-LF |
| --- | --- | --- |
| [CommercialOperationRepository](../../../sif/src/Repository/CommercialOperationRepository.php#L7) | [findByIdempotencyKey](../../../sif/src/Repository/CommercialOperationRepository.php#L9), [findByUuid](../../../sif/src/Repository/CommercialOperationRepository.php#L19), [findBySource](../../../sif/src/Repository/CommercialOperationRepository.php#L37), [findByIntentUuid](../../../sif/src/Repository/CommercialOperationRepository.php#L58), [insert](../../../sif/src/Repository/CommercialOperationRepository.php#L78), [linkIntent](../../../sif/src/Repository/CommercialOperationRepository.php#L121), [linkInvoice](../../../sif/src/Repository/CommercialOperationRepository.php#L158), [linkFirstInvoiceIfAbsent](../../../sif/src/Repository/CommercialOperationRepository.php#L201), [linkOrVerifyFiscalInvoice](../../../sif/src/Repository/CommercialOperationRepository.php#L221), [updateStatus](../../../sif/src/Repository/CommercialOperationRepository.php#L258) | `1df28c062ad08dd018eb187316328bd015f14c37652ddfa022d59872e3f937d8` |
| [CommercialOfferService](../../../sif/src/Service/CommercialOfferService.php#L12) | [createOrReuse](../../../sif/src/Service/CommercialOfferService.php#L23) | `bf0ed9c9fb64046016b9422af911a8a7d3aed97f90783591288f86f42ef444d1` |

## 5. Proves i evidències

Tres SVG renderitzats amb l’estil compartit, fonts editables i hashes al manifest de fragments. Les proves de permisos i dels stubs terminals són acotades i es detallen al [registre global](../../00-governanca-documental/contrast-grafic-pagines-permisos-129-uc-2026-10-16.json). No es declaren executades totes les acceptacions del cas.

## 6. Pendents i criteri de tancament

Contrastar les branques i els callers restants, configurar i provar permisos positius/negatius per recurs, comprovar les dependències de sessió del canal, i validar el recorregut d’entorn abans de tancar. Els diagrames de casos d’ús, estats i components antics continuen amb el seu tall i límits: els tres fragments nous no equivalen a sis peces íntegrament revalidades. No hi ha regles de negoci noves ni canvis de codi en aquest lot.
