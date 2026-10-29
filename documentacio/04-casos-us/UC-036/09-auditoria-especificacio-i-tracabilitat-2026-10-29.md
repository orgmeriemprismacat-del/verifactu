# UC-036 — auditoria, especificació vigent i traçabilitat documental (29/10/2026)

**Tall auditat:** `main@6a92f061ab17684dd98edcfbee0cf2b31fc5a7f7` (arbre `4624444fb3da8305588bcf9f6050acf23c6c303c`). **Estat del document:** CANDIDAT en PR documental; no és autoritat de `main` fins que s'integri. **Desenvolupament:** circuit intern PDF/QR/custòdia/HMAC integrat; proves locals de 27/10 registrades, hosting i desplegament NO VERIFICATS. Sense canvi de codi, migracions o decisions fiscals.

## 1. Identificació, actors, abast i impacte fiscal

**UC-036 — Generar i consultar documents fiscals**: a partir d'una factura SIF ja emesa i del seu snapshot immutable, produir i custodiar un PDF fiscal amb QR incorporat; exposar-ne l'estat/metadades; permetre la descàrrega interna autoritzada, íntegra i auditada. Actors: servei emissor SIF (productor del job), worker CLI, operador autenticat INTRANET amb scope `FULL`, servei API intern HMAC, sistema d'auditoria; el lector `MINIMAL` no pot obtenir bytes. Una persona externa/alumne no hereta aquest dret: els grants i endpoints externs tenen altres contractes/UC, especialment UC-080.

**Impacte fiscal: indirecte i documental**. No emet ni rectifica factures, no assigna numeració, no crea ALTA/ANUL·LACIÓ fiscal, no modifica hash de registres ni envia XML AEAT, no cobra ni retorna diners. Aquestes operacions són upstream i tenen les seves UC. El PDF ha de representar la factura ja confirmada. No confondre `XML` de la interfície genèrica de metadades amb XML de registre AEAT ni habilitar Facturae; decisió de formats `DEC-UC078-FORMATS-2026-10-16-01`.

**Precondicions:** factura amb UUID i snapshot fiscal congelat vàlids; configuració privada segura i motor PDF/QR per a generació; `document_job` disponible i compatible; per consulta, document PDF amb ID decimal canònic i estat `READY|ARCHIVED`, identitat HMAC/replay validada i scope `FULL` resolt pel servidor. El flag `SIF_UC080_DOCUMENT_ENABLED` protegeix l'entrada INTRANET, no és prova de disponibilitat efectiva al hosting.

**Postcondicions satisfactòries:** `document_job` `COMPLETED` i fila `factura_documents` `READY`, bytes privats no buits verificats amb SHA-256, factura fiscal immutable intacta; en una descàrrega autoritzada, `fiscal_document_access` durable abans d'enviar bytes i resposta PDF amb `no-store`. `ARCHIVED` és llegible sota la mateixa ACL. Un intent fallit no reemet factura ni modifica els seus registres.

## 2. Flux principal real i dades

1. Emissor SIF crea o reutilitza `document_job` de la factura amb `UUID_FACTURA`, tipus `PDF`, versió de generador, `IDEMPOTENCY_KEY` i `CORRELATION_ID`. L'enqueue fiscal i les seves transaccions pertanyen a la UC emissora.
2. `sif/scripts/run-document-worker.php` comprova root privat fora del DocumentRoot abans d'accedir a SQL i executa només jobs PDF. `FiscalDocumentJobProcessor` recupera leases obsolets i reclama el següent job en transacció; carrega `InvoiceDocumentSnapshotRepository::loadFrozen`.
3. Si existeixen bytes prèviament publicats, comprova i reutilitza els originals: mai renderitza un altre PDF per sobreescriure'ls. Altrament `VerifactuFiscalPdfRenderer` produeix PDF amb QR, i `PrivateDocumentWriter` publica bytes privats immutables. El punt de publicació a filesystem i el commit MySQL NO són una única transacció: el recovery reconcilia el crash.
4. Sota lock i comprovació de lease, registra la metadada documental amb estat `READY`, compara el SHA-256 i completa el job. Els errors operacionals programen retry/backoff o incidència terminal sense alterar factura.
5. `InvoiceReadRepository` exposa metadades a la consulta UC-007. INTRANET només mostra «Descarregar» per tipus `PDF`, estat `READY|ARCHIVED` i ID 1…2147483647; és una condició de presentació, no ACL.
6. `intranet/ajax/alumnes/sifDocument.php` requereix canal habilitat i crida a PAY/SIF signada. `sif/public/api/documents/download.php` rebutja GET (405) i bodies >128 KiB (413), autentica HMAC i replay abans de validar JSON/ID, resol `FULL` i crida `InvoiceDocumentAccessService`.
7. El servei verifica document, factura i relacions, format PDF i estat READY/ARCHIVED, path privat/symlink, mida efectiva, hash SHA-256 i bytes `%PDF-` amb `%%EOF` final; escriu `fiscal_document_access` durable abans de retornar bytes. PAY i proxy INTRANET imposen `private, no-store`, `nosniff`.

**Entrades:** UUID de factura/versió de generador/correlació per al productor; `document_id` canònic, POST intern signat, claims d'actor i scope resolt per a consum. **Sortides:** ID, hash, estat, bytes PDF, codis d'error tipificats i registres d'accés. L'ID no és secret ni substitut d'autorització.

## 3. Fluxos alternatius, errors i estats

| Situació | Contracte implementat / límit |
| --- | --- |
| Job duplicat mateixa factura/tipus/versió | Reutilitzar idempotència; una discrepància persistida és conflicte, no nova emissió |
| Crash després de publicar fitxer però abans del commit | Recuperar i verificar els mateixos bytes; no sobreescriure ni re-renderitzar |
| Worker concurrent / lease caducat | Lock i comprovació d'intent abans de completar; el perdedor no publica una versió diferent |
| Fallada temporal renderer/storage | Retry limitat, backoff i incidència en esgotament; factura prèvia intacta |
| Document `CREATED` o job encara pendent | Mostrar no disponible; no retornar bytes |
| Document `ARCHIVED` validat | Descàrrega interna possible amb autorització equivalent a READY |
| ID `01`, `1abc`, zero, decimal o `>2147483647` | Rebuig; cap conversió permissiva amb `parseInt` |
| HMAC/replay/JSON/mètode/body invàlid | Resposta denegada/invalidada, política no-store; els intents sense document resolt es registren al journal transversal quan existeix PDO |
| Scope `MINIMAL`, factura aliena, XML/QR separat | 403 sense bytes; només PDF destinatari autoritzat |
| Absència de fitxer, symlink, ruta externa, hash desigual, PDF invàlid | Fallada fail-closed; auditoria d'intent resolt abans de no servir bytes |
| Fallada de persistència d'auditoria | No lliurar bytes; no acceptar autocommit absent ni errors PDO silenciosos |
| Endpoint llegat `descarregaFactura.php` | Retirat: GET 405 i POST 410; no regenera factura amb Dompdf |
| Funcionalitat encara desactivada en INTRANET | 503; codi integrat no implica flag habilitat ni desplegament |

**Estats principals dels jobs:** `PENDING → PROCESSING → COMPLETED`; els errors recuperables passen a `RETRY` amb `NEXT_ATTEMPT_AT`, des d'on poden tornar a `PROCESSING`, i l'esgotament acaba en `ERROR`; la representació real es determina a `DocumentJobRepository::claimNext/fail/complete`. **Documents:** `CREATED` (metadada no descarregable), `READY`, `ARCHIVED`; només els dos últims lliurables sota ACL. No inferir una transició automàtica a `ARCHIVED`: no forma part del productor principal auditat. Vegeu [UML vigent candidat](10-uml-operatiu-2026-10-29.md).

## 4. Components, API, persistència i concurrència

| Responsabilitat | Implementació a main |
| --- | --- |
| Enqueue i locks/retry | `sif/src/Repository/DocumentJobRepository.php` |
| Generació/recuperació | `sif/src/Service/FiscalDocumentJobProcessor.php`, `sif/src/Service/VerifactuFiscalPdfRenderer.php`, `sif/src/Repository/InvoiceDocumentSnapshotRepository.php` |
| Custòdia | `sif/src/Service/PrivateDocumentWriter.php`, `sif/src/Service/PrivateDocumentStore.php` |
| Metadades/accés | `sif/src/Repository/DocumentRepository.php`, `sif/src/Service/InvoiceDocumentAccessService.php`, `sif/src/Repository/FiscalDocumentAccessRepository.php` |
| Endpoint PAY i ID | `sif/public/api/documents/download.php`, `sif/src/Service/DocumentDownloadId.php` |
| UI/proxy INTRANET | `intranet/js/alumnes-factura.js`, `intranet/ajax/alumnes/sifDocument.php`, `intranet/alumnes-factura.php` |
| Worker | `sif/scripts/run-document-worker.php` (CLI només, un job PDF per execució) |
| Retirada legacy | `intranet/ajax/alumnes/descarregaFactura.php` |

**Persistència:** `factura_documents` via `sif/database/migrations/2026_06_02_000001_create_sif_core.sql`; `document_job` i `fiscal_document_access` via `sif/database/migrations/2026_09_15_000003_add_functional_audit_control.sql`; extensió documental `STORAGE_REF`, `DOCUMENT_VERSION`, `QR_URL`, `QR_DATA_HASH` i `VERIFACTU_TEXT` via `sif/database/migrations/2026_09_16_000004_add_commercial_operation_and_fiscal_fields.sql`; `factura` i snapshot fiscal són referències upstream. **L'aplicació física d'aquestes migracions als quatre entorns no està acreditada per aquesta auditoria.** No cal DDL nou per elaborar la documentació.

**Contracte de descàrrega:** `POST /api/documents/download.php` amb JSON `{"document_id":123}`, límit 131072 bytes. HMAC de la petició i replay protector precedeixen el parsing d'ID; només `FULL` i PDF READY/ARCHIVED; 200 `application/pdf`, `X-SIF-Document-Id`, `X-SIF-Invoice-UUID` i `Content-Disposition: attachment`. Errors típics 400/401/403/404/405/409/413/422/503 i 500 segons fase; cap client pot interpretar qualsevol error com a PDF. La semàntica i el nom de les capçaleres HMAC es reutilitzen del contracte intern SIF, no es redefinen aquí.

## 5. Reglament SIF, compliment i abast de la declaració

**Punt de contrast obert sobre la modalitat:** `AeatInvoiceQrUrlBuilder::build()` retorna actualment la llegenda literal `VERI*FACTU` i `VerifactuFiscalPdfRenderer` la imprimeix sense rebre una modalitat explícita en aquestes funcions. La normativa restringeix aquesta llegenda a la modalitat VERI*FACTU. **No queda provat que existeixi una factura fora d'aquesta modalitat que travessi aquesta ruta**, però tampoc que el productor bloquegi tots aquests casos. Cal evidència de gating abans de declarar conformitat transversal; vegeu la [matriu de riscos i tancament](15-riscos-gates-i-tancament-2026-10-29.md). No es modifica el comportament funcional en la PR documental.

**Normativa aplicable al sistema global:** RD 1007/2023 (text consolidat), Ordre HAC/1177/2024, especialment arts. 20 i 21 per a la imatge PDF de factura i QR. QR 30–40 mm i nivell M; URL amb NIF emissor, sèrie/número, data i import. Llegenda «VERI*FACTU» només quan correspon a la modalitat. La facturació electrònica estructurada té la URL de QR com a camp propi, supòsit diferent del PDF del destinatari.

**Obligació legal del SIF global:** integritat, inalterabilitat, traçabilitat, registres d'alta/anul·lació, règim de modalitat, dades de factura, declaració responsable de la versió real. **No són obligacions de generar una nova cadena o enviar AEAT cada vegada que es descarrega un PDF**. Els registres d'esdeveniments de la modalitat NO VERI*FACTU són modalitat específica; `fiscal_document_access` és auditoria interna del projecte i no es dona per equivalent automàticament al registre normatiu d'esdeveniments. La declaració responsable és **una documentació global per sistema/versió**, no una per UC.

**Estat verificat de la declaració:** només s'ha localitzat `documentacio-pendent-validacio/01-compliment-aeat/declaracio-responsable-sif-prisma.md`, etiquetada **BORRADOR 1.0.0, NO SUSCRIBIR TODAVÍA**. Aquesta descriu encara «PDF, XML y código QR» de forma que requereix conciliació amb la decisió de destinatari PDF amb QR; no modificar-la en aquesta PR transversal. Cal verificar existència d'una declaració real signada/activada i la relació amb versió instal·lada abans de GO, sense atribuir-ne l'absència legal a la UC-036 individual.

**Fonts oficials:** https://www.boe.es/buscar/act.php?id=BOE-A-2023-24840 ; https://www.boe.es/buscar/act.php?id=BOE-A-2024-22138 ; https://sede.agenciatributaria.gob.es/Sede/iva/sistemas-informaticos-facturacion-verifactu/cuestiones-generales/modalidades-cumplimiento-obligaciones.html ; https://sede.agenciatributaria.gob.es/Sede/iva/sistemas-informaticos-facturacion-verifactu/preguntas-frecuentes/sistemas-verifactu.html

**Decisions pròpies, no requisits normatius per si sols:** QR òptic del PDF final amb lectura independent i exactament un QR, política de 35 mm, HMAC intern, hashes SHA-256 dels fitxers, jobs, retry, i tests de crash. Referències: `00-control/01-governanca/DEC-UC078-FORMATS-2026-10-16.md`, `DEC-PDF-QR-FINAL-2026-10-12.md`, `registre-decisions.md`.

## 6. Evidències de proves, criteris d'acceptació i deute de validació

| Criteri / cas | Test font | Evidència declarada | Situació |
| --- | --- | --- | --- |
| PDF READY i ARCHIVED; MINIMAL denegat | `sif/tests/run-uc036-document-access-sqlite.php` | 31 PASS locals | PROVAT LOCAL, no host |
| ID canònic, GET i body excessiu | `sif/tests/run-uc036-document-id-pure.php`, `run-uc036-download-body-http-no-db.php` | 27 + 6 PASS locals | PROVAT LOCAL |
| Cua, crash, locks, metadata i bytes originals | `sif/tests/run-uc036-documents-mysql.php` | 41 PASS MySQL 8.4 local | PROVAT LOCAL |
| HMAC HTTP real, replay, scope, auditoria fail-closed | `sif/tests/run-uc036-signed-download-mysql-http.php` | 24 PASS local | PROVAT LOCAL |
| 8 PDF finals F1/R1/multipàgina amb QR òptic independent | `sif/tests/run-pdf-worker-e2e.php`, `sif/scripts/verify-custodied-pdf-qr.php` | 8/8 generació i 8/8 lectura | PROVAT LOCAL |
| Botó READY/ARCHIVED i ID estricte | `intranet/tests/uc036-document-download-ui.test.cjs` i asset pin | 20/20 V8 del candidat promocionat | PROVAT AÏLLAT, browser pendent |
| Endpoint antic retirat | `intranet/tests/run-uc036-retired-legacy-download-pure.php` | 2/2 històric | PROVAT AÏLLAT |
| Enregistrament persistent i host DEV/PRE/PROD | No hi ha acta d'E2E de hosting acreditada | No acreditat | PENDENT |
| GitHub Actions funcional | Tres workflows UC036 versionats | Jobs descrits amb `steps=[]` | NO VERIFICABLE |
| DDL/flags real + scheduler FTP/cron i recuperació host | `sif/config/ENVIRONMENTS.md` i runbooks compartits | Sense acta host | PENDENT |
| Acceptació fiscal, modalitat, declaració signada | Expedient global SIF | Borrador / no acreditat | PENDENT GLOBAL |

**Evidències:** `documentacio/05-proves-i-evidencies/UC-036/2026-10-27-local/{mysql.txt,http.txt,optical.json,pdf-generation.json,regressions.txt,source-sha256.json}`. Són resultats declarats en fitxers versionats, no reexecució dins d'aquesta auditoria. Els hashes i resultats de `optical.json` utilitzen metadades de custòdia indicades com a «user-supplied», no autenticades independentment. No declarar CI ni hosting PASS.

## 7. Matriu requisit → documentació → UML → codi → prova → estat

| Requisit | Documentació | UML | Codi | Prova | Estat |
| --- | --- | --- | --- | --- | --- |
| UC36-01 factura immutable com a origen | Aquest §1-2 + UC078 | Activitat/seqüència | `InvoiceDocumentSnapshotRepository` | MySQL 41 | LOCAL |
| UC36-02 job PDF idempotent | Aquest §2-4 | Estats/ER | `DocumentJobRepository` | MySQL 41 | LOCAL |
| UC36-03 bytes privats i recovery crash | Aquest §2-3 + UC078 | Activitat/seqüència | `FiscalDocumentJobProcessor`, `PrivateDocumentWriter` | MySQL 41 | LOCAL |
| UC36-04 PDF QR final | Aquest §5 + DEC-PDF-QR | Activitat/seqüència | `VerifactuFiscalPdfRenderer` | 8 PDF + 8 òptiques | LOCAL; host pendent |
| UC36-05 només PDF READY/ARCHIVED | Aquest §3-4 | Estats/seqüència | `InvoiceDocumentAccessService` | SQLite 31; HTTP 24 | LOCAL |
| UC36-06 HMAC, scope FULL, no replay | Aquest §2-4 + UC080 | Seqüència | `documents/download.php` | HTTP 24 | LOCAL |
| UC36-07 hash i audit abans bytes | Aquest §2-4 | Seqüència/ER | `PrivateDocumentStore`, `FiscalDocumentAccessRepository` | SQLite 31; HTTP 24 | LOCAL |
| UC36-08 frontend no dona falsa disponibilitat | Aquest §3 + dossier 07 | Activitat | `alumnes-factura.js` | UI 20 V8 | LOCAL; navegador pendent |
| UC36-09 cap re-render legacy | Aquest §3 + dossier 08 | Activitat | `descarregaFactura.php` | Retirada 2 PASS | LOCAL |
| UC36-10 accés real al hosting i deploy | Aquest §6 + `ENVIRONMENTS.md` | Desplegament compartit | Configuració externa | Cap acta host | NO VERIFICABLE |
| UC36-11 compliment SIF/AEAT de versió instal·lada | Aquest §5 + global | Arquitectura SIF compartida | Altres UC/serveis | Expedient global pendent | PENDENT GLOBAL |

UML candidat: [10-uml-operatiu-2026-10-29.md](10-uml-operatiu-2026-10-29.md); seqüència documental preexistent: [08-revalidacio-recorrut-canonico-regressio-legacy-2026-10-20.md](08-revalidacio-recorrut-canonico-regressio-legacy-2026-10-20.md). El diagrama històric a `documentacio-pendent-validacio/07-uml-integrat/uc-036-generar-consultar-documents.md` diu «no worker/endpoint» i **NO és vigent**.

## 8. Inventari documental: auditoria amb criteri explícit

| Bloc requerit | Estat main anterior a aquesta PR | Justificació |
| --- | --- | --- |
| Identificació/actors/pre-post | PARCIAL | Històric més README focalitzat |
| Flux principal/alternatives/regles | PARCIAL | Dossier 08 conté recorregut però fotos antigues |
| Errors/estats/concurrència | PARCIAL | Dossiers i codi, sense fitxa unificada |
| API/ACL/HMAC | PARCIAL | README i UC078 fragmentats |
| Components/codi | COMPLET I ACTUALITZAT | Dossier 08 i codi identificable |
| BD/migracions | COMPLET I ACTUALITZAT | SQL compartit i repositoris |
| Frontera fiscal SIF | PARCIAL | Decisions i dossier UC078 |
| Matriu normativa/evidències | ABSENT | Sense requisit→prova normatiu complet de UC036 |
| ADR/decisions | COMPLET I ACTUALITZAT | Decisions transversals versionades |
| UML vigent exhaustiu | PARCIAL | Seqüència a dossier 08; històrics obsolets |
| Tests locals i evidències | COMPLET I ACTUALITZAT | Dossier i logs 27/10 |
| Validació host/CI/deploy | NO VERIFICABLE | Procediments però no evidència d'execució |

**Cobertura conservadora de `main` a data del tall: 4/12 = 33,3% de blocs documentals complets**; parcials i no verificables no es compten com a complets. És un percentatge de cobertura de documentació/evidència, **no de codi**, i no un índex legal de conformitat. Aquesta PR proposa unificar blocs 1–10; no resol evidències físiques i no es pot marcar DOCUMENTACIÓ COMPLETA fins a integrar-la i revalidar els enllaços.

## 9. Procedència PR i contradiccions resoltes

- #1170 i #1177: **MERGED**, generador/worker/custòdia i descàrrega HMAC/lectura/metadades. #1178: **MERGED**, notes postmerge.
- #1360: **MERGED** `ef40b90933ece8a00956084f0f280b95bdf13b5c`, hardening, MySQL, HTTP i QR local. #1190: **MERGED** `3c1b90bcaea69572120ac3f94d506d06360791c8`, regressió legacy. #1361: **MERGED** `85f5205795b3e4051810d6a3d2fc499ae1733cfb`, UI.
- #923, #1183, #876, #921 i #928: **no merge directe**; part de la seva implementació incorporada selectivament pels PR d'integració anteriors. L'estat CLOSED/UNMERGED de la font no invalida la incorporació selectiva, però tampoc acredita totes les seves proves.
- Contradicció històrica 1: UML pendent diu que no hi ha worker/endpoint; superada per les classes i endpoint presents a main.
- Contradicció històrica 2: document 08 diu JS amb defecte a main; superada per #1361.
- Contradicció històrica 3: documents datats 27/10 indiquen «encara no integrat»; superats per #1360, no per execució a host.
- Contradicció històrica 4: fitxa titula «PDF, QR o XML» com a destinatari; superada per decisió PDF amb QR integrat. Els enums genèrics no n'autoritzen lliurament.
- Documentació general de declaració responsable segueix en estat candidat i menciona XML/QR genèrics; cal revisió per responsables globals de sistema, **no editar aquí**.

## 10. Dependències i criteri de tancament

UC-001/UC-005 (factura i rectificació), UC-007 (consulta), UC-055 (cua/custòdia/reintents), UC-078 (producció PDF/QR immutable), UC-080 (auditoria/autorització i canals de documents), UC-049 (enviament), UC-054/UC-077 (AEAT, independents de la descàrrega); UC-036 no implementa per si mateixa les altres UC. Documentació compartida: `documentacio/04-casos-us/UC-078/README.md`, `sif/config/ENVIRONMENTS.md`, `documentacio/06-compliment-aeat/README.md` i decisions a `00-control/01-governanca/`.

**NO-GO per a certificació de funcionament real** fins a prova de hosting DEV/PRE amb HMAC/ACL, disponibilitat de fonts QR i motors PDF, aplicació física de DDL i configuració/cron, reintents/crash, CI o prova reproduïble alternativa, evidència de QR del PDF final del hosting, permisos i retenció documental, verificació global fiscal i declaració de la versió. Aquests pendents no neguen el codi integrat ni els PASS locals.

**Veredicte sobre `main` al SHA auditat: DOCUMENTACIÓ PARCIAL.** **Estat d'aquest document: PREPARAT EN BRANCA**, pendent revisió, integració documental i revalidació de nou `main`. No fer merge automàtic.

## 11. Annexos nous de consolidació (només en PR fins al merge)

- [11 — Contracte HTTP/HMAC, errors i auditoria](11-contracte-api-hmac-i-errors-2026-10-29.md), amb paràmetres exactes del proxy i del backend.
- [12 — Matriu d'acceptació i proves](12-matriu-acceptacio-qa-2026-10-29.md), 35 escenaris amb prova local o pendent d'entorn explícit.
- [13 — Runbook operatiu i recuperació](13-runbook-operatiu-i-recuperacio-2026-10-29.md), amb consultes diagnòstiques de només lectura i bloquejos CLI/hosting.
- [14 — Traçabilitat normativa SIF/AEAT](14-tracabilitat-fiscal-sif-2026-10-29.md), separant obligacions globals del SIF de decisions i evidències internes.

**Aclariment de cobertura:** el percentatge 33,3% de §8 és la situació de `main` **abans** de la consolidació documental de la PR #1415; no es recalcula com a documentació integrada fins que GitHub confirmi el merge i es revisi el nou SHA. La documentació preparada no equival a E2E al hosting o declaració responsable validada.
