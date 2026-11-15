# UC-036 / UC-078 — Incidència documental: QR a l'última pàgina (29/10/2026)

**Base de codi:** `main@6a92f061ab17684dd98edcfbee0cf2b31fc5a7f7`. **Tipus:** troballa de codi i evidència local contrastada amb instruccions oficials AEAT; **risc material de compliment en PDF multipàgina**, no prova de factura real desplegada. **No canvia codi ni aprova una decisió fiscal nova.** Responsable funcional i tècnic de correcció: front productor PDF/QR UC-078, amb acceptació documental UC-036.

## 1. Font oficial i distinció jurídica

- [BOE, Ordre HAC/1177/2024, art. 20](https://www.boe.es/buscar/act.php?id=BOE-A-2024-22138): el QR és representació que cal incorporar en factura impresa o imatge digital, amb llegenda VERI*FACTU condicionada a la modalitat. La factura estructurada incorpora URL com a camp, sense QR gràfic obligatori.
- [BOE, art. 21](https://www.boe.es/buscar/act.php?id=BOE-A-2024-22138): dimensió 30×30–40×40 mm, norma ISO/IEC 18004, correcció M; la seu electrònica AEAT pot publicar detalls de localització i presentació.
- [AEAT, FAQ de QR, actualitzada 21/10/2026](https://sede.agenciatributaria.gob.es/Sede/iva/sistemas-informaticos-facturacion-verifactu/preguntas-frecuentes/posibilidad-remision-informacion-factura-parte-receptor.html): a l'apartat **«¿Dónde debe figurar el Código QR dentro de la factura?»** explica que el QR tributari figura al principi de la factura, abans del contingut; si és multipàgina, apareix **una sola vegada a la primera pàgina, no en les següents**, amb les excepcions de col·locació descrites a la FAQ.

La FAQ és una orientació oficial de presentació publicada a la seu AEAT, **no és per si mateixa un nou article del BOE**. L'Ordre remet expressament la ubicació/presentació a especificacions de la seu. Per tant la divergència requereix revisió tècnica i de compliment, sense confondre la font ni afirmar un incompliment productiu ja provat.

## 2. Evidència de la contradicció

**Codi:** `sif/src/Service/VerifactuFiscalPdfRenderer.php::html()` construeix el document amb capçalera i metadades, una taula de conceptes `$rows`, el total, i **després** el bloc `<div class="qr">` que inclou PNG i llegenda. Per a una factura de múltiples pàgines, aquesta disposició desplaça el QR cap al final, no el situa abans del contingut.

**Evidència publicada:** `documentacio/05-proves-i-evidencies/UC-036/2026-10-27-local/optical.json` declara `status=PASS` quant a decodificació òptica, però també:

| Mostra local sintètica | `page_count` | `qr_page` | Col·locació esperada segons FAQ |
| --- | ---: | ---: | --- |
| `tfpdf-F1-MULTI.pdf` | 6 | **6** | **1** |
| `dompdf-F1-MULTI.pdf` | 5 | **5** | **1** |

Les altres sis mostres són d'una sola pàgina (`qr_page=1`). El registre d'evidència informa mida real d'uns 34,97 mm i URL coincident; per tant prova llegibilitat i dimensions locals, **no el criteri de posició de la factura multipàgina**. Aquest document no ha regenerat els PDFs ni verificat la seva ubicació en una instal·lació real.

**Decisió pròpia conflictiva:** `00-control/01-governanca/DEC-PDF-QR-FINAL-2026-10-12.md`, regla 6, accepta *«exactament un QR fiscal coincident, a qualsevol pàgina»*. És compatible amb la prova de llegibilitat, però no amb la ubicació a la primera pàgina descrita a la FAQ oficial. **No s'esborra ni s'altera l'ADR compartida en aquesta PR documental**: obrir revisió de decisió amb la propietària UC-078, registrar la substitució si s'aprova i preservar-ne la traça.

## 3. Impacte i gravetat

- **Confirmat a les mostres locals:** es compleixen hash/decodificació/mida, però el QR queda a l'última pàgina dels PDF multipàgina.
- **No acreditat:** que un PDF productiu real hagi estat emès en aquesta configuració ni que una factura d'un subjecte determinat estigui subjecta a aquest règim en el moment de l'emissió.
- **Risc alt:** les suites podrien continuar passant amb un PDF multipàgina mal ubicat perquè `PdfQrReadbackVerifier` admet qualsevol pàgina; això genera una **falsa confiança documental** si la seva sortida `PASS` es tracta com a conformitat completa.
- **No canvia** el dret d'accés HMAC, la custòdia immutable ni la regla de no reemetre factures per corregir una incidència documental. Qualsevol gestió de documents ja emesos és un procediment diferent i necessita anàlisi fiscal prèvia.

## 4. Criteris correctius proposats — PENDENTS DE DECISIÓ I IMPLEMENTACIÓ

| ID | Criteri d'acceptació proposat | Responsable | Estat |
| --- | --- | --- | --- |
| QR-POS-01 | PDF F1 normal mostra un únic QR a l'inici del document i a la primera pàgina | UC-078 | PENDENT |
| QR-POS-02 | PDF F1 de 100 línies, tFPDF i Dompdf, mostra QR únicament a la pàgina 1 | UC-078 | PENDENT |
| QR-POS-03 | Rectificatives R1 I/S i documents amb diversos blocs de conceptes segueixen el mateix criteri | UC-078/005 | PENDENT |
| QR-POS-04 | `PdfQrReadbackVerifier` (o el seu controlador de compliment) falla amb `qr_page > 1`, QR duplicat, QR absent o QR al final fora de l'emplaçament permès | UC-078, QA | PENDENT |
| QR-POS-05 | Validació de posició al PDF final rasteritzat, a més de contingut, mida i URL; cap resultat `PASS` quan incompleix els criteris aplicables | QA | PENDENT |
| QR-POS-06 | Actualització motivada de `DEC-DOC-2026-10-12-01`, amb registre de decisió superada/revisada quan s'aprovi | Governança UC-078 | PENDENT |
| QR-POS-07 | Prova al hosting TEST/PRE amb la versió instal·lada i un PDF sintètic multipàgina; acte datat amb SHA, page count, qr_page i rol lector | Operacions/QA | PENDENT |

**No programar un canvi fiscal només a partir d'aquesta PR**. Valorar la ubicació del QR al començament segons l'orientació AEAT, les excepcions d'emplaçament i els motors PDF suportats; registrar l'aprovació i fer les proves abans de considerar complet el productor.

## 5. Gate de tancament

**G-QR-POS-01 = BLOQUEJANT DE VALIDACIÓ PDF/QR**, perquè les evidències locals demostren una divergència amb la ubicació indicada a la FAQ AEAT. L'estat documental és **CONTRADICCIÓ IDENTIFICADA I TRAÇADA**, no **CONFORMITAT**.

Es manté independent el gate del QR segons modalitat (`VERI*FACTU` fix al builder), documentat a [15 — riscos](15-riscos-gates-i-tancament-2026-10-29.md). Els dos riscos són diferents: ubicació multipàgina i llegenda de modalitat.

**Dependències:** [10 — UML](10-uml-operatiu-2026-10-29.md), [12 — Matriu de proves](12-matriu-acceptacio-qa-2026-10-29.md), [14 — Matriu normativa](14-tracabilitat-fiscal-sif-2026-10-29.md), [17 — Acta documental](17-acta-verificacio-documental-estatica-2026-10-29.md), [UC-078](../UC-078/README.md).

**Cap canvi funcional realitzat. Cap merge a main.**

**Issue de seguiment creada:** [#1423 — UC-078/036 · QR multipàgina](https://github.com/orgmeriemprismacat-del/verifactu/issues/1423). És una proposta correctiva, no una autorització de merge o desplegament.
