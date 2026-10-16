# UC-001 · Fragments funcionals contrastats

**Emetre o reutilitzar factura** · [Portada](README.md) · [UML](01-uml.md) · [Fitxa completa conservada](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-001.md)

## Identificació i estat

**DESENVOLUPAT · fragment parcial · 16/10/2026 · `5693958af0e6f79311f35b75797d9f0b5db231cd`.** Contracte local traspassat des de la fitxa/revisió existent; no revalida íntegrament la UC.

DOCUMENTAT: fragment consolidat. IMPLEMENTAT: només les branques citades. PROVAT: cap prova de negoci reexecutada en aquest traspàs. VERIFICAT: fonts/hashes i consistència documental. DESPLEGAT: no acreditat.

## Fitxa funcional

**Flux contrastat:** InvoiceService valida el payload; dins TransactionRunner bloqueja orígens, cerca reús i comprova cobertura; reserva número i cadena només en emissió nova; crea graf, pagament inicial si existeix, job PDF i auditoria abans de retornar projeccions separades.

**Límit de la lectura:** Emissió i reús són responsabilitat del nucli; document, cobrament i acceptació AEAT tenen estats separats. La fitxa no pot presentar la disponibilitat del PDF com a condició equivalent a factura emesa.

### Afirmacions traspassades amb ID original

Es preserven els IDs i el text del fragment. Els identificadors SRC remeten a les fonts reproduïdes a continuació; la resta de la fitxa completa continua pendent en l’abast declarat.

- [UC01-FLOW-001] [CODI_PARCIAL] InvoiceService valida el payload; dins TransactionRunner bloqueja orígens, cerca reús i comprova cobertura; reserva número i cadena només en emissió nova; crea graf, pagament inicial si existeix, job PDF i auditoria abans de retornar projeccions separades. | Fonts: SRC-901, SRC-902, SRC-903, SRC-904 | Bloqueja tancament complet: SÍ

### Fonts SRC conservades

- SRC-901 | sif/src/Service/InvoiceService.php | SHA-256-LF: 65aa84ac7b7a6e09e67af17a4a3f0e85de7b46e31f46c6003d7dfc89173f7cdb | OBSERVADA_TALL_LOCAL_2026_10_16
- SRC-902 | sif/src/Repository/InvoiceRepository.php | SHA-256-LF: 7bbe4af54a8f1fa75bc833948d9487a8b4d9f0ab80ffe64e9575414ab865a9f4 | OBSERVADA_TALL_LOCAL_2026_10_16
- SRC-903 | sif/public/api/factures/issue.php | SHA-256-LF: 540c912e8152a2f8e4bfbe781984e710ca5559ba6fb1f78cc444f087190e2935 | OBSERVADA_TALL_LOCAL_2026_10_16
- SRC-904 | sif/src/Service/InvoicePayloadValidator.php | SHA-256-LF: b732528611968c57ffd9f2c43b424c64bbc928d16d5694b985de18972e2160ee | OBSERVADA_TALL_LOCAL_2026_10_16

## UML

[Peces i antecedents UML existents](01-uml.md). El fragment textual no certifica tots els diagrames. Les vistes completes DESENVOLUPAT/FINAL i la revisió per pàgina/acció continuen amb els pendents del manifest.

## Traçabilitat, proves i evidències

[Origen funcional](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-001.md) · [Revisió prèvia i fonts](../../00-governanca-documental/revisio-funcional-139-uc-2026-10-16.json) · [Canvis previs per afirmació](../../00-governanca-documental/revisio-detallada-fluxos-139-uc-2026-10-16.json) · [Triatge de base](../../../00-control/04-auditories/triage-documentacio-pendent-142-uc-2026-10-16.json).

| Font de codi | SHA-256 del text normalitzat LF |
| --- | --- |
| [InvoiceRepository.php](../../../sif/src/Repository/InvoiceRepository.php#L13) | `7bbe4af54a8f1fa75bc833948d9487a8b4d9f0ab80ffe64e9575414ab865a9f4` |
| [InvoiceService.php](../../../sif/src/Service/InvoiceService.php#L27) | `65aa84ac7b7a6e09e67af17a4a3f0e85de7b46e31f46c6003d7dfc89173f7cdb` |

Els tests de les revisions anteriors conserven el seu tall i abast; no es transformen en un PASS nou. Els fluxos que requereixen HTTP, MySQL, concurrència o serveis externs necessiten evidència específica.

## Pendents i criteri de tancament

### Definició i decisions

Les decisions específiques es conserven a la fitxa completa; abans de tornar a plantejar una pregunta antiga, reconciliar-la amb el registre i les PR de la UC. Les etiquetes antigues no acrediten una nova aprovació ni absència de codi.

### Implementació i verificació

**Criteri específic pendent:** Reintentar una emissió amb la mateixa clau i payload canviat; comprovar conflicte i absència de segon número, registre o cobrament.

Completar inventari de caller/pàgina/acció, autorització efectiva, alternatives i recuperació fora del fragment. No confondre una decisió pendent amb feina de programació o proves d’una regla ja acordada.

## Documents conservats

[Fitxa completa i apartats no traspassats](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-001.md) · [Revisió funcional anterior, amb navegació actualitzada](revisio-funcional-2026-10-16.md) · [Registre de decisions](../../../00-control/01-governanca/registre-decisions.md).

Aquest document és un extracte parcial amb fonts, no una segona fitxa completa. Els originals, les vistes històriques i la seva custòdia es conserven; els apartats no contrastats no s’eleven a vigents pel traspàs.
