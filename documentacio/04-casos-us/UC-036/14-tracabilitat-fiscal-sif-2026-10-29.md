# UC-036 — Matriu de traçabilitat fiscal SIF / Veri*Factu (29/10/2026)

**Base auditada:** `main@6a92f061ab17684dd98edcfbee0cf2b31fc5a7f7`. **Estat:** nova peça documental proposada a PR #1415; **no certificació legal ni evidència d'entorn desplegat**. Classificació de la UC: **impacte fiscal indirecte i documental**. L'emissió, el registre fiscal, la cadena i el transport AEAT són responsabilitat d'altres UC. Aquest document separa **obligació normativa**, **decisió del projecte**, **codi** i **prova**.

## 1. Fonts oficials contrastades

1. [RD 1007/2023, text consolidat al BOE](https://www.boe.es/buscar/act.php?id=BOE-A-2023-24840): arts. 7–13, 15–17 segons modalitat i obligacions globals del SIF (especialment art. 13 sobre declaració responsable). Les obligacions depenen del subjecte i modalitat; no pressuposar aplicabilitat plena a tot document antic.
2. [Ordre HAC/1177/2024, text consolidat al BOE](https://www.boe.es/buscar/act.php?id=BOE-A-2024-22138): art. 15 per a contingut/disponibilitat de declaració responsable; arts. 20–21 per a representació de factura en paper o imatge digital i QR.
3. [AEAT — Qüestions sobre QR, representació i receptor](https://sede.agenciatributaria.gob.es/Sede/iva/sistemas-informaticos-facturacion-verifactu/preguntas-frecuentes/posibilidad-remision-informacion-factura-parte-receptor.html): distinció PDF no estructurat / factura electrònica estructurada i QR/URL.
4. [AEAT — Modalitats VERI*FACTU](https://www3.agenciatributaria.gob.es/Sede/iva/sistemas-informaticos-facturacion-verifactu/preguntas-frecuentes/sistemas-verifactu.html): diferències d'enviament i consulta.
5. [Portal oficial SIF/Veri*Factu](https://sede.agenciatributaria.gob.es/Sede/iva/sistemas-informaticos-facturacion-verifactu.html): FAQs i especificacions tècniques actualitzables.

**Consulta de referències oficials:** 29/10/2026. Per a una aprovació jurídica, verificar la versió oficial publicada al BOE i les actualitzacions AEAT posteriors al tall. Una notícia sobre possible ajornament normatiu no equival per si sola a una modificació ja vigent; no fixar un termini a partir d'una previsió.

## 2. Matriu obligació / responsabilitat / codi / prova

| ID | Font i classificació | Obligació o control | Responsable real | Codi o decisió | Prova i estat |
| --- | --- | --- | --- | --- | --- |
| SIF-QR-01 | **Normativa** — HAC arts. 20–21 | Factura en suport paper o imatge digital: QR incorporat quan aplica el RRSIF | UC-078 / UC-036 | `VerifactuFiscalPdfRenderer.php` | 8/8 PDFs locals; **host pendent** |
| SIF-QR-02 | **Normativa** — HAC art. 21.1 | QR amb mida de 30×30 a 40×40 mm, ISO/IEC 18004 i correcció d'errors M | UC-078 | `AeatInvoiceQrUrlBuilder`, renderer, QR encoder | 8/8 lectures òptiques locals i mida, **host pendent** |
| SIF-QR-03 | **Normativa** — HAC art. 21.2 | URL de QR amb NIF emissor, sèrie/número, data expedició, import total | UC-078 / font fiscal upstream | Builder QR des de snapshot; `InvoiceDocumentSnapshotRepository` | Comparar URL exacta snapshot amb PDF; local positiu, **host pendent** |
| SIF-QR-04 | **Normativa** — HAC art. 20.1.b | Llegenda «VERI*FACTU» o equivalent **només en modalitat VERI*FACTU**, si correspon | UC-078 + configuració modalitat global | `AeatInvoiceQrUrlBuilder::build()` retorna literal `VERI*FACTU`; el renderer la imprimeix **sense un paràmetre de modalitat explícit en aquesta via** | **RISC CONDICIONAT**: cal provar gating de productor; no és prova que el mode no-VERI*FACTU estigui habilitat |
| SIF-QR-05 | **Normativa** — HAC art. 20.2 | Factura estructurada intersistemes: URL en camp independent, sense necessitat d'imatge QR | Fora d'abast destinatari PDF de UC-036 | DEC-UC078-FORMATS: no Facturae destinatari | **NO APLICABLE** a l'artefacte PDF actual; revisar si s'amplia l'abast |
| SIF-REG-01 | **Normativa global** — RD 1007/2023 arts. 9 i següents | Registre d'alta/rectificació, encadenament/inalterabilitat quan correspon | Emissor SIF i UC fiscals | `factura`, `factura_registres`, `fiscal_queue` | **No es valida en UC-036**; enllaçar expedient global |
| SIF-REG-02 | **Normativa global** — modalitat aplicable | AEAT: registres XML, enviament, respostes, reintents, estat | UC-054 / UC-077 i SIF global | `fiscal_queue`, transport AEAT | **No és operació de descàrrega**; proves globals independents |
| SIF-DECL-01 | **Normativa global** — RD art. 13, HAC art. 15 | Declaració responsable identificada per sistema/versió, accessible i verificable | Productor SIF / UC-046/083 i responsables | Esborrany `documentacio-pendent-validacio/01-compliment-aeat/declaracio-responsable-sif-prisma.md` | **Borrador 1.0.0 NO subscrit**; host/versió pendent |
| SIF-EVENT-01 | **Normativa global condicionada a modalitat** — RD arts. 8/14 i desenvolupament | Registres d'esdeveniments exigits segons modalitat, traçabilitat i consulta | SIF global i altres UC | No assimilar automàticament `fiscal_document_access` als registres legals | **No certificat per UC-036** |
| SIF-QR-06 | **Evidència pendent** — art. 20 | Validar que totes les factures admeses pel worker es troben en el mode per al qual la llegenda és admissible | Emissor/worker/documentació de modalitat | `AeatInvoiceQrUrlBuilder`, `VerifactuFiscalPdfRenderer`, punts d'enqueue | **NO VERIFICABLE al tall**: cap prova específica de via NO VERI*FACTU presentada en aquesta auditoria |
| INT-DOC-01 | **Decisió d'enginyeria** | Custòdia privada, bytes originals immutables i hash SHA-256 del fitxer | UC-078 / UC-055 / UC-036 | `PrivateDocumentWriter/Store`, `DocumentRepository` | MySQL 41 i SQLite 31 locals; host pendent |
| INT-DOC-02 | **Decisió de seguretat** | HMAC i anti-replay, scope FULL, ID canònic, `no-store` | UC-080 / UC-036 | Endpoint PAY + proxy INTRANET | HTTP 24 locals; host pendent |
| INT-DOC-03 | **Decisió de qualitat** `DEC-DOC-2026-10-12-01` | Decodificar QR dels bytes del PDF final rasteritzat, URL exacta, pàgina i mida | UC-078 / UC-036 | `PdfQrReadbackVerifier`, verificadors CLI | 8/8 local; **no substituir host** |
| INT-DOC-04 | **Decisió arquitectònica** `DEC-DOC-RETRY-2026-10-12-01` | Recuperar PDF publicat després de crash sense re-render de bytes diferents | UC-055 / UC-078 / UC-036 | `FiscalDocumentJobProcessor`, `DocumentJobRepository` | MySQL 41 local; host pendent |
| INT-DOC-05 | **Decisió funcional** `DEC-UC078-FORMATS-2026-10-16-01` | Destinatari: PDF amb QR integrat; no XML/Facturae ni PNG QR separats | UC-078 / UC-036 | Policies de format i UI | Proves de format compartides; extenció NO aprovada |
| INT-DOC-06 | **Traçabilitat interna** | `fiscal_document_access` i `sif_audit_event` per accessos/intents no resolts | UC-080 / UC-036 | Repositoris i endpoint | MySQL/HTTP locals; host pendent |

**Precisions:**
- El registre legal d'alta/anul·lació i el document PDF **no són el mateix objecte**. El PDF s'obté del snapshot fiscal de la factura ja existent; la seva generació o recuperació no pot desencadenar una segona ALTA.
- El QR del PDF no és el fitxer XML de comunicació amb l'AEAT. El selector genèric `PDF|XML|QR` en certes taules/repositoris **no habilita** lliurament d'XML o QR independent.
- La comprovació òptica independent del PDF final és una **exigència de qualitat acordada internament** per demostrar que el QR normatiu és realment llegible; la norma fixa llegibilitat, contingut, mida i nivell, però no prescriu exactament el pipeline Poppler/zbarimg ni el test de vuit factures.
- `fiscal_document_access` protegeix l'entrega i la traçabilitat operativa, **no s'acredita per si mateix com a registre normatiu de facturació/esdeveniments**.
- La mateixa declaració responsable del SIF cobreix els components realment instal·lats de UC-036; **no** crear una declaració separada per UC.

## 3. Recorregut fiscal i documentació compartida

```mermaid
flowchart LR
  E["UC emissora SIF"] --> F["factura + snapshot fiscal congelat"]
  F --> A["ALTA/registre SIF i cua AEAT (altres UC)"]
  F --> J["document_job PDF UC-036/078"]
  J --> P["PDF amb QR"]
  P --> C["Custòdia hash verificada"]
  C --> D["Descàrrega FULL, HMAC, auditoria UC-080"]
  D -. "no genera ALTA ni reenviament" .-> A
```

No hi ha dependència funcional de recepció d'ACK AEAT per a **tota** descàrrega documentada aquí; el PDF representa l'estat fiscal congelat i el mode configurat. Els estats `SENT`, `ACCEPTED` i `REJECTED` del canal AEAT s'han d'examinar en els casos d'ús del transport fiscal, mai inferir que `SENT = ACCEPTED`.

## 4. Evidències necessàries abans de declarar conformitat d'entorn

1. Identificar **subjecte obligat i modalitat real** de la instal·lació i requisits aplicables, amb font BOE vigent i data.
2. Verificar correspondència del PDF final i del snapshot SIF per a NIF emissor, número/sèrie, data, import, receptor, conceptes, operació i rectificativa (quan aplica).
3. Verificar posicionament QR, dimensions efectives 30–40 mm, contingut d'URL (NIF, sèrie/número, data, import), correcció M i llegenda només si correspon a mode VERI*FACTU.
4. Capturar amb dades sintètiques el PDF **real de l'entorn objectiu**, SHA-256 contra custòdia i readback òptic de cada cas exigit.
5. Verificar generació i preservació de documents d'original i rectificativa diferents; no reconstruir l'original amb dades canviades.
6. Validar conservació, còpies i recuperació de bytes privats sota autorització, sense URL directa a `private/`.
7. Confirmar en expedient **global** els registres ALTA/ANUL·LACIÓ, encadenament, còpia/consulta i AEAT segons mode; la UC no n'acredita l'execució.
8. Confirmar la declaració responsable efectiva **de la versió instal·lada**, les seves dades/parts de sistema i la disponibilitat dins del SIF (RD art.13; HAC art.15). L'esborrany 1.0.0 no basta.
9. Registrar resultats PASS/FAIL, data, autoritzacions i manifest de release, sense secrets ni dades personals. Si falta una evidència essencial, estat **NO VERIFICAT**.

## 5. Desviacions i riscos coneguts

| Punt | Risc | Situació |
| --- | --- | --- |
| Proves locals contra codi del 27/10 | Divergència amb host, permisos o versions de binaris | **VALIDACIÓ HOST PENDENT** |
| QR al PDF final | La generació de PNG no garanteix lectura dins del PDF d'un host | Controls locals 8/8; host pendent |
| Mida/URL/mode de QR | Error fiscal si la instal·lació difereix de configuració i snapshot | Captura i comparació fiscal pendent |
| PHP CLI i scheduler | Un job pot quedar PENDING/RETRY si no s'executa el worker | Activació operativa no demostrada |
| Declaració responsable 1.0.0 | Esborrany pot descriure formats generals que no concorden amb la versió/funció implantada | **Revisió global pendent**, no modificar aquí |
| Cua AEAT i registres SIF | Una prova documental no prova remissió o integritat legal de tots els registres | Front global independent |

**Dependències de coneixement:** [UC-078](../UC-078/README.md) · [expedient de compliment AEAT](../../06-compliment-aeat/README.md) · [decisió PDF+QR](../../../00-control/01-governanca/DEC-UC078-FORMATS-2026-10-16.md) · [decisió lectura òptica](../../../00-control/01-governanca/DEC-PDF-QR-FINAL-2026-10-12.md).

**Aquesta matriu no aprova cap canvi d'interpretació fiscal ni substitueix assessorament fiscal.** El lliurament que documenta es limita al PDF fiscal amb QR de la factura ja emesa.

## 6. Risc material identificat en el contrast de codi

La implementació de la llegenda és **incondicional en el builder** (`'verifactu_legend' => 'VERI*FACTU'`) i el renderer l'inclou al PDF. L'article 20.1.b de l'Ordre HAC/1177/2024 prescriu la llegenda en la modalitat VERI*FACTU. El filtre d'`InvoicePdfJobRecoveryService` exclou explícitament `ESTAT_AEAT='NO_VERIFACTU'` dels candidats de **recuperació de jobs absents**, però aquest filtre no acredita per si mateix el gating de **totes** les vies d'alta de job ni l'activació real de modalitats. Cal revisar els productors, configuració i test de cada via; no es conclou un defecte explotable sense reproducció.

**Acció documental/QA:** inventariar les rutes d'enqueue, prova positiva VERI*FACTU i prova negativa si la modalitat no-VERI*FACTU és oferta; si no és oferta, documentar el guard d'entrada que en garanteix l'exclusió. Vegeu [15 — riscos i gates](15-riscos-gates-i-tancament-2026-10-29.md) i [12 — matriu funcional](12-matriu-acceptacio-qa-2026-10-29.md).

## 6. Addenda sobre ubicació del QR a la primera pàgina (29/10/2026)

**Font AEAT oficial posterior al criteri intern de 12/10:** [FAQ «¿Dónde debe figurar el Código QR dentro de la factura?» — actualitzada 21/10/2026](https://sede.agenciatributaria.gob.es/Sede/iva/sistemas-informaticos-facturacion-verifactu/preguntas-frecuentes/posibilidad-remision-informacion-factura-parte-receptor.html). Indica un únic QR al començament de la factura i, en multipàgina, a la **primera pàgina**. L'Ordre HAC/1177/2024 art. 21.1 remet els detalls d'ubicació/presentació a la seu electrònica. **Aquesta addenda no converteix la FAQ en un article nou del BOE**, però la tracta com a especificació oficial a contrastar.

**Troballa de codi/evidència:** `VerifactuFiscalPdfRenderer.php` col·loca el bloc QR després de la taula i total; en `optical.json`, `tfpdf-F1-MULTI.pdf` té `qr_page=6/6` i `dompdf-F1-MULTI.pdf` `qr_page=5/5`. La decisió `DEC-DOC-2026-10-12-01` accepta QR a qualsevol pàgina, i cal sotmetre'n la revisió a aprovació. **NO ES POT CONSIDERAR CONFORME la ubicació multipàgina només pel PASS de readback òptic**.

**Seguiment:** [18 — anàlisi completa](18-incidencia-qr-primera-pagina-2026-10-29.md) i [issue #1423](https://github.com/orgmeriemprismacat-del/verifactu/issues/1423). Valorar en UC-078 modificació del renderer i prova negativa automàtica de `qr_page > 1`, amb imatges finals sintètiques i validació TEST/PRE. Aquesta PR no altera el codi ni la decisió aprovada.
