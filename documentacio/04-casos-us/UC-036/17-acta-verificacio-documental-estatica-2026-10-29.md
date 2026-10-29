# UC-036 — Acta de verificació documental estàtica (29/10/2026)

**Base de contrast funcional:** `main@6a92f061ab17684dd98edcfbee0cf2b31fc5a7f7`. **Candidata:** `docs/auditoria-uc036-20261029`, PR #1415 (DRAFT). **Tipus de validació:** inspecció de fonts GitHub i comprovacions documentals estàtiques; **NO** prova PHP, Node, MySQL, HTTP, render Mermaid ni hosting. No equival a signatura o a certificació del SIF.

## 1. Comprovacions executades en aquesta continuació

| Control | Mostra inspeccionada | Resultat | Límit |
| --- | --- | --- | --- |
| Existència de fitxers de la UC | Arbre de la branca documental | PASS: `07/08/09/10/11/12/13/14/15/16/17/18/README` i dossiers locals preexistents | No acredita qualitat del codi ni E2E |
| Enllaços Markdown **relatius** | Fitxers Markdown de `documentacio/04-casos-us/UC-036/` comparats amb paths de l'arbre GitHub | **0 rutes relatives inexistents** en el conjunt inspeccionat | No comprova fragments `#anchor`, permisos o URLs externes |
| Blocs de codi delimitats | Fitxers Markdown de la carpeta UC-036 | PASS: fences d'obertura/tancament equilibrades | No compila Mermaid |
| Capçaleres dels diagrames | `10-uml-operatiu-2026-10-29.md` | PASS estàtic: 7 blocs Mermaid (casos d'ús/activitat/seqüència/2 estats/classes/ER) amb tipus reconegut | **Render real a GitHub NO EXECUTAT** |
| Transicions errònies `PROCESSING → PENDING` | Blocs Mermaid del dossier UC-036 | No s'ha detectat aquesta transició obsoleta als blocs nous | És cerca textual, no model checking |
| Matriu funcional | `12-matriu-acceptacio-qa-2026-10-29.md` | **36 casos únics F01–F36, consecutius, 0 duplicats** | No s'executa cap dels tests |
| Separació de processos | `10-uml-operatiu-2026-10-29.md` | Activitat i seqüència reconcilien productor de PDF i lector sota petició independent | Validació semàntica per inspecció, sense runtime |
| ER documental | Migracions SIF inspeccionades | `STORAGE_REF` i camps de versió/QR atribuïts al DDL additiu `2026_09_16_000004` | Esquema físic PAY-DEV/PRE/PROD no consultat |

**Procedència:** les comprovacions s'han efectuat consultant fitxers i arbre del repositori amb la connexió GitHub, sobre els continguts del tall declarat. Es tracta de controls d'integritat/navegació de documentació, no de suites automàtiques locals del projecte. Els SHA de la PR evolucionen mentre s'hi afegeix aquesta acta: el **SHA auditat del codi funcional és fix** i el cap de la PR s'ha de tornar a llegir en revisar-la.

## 2. Fonts tècniques confrontades

- `sif/src/Repository/DocumentJobRepository.php`: `ensurePending` insereix PENDING, `claimNext` admet PENDING/RETRY, `fail` transita a RETRY/ERROR i `recoverStaleProcessing` recupera PROCESSING caducat.
- `sif/src/Service/FiscalDocumentJobProcessor.php`: consumeix el job, recupera bytes publicats o renderitza, confirma READY + COMPLETED en SQL separadament del filesystem.
- `sif/src/Service/InvoiceDocumentAccessService.php`, `sif/public/api/documents/download.php` i `intranet/ajax/alumnes/sifDocument.php`: accessos FULL PDF READY/ARCHIVED, HMAC intern, audit abans de byte, no-store.
- `sif/database/migrations/2026_06_02_000001_create_sif_core.sql`; `2026_09_15_000003_add_functional_audit_control.sql`; `2026_09_16_000004_add_commercial_operation_and_fiscal_fields.sql`: esquema i addició de STORAGE_REF.
- `documentacio/05-proves-i-evidencies/UC-036/2026-10-27-local/`: logs locals previs, **no reexecutats** en aquesta acta.

## 3. Requisits oficials contrastats, separats de validació del renderer

- [Ordre HAC/1177/2024, BOE, articles 20 i 21](https://www.boe.es/buscar/act.php?id=BOE-A-2024-22138): QR en factura/imatge digital, llegenda en modalitat VERI*FACTU, mida 30×30–40×40 mm, correcció M, URL fiscal. El text consolidat és informatiu i s'ha de comprovar contra la publicació oficial per a l'aprovació jurídica.
- [RD 1007/2023, BOE, article 13](https://www.boe.es/buscar/act.php?id=BOE-A-2023-24840) i article 15 de l'Ordre: declaració responsable per sistema/versió, no per cada UC.
- [AEAT FAQ, actualitzada el 21/10/2026](https://sede.agenciatributaria.gob.es/Sede/iva/sistemas-informaticos-facturacion-verifactu/preguntas-frecuentes/posibilidad-remision-informacion-factura-parte-receptor.html): la factura PDF no estructurada conté QR; el QR se situa al començament i, per a multipàgina, a la primera pàgina.

**Troballa nova:** les evidències sintètiques del projecte mostren el QR a l'última pàgina en els PDF multipàgina. Vegeu [18 — Incidència documental i risc de compliment QR](18-incidencia-qr-primera-pagina-2026-10-29.md). Aquest **no és un PASS normatiu** pel fet que el QR es pugui llegir òpticament.

## 4. Gates no superats per aquesta acta

- **G-DOC:** queda verificar el render visual real de Mermaid a GitHub i la revisió per un responsable; la PR continua DRAFT.
- **G-QA:** reexecutar proves funcionals quan hi hagi entorn; no atribuir PASS nous.
- **G-QR:** resoldre contradicció QR última pàgina vs criteri oficial actualitzat (vegeu document 18).
- **G-OPS:** verificar cron/CLI, secrets, flags, DDL aplicat i custòdia segura del hosting.
- **G-SIF:** confirmar modalitat VERI*FACTU / NO VERI*FACTU, versió instal·lada i declaració responsable global; no queda tancat per aquest control.

**Veredicte:** integritat documental estàtica **PASS condicionat**, coherència fiscal/operativa **PENDENT**, paquet documental **PREPARAT EN PR, NO MAIN**. No fer merge ni desplegament com a conseqüència automàtica d'aquesta acta.

## 5. Actualització final de control — després d'afegir incidència QR

Comprovació estàtica repetida sobre l'arbre de la PR amb documents 17 i 18 inclosos: **0 rutes Markdown relatives inexistents**, fences Markdown equilibrats, **7 blocs Mermaid al dossier UML 10** (10 blocs Mermaid en total a la carpeta incloent diagrames històrics/annexos) i **36 casos F01–F36 sense duplicats**. La comparació amb `main` retorna únicament fitxers documentals de la carpeta UC-036. **No** s'ha verificat el render real de Mermaid ni executat cap prova de runtime.

**Desviació material ara vinculada a seguiment extern:** [issue #1423 — QR multipàgina](https://github.com/orgmeriemprismacat-del/verifactu/issues/1423) i [document 18](18-incidencia-qr-primera-pagina-2026-10-29.md). Els 8/8 readbacks locals no certifiquen la posició exigida per l'orientació AEAT; els dos PDFs multipàgina mostraven el QR a l'última pàgina. Fins a resoldre-ho, mantindre `G-QR-POS-01` com a **BLOQUEJANT PER CONFORMITAT PDF/QR**, diferent de l'estat del codi de descàrrega HMAC i del tancament del dossier intern.
