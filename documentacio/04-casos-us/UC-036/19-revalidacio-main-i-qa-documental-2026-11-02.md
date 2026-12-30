# UC-036 — Revalidació de main, conciliació de PR i QA documental (02/11/2026)

**Estat:** acta documental additiva a PR #1415 (**DRAFT**). No substitueix les actes de 29/10 ni reobre decisions fiscals sense autorització. **No s'han executat tests funcionals PHP/Node/MySQL/HTTP, no hi ha connexió al hosting ni desplegament.**

## 1. Referències immutables i què s'ha executat

| Punt | SHA / resultat |
| --- | --- |
| `main` de l'auditoria original | `6a92f061ab17684dd98edcfbee0cf2b31fc5a7f7` |
| `main` observat el 02/11/2026 | `dd9fb575890413e0dae155faa0a2c60c76aef890` |
| HEAD anterior de la PR #1415 | `6ec0b6c9a34b5e0df4b64209337e8efb4023179f` |
| Commit de conciliació de main **cap a la branca**, no cap a main | `0f456283ec51e86baf238f4ead6b92c745b38131` |
| Pares del commit de conciliació | HEAD documental anterior + nou main |
| Diff posterior, `main...docs/auditoria-uc036-20261029` | 11 paths, tots sota `documentacio/04-casos-us/UC-036/`; **33 commits ahead / 0 behind** en el tall immediat després de conciliar |
| PR | [#1415](https://github.com/orgmeriemprismacat-del/verifactu/pull/1415) segueix oberta, DRAFT, `merged=false` |

### Com s'ha conciliat sense perdre canvis

1. Es va comprovar que els 11 paths modificats a la PR pertanyien exclusivament al dossier documental UC-036.
2. El `README.md` UC-036 de `main` era idèntic al blob de la base original. Els altres 10 fitxers són documents nous, absents a `main`.
3. Es va crear una **unió de Git** amb arbre basat en el nou `main` i amb exactament els blobs documentals de la PR, preservant la resta del repositori nou.
4. Es va actualitzar el ref de la branca **sense force**, amb comprovació del HEAD esperat. La comparació posterior va acreditar 0 behind, 11 paths documentals i cap diff funcional.

**Això és un merge de `main` cap a la branca documental, no una fusió de la PR a `main`.** No atribuir execucions ni funcionalitat nova a aquest commit de conciliació.

## 2. Revalidació per identitat de blobs

Es va comparar l'arbre Git de `main@6a92f061...` amb `main@dd9fb575...` per als **55 paths** existents d'aquesta selecció auditada:

- Dossier `documentacio/04-casos-us/UC-036/` original;
- serveis/repositoris de document, PDF/QR, worker, recuperació i custòdia, endpoint PAY;
- proxy/JavaScript i client de descàrrega INTRANET seleccionats.

**Resultat: 55/55 paths amb identificador de blob idèntic.** Inclou els executables `sif/src/Service/VerifactuFiscalPdfRenderer.php` (blob `540bee6465e1182a5864c5152ca5361bd672eb5a`) i `sif/src/Service/AeatInvoiceQrUrlBuilder.php` (blob `8c083352284616eb8eccafa94b8f2e8113f656cf`). El codi inspeccionat del circuit documental seleccionat **no ha canviat** entre aquests dos talls.

**Límit:** aquest control no afirma que els altres milers de fitxers del repositori, ni tots els possibles productors de `document_job`, hagin estat auditats. Tampoc no prova que el codi desplegat al hosting coincideixi amb `main` ni substitueix els tests.

## 3. Incidència QR multipàgina (encara oberta)

**Codi vigent a `main@dd9fb575...`:** `VerifactuFiscalPdfRenderer::html()` encara construeix el bloc de QR després dels conceptes i del total. `AeatInvoiceQrUrlBuilder::build()` continua retornant `verifactu_legend = VERI*FACTU` com a literal fix. El segon punt és **risc condicional de modalitat**, no prova que la via NO VERI*FACTU arribi a generar un PDF incompatible.

**Evidència local del 27/10, ja versionada** a `documentacio/05-proves-i-evidencies/UC-036/2026-10-27-local/optical.json`:

| Mostra | Pàgines | QR a pàgina | Estat llegibilitat | Estat ubicació |
| --- | ---: | ---: | --- | --- |
| `tfpdf-F1-MULTI.pdf` | 6 | 6 | PASS local | NO conforme amb orientació de primera pàgina |
| `dompdf-F1-MULTI.pdf` | 5 | 5 | PASS local | NO conforme amb orientació de primera pàgina |

**Font jurídica:** [Ordre HAC/1177/2024, arts. 20–21, BOE](https://www.boe.es/buscar/act.php?id=BOE-A-2024-22138): l'art.21 preveu que la Seu AEAT publiqui els detalls de posició i presentació. **Especificació publicada per AEAT:** [FAQ, «¿Dónde debe figurar el Código QR dentro de la factura?»](https://sede.agenciatributaria.gob.es/Sede/iva/sistemas-informaticos-facturacion-verifactu/preguntas-frecuentes/posibilidad-remision-informacion-factura-parte-receptor.html): QR únic al començament i, si és multipàgina, a la **primera pàgina**. Revisat el 02/11/2026.

La decisió interna `DEC-DOC-2026-10-12-01` accepta lectura del QR «a qualsevol pàgina» i requereix **revisió formal de governança** per no qualificar com a conforme un PDF multipàgina amb QR a l'última pàgina. La contradicció està identificada, no resolta. **Issue de propietat UC-078 [#1423](https://github.com/orgmeriemprismacat-del/verifactu/issues/1423) oberta**, amb criteris `QR-POS-01..07` a [dossier 18](18-incidencia-qr-primera-pagina-2026-10-29.md). El control de modalitat de la llegenda és independent i continua pendent.

**No s'ha canviat el renderer, el verificador QR, la decisió transversal, ni cap PDF custodiat.** No generar ni substituir silenciosament documents fiscals ja emesos com a resposta a aquest informe.

## 4. QA documental estàtica repetida sobre la branca conciliada

La inspecció del contingut actual de la branca i del seu arbre Git ha donat:

| Control estàtic | Resultat | Límits |
| --- | --- | --- |
| Fitxers Markdown UC-036 (inclosos quatre dossiers històrics i README) | **16** inspeccionats (inclosa aquesta acta) | No garanteix completitud funcional |
| Enllaços Markdown relatius comprovats contra l'arbre Git | **88** enllaços, **0** rutes inexistents | No valida anchors ni URL externes |
| Blocs de codi Markdown | Delimitadors equilibrats a tots 16 documents | No compila ni renderitza Mermaid |
| Mermaid dins tot el dossier | **10** blocs | 7 són al document UML 10; els altres són complementaris |
| Casos QA a la matriu 12 | **F01–F36, 36 IDs consecutius i únics** | No acredita execució de proves |
| Paths diferents de documentació en el diff PR vs main | **0** | No acredita desplegament |

Aquesta auditoria **sí** comprova rutes/estructura de documentació i identitat dels blobs seleccionats; **no** executa tests del programari ni certifica representació visual de Mermaid en GitHub. Per tant, `G-DOC-01` manté comprovació de render visual pendent, i `G-QA-03/G-OPS` continuen NO VERIFICATS.

## 5. Matriu delta requisit → evidència → propietari → estat

| Control | Evidència a la revisió 02/11 | Responsable | Estat |
| --- | --- | --- | --- |
| Codi documental integrat al nou `main` | Identitat de 55 blobs seleccionats + PR originals integrades | UC-036 / UC-078 / UC-080 | **ACREDITAT per a aquests paths**, no E2E |
| Documentació UC-036 reconciliada amb nou `main` | PR #1415, 12 paths documentals, behind=0 | Revisió documental | **PREPARADA EN PR**, no integrada |
| Navegació documental i matriu QA | 84 rutes vàlides, 36 IDs, fences equilibrats | Revisió documental | **PASS ESTÀTIC** |
| Posició QR multipàgina | Proves locals `qr_page=6/6`, `5/5`; renderer sense canvi | Productor UC-078 / governança | **BLOQUEIG DE CONFORMITAT PDF/QR**, #1423 |
| Llegenda segons modalitat SIF | Builder retorn fix sense prova d'abast de tots els productors | UC-078 + emissió fiscal | **RISC CONDICIONAL**, validar |
| Declaració responsable global i versió efectiva | Esborrany històric, sense verificació d'instal·lació | UC-046/083, SIF global | **PENDENT**, no una declaració UC-036 |
| Cron/CLI, storage privat, DDL i flags reals | Sense acta del hosting | Operacions PAY | **NO VERIFICAT** |
| Tests MySQL/HTTP/PDF/QR en hosting i CI | Evidències només locals del 27/10; aquesta revalidació no executa suites | QA / operacions | **PENDENT** |

## 6. Tancament i no duplicitat

**Veredicte documental al 02/11:** `DOCUMENTACIÓ PREPARADA EN PR`, coherent per al circuit observat, amb desviacions materials identificades; **encara no COMPLETA A MAIN**. **Validació operativa:** NO VERIFICADA. **Compliment PDF/QR multipàgina:** bloquejat per la posició demostrada en mostres locals, no per falta de descodificació. El dossier [09](09-auditoria-especificacio-i-tracabilitat-2026-10-29.md) conserva el tall original; aquesta acta és l'actualització additiva, sense substituir ni esborrar les evidències antigues.

**Pendents concrets:** (a) revisió visual Mermaid i enllaços d'àncores; (b) aprovar i resoldre #1423 al front UC-078; (c) examinar modalitat de tots els productors; (d) QA real TEST/PRE, worker/scheduler, configuració/DDL i declaració global; (e) revisió i eventual integració autoritzada de la PR #1415. No fer merge automàtic.

**Postflight final del mateix torn (02/11/2026):** després de crear aquesta acta i enllaçar-la al README, `main...branca` retorna **12 paths documentals exclusius UC-036, 35 commits ahead / 0 behind**, i el control estàtic final registra **16 Markdown, 88 enllaços relatius resolts, 0 absents, 10 blocs Mermaid, fences equilibrades i F01–F36 sense duplicats**. És un control de navegació i estructura, no de render en GitHub ni QA de codi.
