# UC-036 · Fragments funcionals contrastats

**Generar/consultar PDF, QR o XML** · [Portada](README.md) · [UML](01-uml.md) · [Fitxa completa conservada](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-036.md)

## Identificació i estat

**DESENVOLUPAT · fragment parcial · 16/10/2026 · `5693958af0e6f79311f35b75797d9f0b5db231cd`.** Contracte local traspassat des de la fitxa/revisió existent; no revalida íntegrament la UC.

DOCUMENTAT: fragment consolidat. IMPLEMENTAT: només les branques citades. PROVAT: cap prova de negoci reexecutada en aquest traspàs. VERIFICAT: fonts/hashes i consistència documental. DESPLEGAT: no acreditat.

## Fitxa funcional

**Flux contrastat:** El worker reclama job i carrega snapshot congelat; recupera bytes publicats o invoca renderer i verifica extensió/contingut/storage; la consulta de metadades i la descàrrega autoritzada són passos diferents de generar.

**Límit de la lectura:** La negació antiga de worker i endpoint documental és desfasada. Hi ha processador, storage privat i servei de descàrrega; generar, custodiar i autoritzar els bytes continuen essent responsabilitats diferents.

### Afirmacions traspassades amb ID original

Es preserven els IDs i el text del fragment. Els identificadors SRC remeten a les fonts reproduïdes a continuació; la resta de la fitxa completa continua pendent en l’abast declarat.

- [UC36-FLOW-001] [CODI_PARCIAL] El worker reclama job i carrega snapshot congelat; recupera bytes publicats o invoca renderer i verifica extensió/contingut/storage; la consulta de metadades i la descàrrega autoritzada són passos diferents de generar. | Fonts: SRC-901, SRC-902 | Bloqueja tancament complet: SÍ

### Fonts SRC conservades

- SRC-901 | sif/src/Service/FiscalDocumentJobProcessor.php | SHA-256-LF: 380d25f9561ab7bd7b2f4b5167e4cfb897ed5ecb6300dbcb13085c4ad1c896c4 | OBSERVADA_TALL_LOCAL_2026_10_16
- SRC-902 | sif/src/Service/InvoiceDocumentAccessService.php | SHA-256-LF: 6106e38b51b93d4b4c8d56693726ae18e61e6a53b92677e996f7916d29e6f026 | OBSERVADA_TALL_LOCAL_2026_10_16

## UML

[Peces i antecedents UML existents](01-uml.md). El fragment textual no certifica tots els diagrames. Les vistes completes DESENVOLUPAT/FINAL i la revisió per pàgina/acció continuen amb els pendents del manifest.

## Traçabilitat, proves i evidències

[Origen funcional](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-036.md) · [Revisió prèvia i fonts](../../00-governanca-documental/revisio-funcional-139-uc-2026-10-16.json) · [Canvis previs per afirmació](../../00-governanca-documental/revisio-detallada-fluxos-139-uc-2026-10-16.json) · [Triatge de base](../../../00-control/04-auditories/triage-documentacio-pendent-142-uc-2026-10-16.json).

| Font de codi | SHA-256 del text normalitzat LF |
| --- | --- |
| [FiscalDocumentJobProcessor.php](../../../sif/src/Service/FiscalDocumentJobProcessor.php#L14) | `380d25f9561ab7bd7b2f4b5167e4cfb897ed5ecb6300dbcb13085c4ad1c896c4` |
| [InvoiceDocumentAccessService.php](../../../sif/src/Service/InvoiceDocumentAccessService.php#L11) | `6106e38b51b93d4b4c8d56693726ae18e61e6a53b92677e996f7916d29e6f026` |

Els tests de les revisions anteriors conserven el seu tall i abast; no es transformen en un PASS nou. Els fluxos que requereixen HTTP, MySQL, concurrència o serveis externs necessiten evidència específica.

## Pendents i criteri de tancament

### Definició i decisions

Les decisions específiques es conserven a la fitxa completa; abans de tornar a plantejar una pregunta antiga, reconciliar-la amb el registre i les PR de la UC. Les etiquetes antigues no acrediten una nova aprovació ni absència de codi.

### Implementació i verificació

**Criteri específic pendent:** Generar artefacte i comprovar hash/bytes/permís; un job en cua no ha de mostrar-se com document disponible.

Completar inventari de caller/pàgina/acció, autorització efectiva, alternatives i recuperació fora del fragment. No confondre una decisió pendent amb feina de programació o proves d’una regla ja acordada.

## Documents conservats

[Fitxa completa i apartats no traspassats](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-036.md) · [Revisió funcional anterior, amb navegació actualitzada](revisio-funcional-2026-10-16.md) · [Registre de decisions](../../../00-control/01-governanca/registre-decisions.md).

Aquest document és un extracte parcial amb fonts, no una segona fitxa completa. Els originals, les vistes històriques i la seva custòdia es conserven; els apartats no contrastats no s’eleven a vigents pel traspàs.
