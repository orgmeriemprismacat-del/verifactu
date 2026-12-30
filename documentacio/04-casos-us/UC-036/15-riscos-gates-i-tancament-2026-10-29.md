# UC-036 — Registre de desviacions, gates i criteri de tancament (29/10/2026)

**Base de la revisió:** `main@6a92f061ab17684dd98edcfbee0cf2b31fc5a7f7`. **Branca documental:** `docs/auditoria-uc036-20261029` / PR #1415 (DRAFT). **Naturalesa:** auditoria de contingut del codi i de proves publicades; aquesta peça **no és una prova funcional executada** ni una nova decisió fiscal. No introdueix codi, permisos, flags, SQL, canvis d'algoritme o desplegament.

## 1. Troballes concretes que condicionen el tancament

| ID | Severitat / estatus | Fet contrastat | Què NO podem inferir | Evidència/acció per resoldre |
| --- | --- | --- | --- | --- |
| D36-01 | **ALTA, condicional** | `sif/src/Service/AeatInvoiceQrUrlBuilder.php::build()` retorna literalment `'verifactu_legend' => 'VERI*FACTU'`; `VerifactuFiscalPdfRenderer.php` imprimeix `qr['verifactu_legend']` independentment d'un argument explícit de modalitat a aquesta ruta. | **No** s'ha provat que un job NO VERI*FACTU pugui arribar al renderer. El codi pot quedar limitat a un únic mode per les vies upstream. **No** declarar incidència fiscal en producció sense provar la via. | Revisar tots els productors de `document_job` PDF i el mode real ofert; documentar guard d'exclusió de via incompatible o prova positiva/negativa de selecció de llegenda segons mode. [F36](12-matriu-acceptacio-qa-2026-10-29.md). |
| D36-02 | **ALTA, operativa** | `sif/scripts/run-document-worker.php` exigeix CLI i processa un job PDF per execució. L'entorn PAY-DEV disponible està restringit en el projecte, sense acreditació d'execució programada del worker. | Presència del fitxer a Git i en paquet FTP **no** significa que s'executi cron/CLI al hosting. | Acta del mecanisme autoritzat de llançament, usuari runtime, freqüència, bloqueig de concurrència i resultats en TEST/PRE. Si no és viable, registrar bloqueig del desplegament. |
| D36-03 | **ALTA, desplegament** | `sif/config/ENVIRONMENTS.md` fixa storage privat separat de `public/`; no existeix acta d'una instal·lació completa UC-036 amb flags/migracions aplicats i sessió real. | No declarar root privat, DB, permisos o HMAC configurats al servidor a partir del README. | Preflight d'entorn, comprovació no exposició URL privada, permisos físics, manifest de release i tests HTTP. |
| D36-04 | **MITJANA, proves** | Hi ha logs locals 41 MySQL PASS, 24 HTTP PASS, 8 PDF i 8 lectures òptiques, però no validació al hosting. `optical.json` indica metadades esperades aportades per usuari, no autentificades independentment. | No sumar aquests PASS com a CI, QA DEV/PRE, signatura de conformitat, ni resultat de l'execució actual. | Vincular SHA executat, logs d'exit code, generador, host, hash del PDF final i URL esperada obtinguda de snapshot de prova independent. |
| D36-05 | **MITJANA, documentació de dades** | `factura_documents` és creada per `2026_06_02_000001_create_sif_core.sql`, però el camp `STORAGE_REF` i els camps de versió/QR són una extensió posterior de `2026_09_16_000004_add_commercial_operation_and_fiscal_fields.sql`. | No basta el DDL inicial per fer funcionar `DocumentAccessRepository`, que selecciona `STORAGE_REF`. | Verificar esquema físic real, ordre de migracions i preflight sense mutacions; afegit a [09](09-auditoria-especificacio-i-tracabilitat-2026-10-29.md) i [F35](12-matriu-acceptacio-qa-2026-10-29.md). |
| D36-06 | **MITJANA, governança SIF** | La declaració responsable localitzada al repositori és un esborrany de 1.0.0 a `documentacio-pendent-validacio/01-compliment-aeat/`, sense evidència de versió instal·lada i declaració subscrita. | No exigir-ne una per cada UC, ni declarar-la subscrita perquè el codi de documents és a main. | El front transversal SIF/UC-046/083 ha de tancar la versió, actualitzar descripció de components i contrastar document/instal·lació. |
| D36-07 | **BAIXA, històric** | Documents de 18–27/10 descriuen components «només PR» que han estat promocionats selectivament per #1170/#1177/#1190/#1360/#1361. | No computar-los com a funcionalitat absent ni usar-los com a especificació vigent. | L'índex del dossier preserva l'històric, amb les addendes i els documents 09–14 com a referència actual. |
| D36-08 | **MITJANA, evidència GitHub** | Workflows UC-036 versionats però el dossier no té un resultat funcional de CI inequívoc sobre aquesta PR/HEAD. | Job present o fallit amb `steps=[]` no equival a proves de PHP/Node passades ni fallades. | Consultar logs de CI i estats associats al HEAD; obtenir execució reproduïble o deixar `NO VERIFICABLE`. |

### Precisió jurídica de D36-01

L'[article 20.1.b de l'Ordre HAC/1177/2024](https://www.boe.es/buscar/act.php?id=BOE-A-2024-22138) prescriu la llegenda per a factures emeses per sistemes VERI*FACTU. Que el builder QR retorni un literal fix és un **fet de codi**. Que existeixi una via pública o activa que processi modalitats incompatibles **no està demostrat**. Per tant, la troballa és **RISC CONDICIONAT/PENDENT COMPROVAR GATE**, no «incompliment confirmat». El filtre d'`InvoicePdfJobRecoveryService` que exclou `ESTAT_AEAT='NO_VERIFACTU'` cobreix **candidats de recuperació sense job** i **no prova** per si sol tots els productors.

Cap canvi de llegenda, mode, QR o política d'accés queda autoritzat per aquest document. Si la prova detecta un cas real, obrir incidència tècnica/fiscal del propietari del generador i una decisió explícita abans de modificar codi.

## 2. Matriu de gates: documentació, codi, validació i desplegament

| Gate | Requisit de pas | Estat al tall | Qui el pot tancar |
| --- | --- | --- | --- |
| G-DOC-01 | Dossier vigent, contracte, UML, normativa, matriu QA i índex sense duplicats ni contradiccions materials | **PREPARADA EN PR**, falta integrar i revisar render Mermaid | Revisió documental |
| G-DOC-02 | Cada afirmació de codi amb ruta i versió, i llegat marcat històric | **PREPARADA**, restants D36-01/D36-05 explicitats | Revisió documental + propietari UC |
| G-DEV-01 | Codi funcional UC-036 de perímetre intern integrat a main | **ACREDITAT AL SHA** per fitxers i PR fusionades | Propietari de codi |
| G-QA-01 | Proves locals amb logs, hash i font associada | **PARCIAL**, logs locals publicats, sense reexecució actual ni CI funcional confirmada | QA |
| G-QA-02 | F36 mode QR (gating i aplicabilitat de llegenda) | **NO VERIFICAT** | UC-078, emissor fiscal, validació fiscal |
| G-QA-03 | MySQL/HTTP/ACL/QR verificats al hosting de prova | **NO VERIFICAT** | QA / operacions |
| G-OPS-01 | Cron/CLI o llançador de worker real i segur | **NO VERIFICAT** | Operacions PAY |
| G-OPS-02 | Migracions de storage, arrel privada, flags, secrets i permisos de runtime provats al host | **NO VERIFICAT** | Operacions PAY / BD |
| G-SIF-01 | Modalitat/verificació jurídica, QR, declaració responsable del SIF instal·lat | **PENDENT GLOBAL**, no una declaració separada per la UC | Productor SIF / compliment |
| G-MERGE-01 | PR #1415 revisada, rebase/conflictes controlats, links i diagrames validats | **DRAFT**; no fusionada | Revisió de PR |

### Definicions de tancament

- **DOCUMENTACIÓ PREPARADA:** peces documentals proposades a la PR i enllaçades, però no incorporades a `main`.
- **DOCUMENTACIÓ COMPLETA:** totes les peces documentals aplicables i coherents integrades a `main` amb SHA posterior al merge, i desviacions materials descrites explícitament. No confondre-la amb conformitat SIF.
- **DESENVOLUPAMENT COMPLET:** responsabilitats del circuit intern implementades (estat de codi separat).
- **VALIDACIÓ FUNCIONAL/OPERATIVA COMPLETA:** proves sobre entorn, permisos, eines i configuracions reals amb evidències verificables; **no acreditada** en aquest tall.
- **CONFORMITAT LEGAL DEL SIF GLOBAL:** abast/versió/mode/declaració/respostes AEAT i altres obligacions globals verificats; **no es dedueix de UC-036**.

## 3. Traçabilitat de les evidències i acta de revisió pendent

No incorporar PDF real, NIF, domicili fiscal, tokens HMAC, `runtime-secrets.ini` ni dumps amb dades personals a Git. Una acta d'acceptació del hosting ha de conservar, com a mínim, aquesta fitxa redactada:

| Camp d'acta | Valor per omplir en la prova autoritzada |
| --- | --- |
| `UC / enllaç PR` | UC-036 / #1415 |
| `SHA font` | SHA exacte desplegat i manifest, **pendent** |
| `Entorn / host` | TEST o PRE autoritzat, **pendent** |
| `Mode SIF real` | VERI*FACTU / NO VERI*FACTU, amb evidència del guard, **pendent** |
| `BD/DDL` | Resultats de preflight, `STORAGE_REF`, no modificar BD, **pendent** |
| `Worker` | Via CLI/cron, job sintètic, replay i prova de recuperació, **pendent** |
| `Consulta` | Rol FULL/MINIMAL, HMAC, 4xx/5xx i auditoria, **pendent** |
| `PDF/QR` | Hash document real, URL del snapshot, mida, pàgina i lector independent, **pendent** |
| `QA/CI` | Llista de tests executats, exit codes i artefactes, **pendent** |
| `Aprovacions` | Responsable tècnic i fiscal per gates corresponents, **pendent** |
| `Estat final` | PASS / FAIL / NO VERIFICABLE / NO-GO, **encara no assignat** |

**Cap signatura, prova o validació s'ha inventat en aquest document.** Tota referència a tests locals es limita als registres ja presents a `documentacio/05-proves-i-evidencies/UC-036/2026-10-27-local/` i als dossiers històrics. No executar ni suggerir migracions destructives, emails, AEAT o canvis de flags per resoldre un buit documental.

## 4. Documents relacionats (font única per tema)

- [09 — Especificació i traçabilitat](09-auditoria-especificacio-i-tracabilitat-2026-10-29.md).
- [10 — UML operatiu](10-uml-operatiu-2026-10-29.md).
- [11 — API HTTP/HMAC](11-contracte-api-hmac-i-errors-2026-10-29.md).
- [12 — QA i acceptació](12-matriu-acceptacio-qa-2026-10-29.md).
- [13 — Runbook operatiu](13-runbook-operatiu-i-recuperacio-2026-10-29.md).
- [14 — Matriu Veri*Factu/SIF](14-tracabilitat-fiscal-sif-2026-10-29.md).
- [UC-078 — renderer i custòdia](../UC-078/README.md), [UC-080 — accés documental](../UC-080/README.md) i `sif/config/ENVIRONMENTS.md`.

## 5. D36-09 — Ubicació QR en PDF multipàgina (risc alt acreditat localment)

**Actualització 29/10/2026:** `VerifactuFiscalPdfRenderer.php::html()` dibuixa el QR darrere dels conceptes i del total. Els registres `documentacio/05-proves-i-evidencies/UC-036/2026-10-27-local/optical.json` situen el QR de F1 multipàgina a la pàgina **6/6** (tFPDF) i **5/5** (Dompdf). La FAQ AEAT actualitzada el **21/10/2026** indica QR únic al començament de la **primera pàgina**: [font oficial](https://sede.agenciatributaria.gob.es/Sede/iva/sistemas-informaticos-facturacion-verifactu/preguntas-frecuentes/posibilidad-remision-informacion-factura-parte-receptor.html). El BOE [Ordre HAC/1177/2024, arts.20–21](https://www.boe.es/buscar/act.php?id=BOE-A-2024-22138) remet a la seu per detalls de posició. `DEC-DOC-2026-10-12-01` accepta qualsevol pàgina, i s'ha de revisar formalment.

**Estat: BLOQUEIG DE VALIDACIÓ PDF/QR PER MULTIPÀGINA**, amb evidència sintètica local; cap prova de factures ja desplegades. No queda resolt pel PASS de lectura òptica. Correcció funcional al front UC-078, seguida a [issue #1423](https://github.com/orgmeriemprismacat-del/verifactu/issues/1423); documentació detallada a [18 — QR primera pàgina](18-incidencia-qr-primera-pagina-2026-10-29.md). Aquest risc és independent de D36-01 (llegenda segons modalitat). **No tocar el renderer ni la decisió transversal en aquesta PR documental.**
