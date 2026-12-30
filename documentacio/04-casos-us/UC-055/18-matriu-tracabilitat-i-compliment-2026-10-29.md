# UC-055 — Auditoria de traçabilitat, compliment i tancament documental (29/10/2026)

> **Tipus:** auditoria documental en branca; **baseline de codi** `main@6a92f061ab17684dd98edcfbee0cf2b31fc5a7f7`. Aquesta matriu no declara un nou PASS ni reobre autoritzacions de desplegament. Consultar [fitxa funcional i UML](17-fitxa-vigent-i-uml-2026-10-29.md), [postmerge/16](16-auditoria-postmerge-main-2026-10-24.md), [issue #1087](https://github.com/orgmeriemprismacat-del/verifactu/issues/1087) i [evidència 24/10](../../05-proves-i-evidencies/UC-055/2026-10-24-implemented-main-postmerge.json).

## 1. Criteri i inventari

**Estats per element:** COMPLET I ACTUALITZAT / PARCIAL / DESACTUALITZAT / ABSENT / NOMÉS EN PR / NO APLICABLE / NO VERIFICABLE. `IMPLEMENTAT` del runtime no és sinònim de QA completa, conformitat legal ni disponibilitat HTTP. **Integracions comprovades:** #1170, #1177, #1289 i #1305 fusionades; #921/#1084 no fusionades directament. El SHA base és el de 29/10, diferent dels SHA de les evidències del 24/10.

| Àrea | Element | Estat a main del SHA auditat | Evidència o ruta | Acció |
| --- | --- | --- | --- | --- |
| Governança | Convencions i decisions de formats | COMPLET I ACTUALITZAT | `AGENTS.md`; `00-control/01-governanca/DEC-UC078-FORMATS-2026-10-16.md` | Referenciar, no duplicar |
| Funcional | Nom, abast i actors | PARCIAL | `documentacio/04-casos-us/UC-055/README.md`; fitxa històrica `documentacio-pendent-validacio/06-fitxes-funcionals/uc-055.md` | Fitxa viva en 17 |
| Funcional | Pre/post, alternatives, errors, dades, estats, AC | PARCIAL | `UC-055/16-auditoria-postmerge-main-2026-10-24.md` | Estructurar en 17 i matriu 18 |
| Arquitectura | Flux i classes/serveis | COMPLET I ACTUALITZAT | `UC-055/16-auditoria-postmerge-main-2026-10-24.md` amb codi contrastat | Conservar, referenciar |
| API | Descàrrega privada | PARCIAL | `sif/public/api/documents/download.php` i UC-080; sense HTTP E2E | Documentar guàrdies i prova pendent |
| API | Document de factura prèvia UC-004 | PARCIAL | `sif/public/api/factures/before-payment-document.php`: 503+return inicial | Registrar com a inactiu |
| Dades | Estructura SQL i relacions | COMPLET I ACTUALITZAT (repositori) | `2026_06_02_000001_create_sif_core.sql`, `2026_09_15_000003_add_functional_audit_control.sql`, **`2026_09_16_000004_add_commercial_operation_and_fiscal_fields.sql`** | Verificar aplicació física per entorn i la metadata estesa |
| UML | UML actual i navegable de la UC | ABSENT a la carpeta UC-055 | UML històric `documentacio-pendent-validacio/07-uml-integrat/uc-055-custodiar-reintentar-documents.md` desactualitzat | Crear UML de codi actual en 17 |
| Proves | Runners i workflow | COMPLET I ACTUALITZAT (definició) | cinc `sif/tests/run-uc055-*-no-db.php`; `.github/workflows/uc055-document-boundaries.yml` | Preservar |
| Evidències | Proves locals amb límits declarats | COMPLET I ACTUALITZAT (del seu SHA) | `documentacio/05-proves-i-evidencies/UC-055/2026-10-24-*.json` | No atribuir-les a un checkout complet |
| Proves | Matriu d'acceptació i E2E | PARCIAL | issue #1087 amb checklist operativa, però no matriu requisit/codi/test | Crear en 18 i validar després |
| Operació | Topologia/manifest/QA de hosting | PARCIAL | `sif/config/ENVIRONMENTS.md`; `sif/config/pay-domain-deployment.json`; #1087 | Preflight real i desplegament separats |
| Fiscal | Vincle a requisits BOE/AEAT | PARCIAL | decisions PDF/QR compartides i registre SIF, sense matriu UC específica | Matriu legal diferenciada en 18 |
| Traçabilitat | Requisit→document→UML→codi→prova | ABSENT a main com a taula integrada de la UC | 16 és auditoria retrospectiva parcial | Matriu en 18 |
| Històric | Fitxa i UML pendents de validació | DESACTUALITZAT | `documentacio-pendent-validacio/06-fitxes-funcionals/uc-055.md` i `07-uml-integrat/uc-055-...` | Conservar amb referència d'obsolescència |
| Entorn | QA MySQL, HTTP/HMAC, QR òptic, worker/cron | NO VERIFICABLE | #1087; #696 crash ajornat; actions `steps=[]` | Execució autoritzada a TEST/PAY-DEV |

**Mètrica abans d'aquesta PR:** 5/14 = **35,7%** d'unitats documentals obligatòries del quadre (les primeres 14 files, excloent històric i validació d'entorn) en estat **COMPLET I ACTUALITZAT** a `main`; 7 parcials i 2 absents. És un indicador de **qualitat documental del repositori**, no percentatge de requisits legals complerts ni de proves passades. El denominador es fixa aquí per transparència; no sumar les files històriques/no verificables. **Després de crear 17 i 18 en aquesta PR** augmenta la cobertura preparada, però continua sense integrar-se a main i no es converteix automàticament en conformitat signable.

## 2. Matriu de traçabilitat

**Clau:** UML=secció del document 17; proves explícitament no reexecutades per aquesta auditoria. `PASS local` es refereix a la fotografia del 24/10 i al subconjunt aïllat documentat, no al checkout íntegre.

| Requisit | Documentació | UML | Codi a main | Prova / evidència | Estat |
| --- | --- | --- | --- | --- | --- |
| UC55-R01 Emissió fiscal independent de PDF | 17 §2; postmerge/16 §2 | 17 §4.2, §4.3 | `InvoiceService::withPdfJob` | `run-uc055-invoice-queue-no-db.php` 5/5 històric | IMPLEMENTAT; E2E PENDENT |
| UC55-R02 Job únic per identitat i versió | 17 §2–3 | 17 §4.3–4.5 | `DocumentJobRepository::ensurePending/assertMatchingIdempotentJob` | `run-uc055-document-queue-no-db.php` 29/29 històric | IMPLEMENTAT; MySQL concurrència pendent |
| UC55-R03 Worker PDF només CLI i root privat | 17 §2–3; ENVIRONMENTS | 17 §4.2–4.3 | `scripts/run-document-worker.php`; `PrivateDocumentWriter` | revisió estàtica 19/19 històrica; hosting NO | IMPLEMENTAT; host pendent |
| UC55-R04 Snapshot fiscal immutable | 17 §2 | 17 §4.3, §4.5 | `InvoiceDocumentSnapshotRepository::loadFrozen` | `run-pdf-worker-e2e.php` existeix; NO reexecució actual | IMPLEMENTAT; prova integrada pendent |
| UC55-R05 PDF amb QR integrat | 17 §1–2; DEC-UC078-FORMATS | 17 §4.3 | `VerifactuFiscalPdfRenderer` | proves històriques de QR, **no prova òptica de bytes finals del SHA** | IMPLEMENTAT; conformitat òptica pendent |
| UC55-R06 Bytes privats i hash immutable | 17 §2–3; postmerge/16 | 17 §4.2–4.5 | `PrivateDocumentWriter`; `PrivateDocumentStore` | `run-uc055-private-read-no-db.php` 10/10 històric | IMPLEMENTAT; host/path real pendent |
| UC55-R07 Commit documental i idempotència de lease | 17 §2–3 | 17 §4.3–4.4 | `FiscalDocumentJobProcessor`; `DocumentJobRepository::complete` | runner cua 29/29; MySQL no acreditat | IMPLEMENTAT; QA pendent |
| UC55-R08 Retry i ERROR terminal, sense reemissió | 17 §2 | 17 §4.2, §4.4 | `FiscalDocumentJobProcessor` / `DocumentJobRepository` | runner cua i postmerge; crash físic #696 ajornat | IMPLEMENTAT; crash pendent |
| UC55-R09 CREATED no és READY | 17 §2 | 17 §4.2, §4.4 | `InvoiceBeforePaymentDocumentProjectionService`; `InvoiceDocumentAccessService` | `run-uc055-document-availability-no-db.php` 19/19 històric #1289 | IMPLEMENTAT; HTTP UC004 503 |
| UC55-R10 HMAC, ACL, auditoria i hash en descàrrega | 17 §2–3; UC-080 | 17 §4.3, §4.5 | `public/api/documents/download.php`; `InvoiceDocumentAccessService` | `run-uc080-*-no-db.php` i UC055 lectura; HTTP/hosting no acreditat | IMPLEMENTAT; activació/QA pendent |
| UC55-R11 Recovery sense duplicar document | 17 §2; postmerge/16 | 17 §4.2–4.3 | `InvoicePdfJobRecoveryService`; `recover-missing-pdf-jobs.php` | checklist #1087; prova de crash #696 ajornada | IMPLEMENTAT; E2E pendent |
| UC55-R12 Notificació només quan document disponible | 17 §2; UC-049/058/080 | 17 §4.1–4.3 | `ManualCourseReceiptMailComposer` no adjunta PDF en el circuit revisat | sense prova conjunta d'enviament PDF | DEPENDÈNCIA NO VERIFICADA |
| UC55-R13 Separació AEAT/registre fiscal de document | 17 §1, §5; documentació SIF compartida | 17 §4.3, §4.5 | `InvoiceService` i `FiscalDocumentJobProcessor` | inspecció de codi; no AEAT E2E | SEPARACIÓ IMPLEMENTADA; QA pendent |
| UC55-R14 Entorns i secrets independents | 17 §3; ENVIRONMENTS | despl. compartit | `config/sif.php`, worker, manifest | #1087, sense lectura del servidor real | DOCUMENTAT; NO VERIFICAT |
| UC55-R15 Separar backfill de PDF SIF i custòdia històrica UC-011 | 19 §6.1; UC-011 històric com a dependència | Diagrama UC-055/17, frontera de productor i job | `InvoicePdfJobRecoveryService`; `HistoricalInvoiceDocumentCustodyService` | Inspecció de guards; TEST/MIGRACIÓ no executat | IMPLEMENTAT EN CODI, VALIDACIÓ PENDENT |
| UC55-R16 Esquema evolutiu de metadades necessari per a la lectura | 19 §5; 21 §4 | ER UC-055/17 §4.6 | Migració `2026_09_16_000004_add_commercial_operation_and_fiscal_fields.sql`; `DocumentAccessRepository::findById` consulta `STORAGE_REF` | SQL read-only proposat a 21; **no executat** contra BD física | DEPENDÈNCIA DE MIGRACIÓ IDENTIFICADA; ENTORNS NO VERIFICATS |
| UC55-R17 Segregació INTRANET DEV/PRE amb host compartit i prefix de ruta | 18 §7; ENVIRONMENTS; 20 §3 | Topologia compartida, no UML duplicat | sif/config/sif.php; INTRANET SifInternalDocumentClient | Confirmació textual 02/11; HTTP i sessions no executats | DOCUMENTAT; QA HOST/PATH/SESSION PENDENT |
| UC55-R18 Idempotència estricta per factura, tipus i versió de generador | 19 §4.1; 17 §2–4 | 17 §4.3, §4.6 | `DocumentJobRepository::idempotencyKey/ensurePending`; `FiscalDocumentJobProcessor::storageKey` | inspecció del SHA del 02/11; manca prova integrada de canvi de versió | IMPLEMENTAT EN CODI; GOVERNANÇA DE NOVA VERSIÓ PENDENT |
| UC55-R19 Representació PDF actual UC-004 no és qualsevol document anterior READY | 19 §4.1; 17 §2 | Projecció descrita a 19 §4.1 | `InvoiceBeforePaymentDocumentProjectionService::project/assertCurrentDownload` | runner 19/19 no-DB històric cobreix PENDING nou i CREATED nou; endpoint UC-004 503 | PROJECCIÓ IMPLEMENTADA; API INACTIVA |
| UC55-R20 Diferenciar la restricció UC-004 actual del dret de lectura UC-080 | 19 §§2–4.1 | 17 §4.3 | `InvoiceDocumentAccessService::download`; `ResolvedDocumentAuthorizationPolicy`; projector UC-004 | revisió de codi; no HTTP ACL entre hosts | DEPENDÈNCIA D'AUTORITZACIÓ PENDENT DE PROVA |
| UC55-R21 Fallback de lectura READY i ARCHIVED sense job segons cada read model | 19 §4.1; UC-007 i UC-004 | No requereix nou UML | `InvoiceReadRepository::latestPdfStatus`; `InvoiceBeforePaymentDocumentProjectionService::project` | inspecció i runner projector; divergència funcional de consumidors no validada | COMPORTAMENT CONEGUT; ACCEPTACIÓ TRANSVERSAL PENDENT |
| UC55-R22 Migració d'incidències necessària per al worker | 19 §5; 21 §4; 20 §5 | Seqüència d'incidència 17 §4.2 | `DocumentJobRepository::findTerminalErrorsWithoutIncident`; `IncidentRepository`; DDL `2026_09_29_000010_add_incident_lifecycle.sql` | Comparació DDL inicial/evolutiva 02/11; migració física NO verificada | BLOQUEIG CONDICIONAL D'ESQUEMA, NO-GO SI FALTA IDEMPOTENCY_KEY |

## 3. Proves funcionals/criteris d'acceptació (falta execució d'entorn)

| ID | Escenari | Acceptació verificable | Evidència actual |
| --- | --- | --- | --- |
| AC-55-01 | Factura vàlida, job creat | 1 job PDF al commit fiscal, UUID stable en replay | runner productor 5/5 aïllat |
| AC-55-02 | Dos workers competeixen | No doble completion ni doble custòdia divergent; lock de lease | sense MySQL8 concurrència |
| AC-55-03 | Retry amb bytes preexistents | Reutilitzar hash original sense substituir fitxer | inspecció / proves aïllades |
| AC-55-04 | Fitxer en storage i fallada abans de commit | Recuperar el mateix job/document sense regenerar factura | crash #696 ajornat |
| AC-55-05 | Snapshot/QR malformat | Job RETRY/ERROR, incidència, factura íntegra | sense suite completa E2E |
| AC-55-06 | Intents esgotats segons `MAX_ATTEMPTS` (DDL: 5 per defecte) / lease stale | `ERROR` terminal, incidència i cap rearmament implícit; no assumir que tots els jobs reals tenen límit 5 | runner cua aïllat; MySQL pendent |
| AC-55-07 | Metadata CREATED | `download_available=false`, sense ID publicat | projector 19/19 aïllat |
| AC-55-08 | Document READY amb bytes corruptes | Denegació/hash mismatch i traça | reader 10/10 aïllat; host pendent |
| AC-55-09 | Token/rol/actor no autoritzat | 403 o error pertinent, mai bytes; traça | HTTP HMAC/ACL real pendent |
| AC-55-10 | PDF final i QR fiscal | Lector independent extreu URL i camps reglamentaris dels bytes descarregats | QR òptic del PDF final pendent |
| AC-55-11 | Intranet desactivada / legacy | Gate OFF i 410 a antic descarregador | codi inspeccionat, HTTP pendent |
| AC-55-12 | Emissió factura prèvia UC-004 | Status/document accessible només si gate autoritzat; no fals READY | **bloquejada en ruta actual per 503 inicial** |
| AC-55-13 | Notificació dependent | No enviar adjunt o URL fins a READY+ACL | UC-049/058/080, integració pendent |
| AC-55-14 | Backfill governat | Dry-run sense mutació; `--apply` només amb confirmació entorn | codi llegit; execució no feta |
| AC-55-15 | Darrer intent `PROCESSING` caducat amb bytes íntegres publicats | `recoverPublishedExhaustedJob` finalitza el **mateix** `UUID_JOB`/`ATTEMPTS`, sense renderer nou ni nova factura; hash i número fiscal intactes | Codi inspeccionat; crash MySQL/TEST #696 no executat |
| AC-55-16 | Últim intent caducat sense bytes o amb bytes corruptes | No inventar representació ni renderitzar en la recuperació darrer intent; sweeper pot registrar `ERROR` terminal i incidència sense rearmar | Codi inspeccionat; E2E pendent |
| AC-55-17 | Worker A perd lease davant B abans de `complete/fail` | Comparació `UUID_JOB` i `ATTEMPTS` impedeix completar; possible resultat `STALE` amb `DOCUMENT_JOB_LEASE_LOST`, **no estat SQL** | Codi inspeccionat; dues sessions MySQL pendents |
| AC-55-18 | Error en commit `READY/COMPLETED` després de publicar bytes | Rollback documental SQL, bytes immutables originals preservats i recuperables; cap nova ALTA ni cobrament | Codi inspeccionat; interrupció real no executada |
| AC-55-19 | Una factura `HISTORICAL/NO_VERIFACTU` o procedent de `MIGRACIO` apareix al preflight de backfill | El servei ordinari no encola un PDF fiscal nou; custòdia de l'original sota UC-011 amb `ARCHIVED/STORAGE_REF`, sense fals `READY` | Guards de codi inspeccionats; TEST real no executat |
| AC-55-20 | La BD del canal té la taula base `factura_documents`, però encara no ha rebut la migració evolutiva | Preflight detecta falta de `STORAGE_REF` i marca NO-GO de descàrrega; **no** atribueix l'error a un hash del PDF ni aplica DDL implícit | Consulta `information_schema` preparada a UC-055/21; host **no verificat** |
| AC-55-21 | INTRANET DEV/PRE comparteixen domini amb prefixos diferents | DEV /intranet-dev/ només PAY-DEV i PRE /intranet-pre/ només PAY-PRE; sessió i rol sense accés creuat | Topologia i configuració contrastades a main 02/11; cap prova HTTP executada |
| AC-55-22 | Canvia la `GENERATOR_VERSION` sense canviar la factura fiscal | La mateixa factura/tipus/versió reutilitza un job; una versió nova, si el productor l'ordena, pot encolar-ne un de diferent amb `storageKey` diferent sense recrear ALTA | Clau del job i storage inspeccionats; prova MySQL/versions no executada |
| AC-55-23 | PDF antic READY i job PDF nou PENDING, o bé PDF nou CREATED sense job | La projecció UC-004 deixa `download_available=false` i no publica l'ID anterior com a representació actual | Runner projector 19/19 històric cobreix els dos casos; ruta UC-004 503 |
| AC-55-24 | Una API UC-080 rep l'ID d'un PDF antic READY/ARCHIVED, però UC-004 projecta un altre actual | UC-080 continua aplicant scope, ACL, hash, format i auditoria **per document sol·licitat**; no confondre amb `assertCurrentDownload` d'UC-004 inactiva | Comparació estàtica de serveis; proves HTTP i política d'accés documental històric pendents |
| AC-55-25 | Sense job PDF, document històric ARCHIVED | Projector UC-004 retorna READY descarregable; `latestPdfStatus()` del lector transversal només reconeix fallback SQL READY. Exigir criteri acordat al consumidor sense assumir comportament igual | Codi revisat i prova no-DB només del projector; integració del lector/host pendent |
| AC-55-26 | El servidor té `document_job`, però falta `errors_verifactu.IDEMPOTENCY_KEY` | Preflight SELECT de `information_schema` detecta la columna/índex absent; no executar worker ni donar GO fins a migració d'incidències aprovada i validada | Codi i dos DDL contrastats; SQL servidor NO EXECUTAT |

**No executar** scripts d'emissió, SQL destructiu, `--apply` ni proves crash en BD compartida. Per evidències reals: registrar commit, MySQL schema, PHP/CLI, env, dades sintètiques, ordre d'execució, fitxers/bytes SHA-256, QR òptic, transicions de job, permisos/ACL, sortida i retorn, amb dades personals anonimitzades.

## 4. Classificació fiscal VeriFactu / SIF

**UC-055 té impacte fiscal indirecte: representació i conservació del document de factura; no és l'owner d'ALTA, ANUL·LACIÓ, numeració, cadena, registre AEAT, cobrament o rectificació.**

| Requisit / font externa | Obligació SIF global o concreta | Aplicació UC-055 | Estat de prova |
| --- | --- | --- | --- |
| RRSIF RD 1007/2023 (BOE consolidat), integritat/conservació/traçabilitat | **Obligatori** segons mode i abast legal | Custòdia privada, hash, consulta/recuperació ajuden; el registre fiscal original és compartit | Evidència codi local, no conformitat certificada |
| Ordre HAC/1177/2024, arts. 20–21 | **QR a imatge de factura** i indicació VERI*FACTU quan escaigui; 30–40 mm, nivell M, URL i camps normatius | `VerifactuFiscalPdfRenderer` i URL/QR del snapshot fiscal | Lectura òptica dels bytes finals i contingut vigent pendents |
| Registres ALTA/ANUL·LACIÓ, empremta i remissió | **Obligació del SIF segons mode**, no de cada reintent documental | UC-055 consumeix snapshot preexistent, no genera cap alta nova | QA fiscal transversal pendent |
| Modalitat VERI*FACTU vs NO VERI*FACTU | **Diferents obligacions**: remissió immediata vs signatures/registres d'esdeveniments addicionals NO VERI*FACTU | No inferir mode només per nom `VerifactuFiscalPdfRenderer` | Configuració efectiva i entorn no verificats |
| Declaració responsable, art. 15 Ordre HAC/1177/2024 | **A nivell de sistema/versió i components/productores**, no una per UC | Vincular els components i versions a la declaració SIF global | **Esborrany 1.0.0 existent** a `documentacio-pendent-validacio/01-compliment-aeat/declaracio-responsable-sif-prisma.md`; signatura, accés en sistema i versió efectiva no acreditats. Vegeu [UC-055/21](21-vinculacio-sif-declaracio-i-preflight-schema-2026-10-29.md) |
| Gestió d'errors documentals, UML, matrius i QA | **Política interna d'enginyeria** (encara que contribueixi a evidenciar requisits) | Dossier, Mermaid, prova de hash, incident, HMAC | Documentació en aquesta PR; QA de host pendent |

**Fonts normatives consultades 29/10/2026:**
- [BOE: Reial decret 1007/2023, text consolidat](https://www.boe.es/eli/es/rd/2023/12/05/1007/con).
- [BOE: Ordre HAC/1177/2024](https://www.boe.es/buscar/act.php?id=BOE-A-2024-22138), particularment arts. 15, 20 i 21.
- [AEAT: modalitats de compliment](https://sede.agenciatributaria.gob.es/Sede/iva/sistemas-informaticos-facturacion-verifactu/cuestiones-generales/modalidades-cumplimiento-obligaciones.html).
- [AEAT: portal i documentació tècnica SIF](https://sede.agenciatributaria.gob.es/Sede/iva/sistemas-informaticos-facturacion-verifactu.html).

**Terminis i versions:** a la consulta del BOE consolidat el 29/10/2026 figuren els terminis 01/01/2027 i 01/07/2027. La comunicació ministerial del 05/10/2026 sobre previsió d'ampliació no és per si mateixa una modificació normativa publicada; no presentar octubre de 2028 com a data vigent sense text BOE modificat. Verificar novament abans de signar declaració o fer rollout.

**Important:** el text intern històric `documentacio-pendent-validacio/06-fitxes-funcionals/uc-055.md` atribueix a UC-055 funcions com emetre factura/cobrar/encadenar registres que corresponen al SIF transversal. Aquesta fitxa no pot constituir evidència de compliment ni funcionalitat UC-055 actual. L'UML històric descriu com a disseny un renderer/worker avui implementats, i suggereix que `registerDocument` no retorna ID, però el codi actual **sí** retorna `document_id`.

### 4.1. Aclariments normatius i prova de compliment (fonts oficials verificades 29/10/2026)

La documentació de projecte no pot donar per satisfetes obligacions de **registre fiscal** només perquè existeixi un PDF custodiat. Són objectes diferents: (a) factura/document destinatari, (b) registre de facturació del SIF, (c) evidència operativa interna del document.

| Punt | Obligació / font | Owner de projecte | Evidència i límit |
| --- | --- | --- | --- |
| Imatge de factura (paper/PDF) | [Ordre HAC/1177/2024, art. 20](https://www.boe.es/buscar/act.php?id=BOE-A-2024-22138): QR i, **quan és VERI*FACTU**, llegenda corresponent; art. 20.2 preveu un tractament **diferent per factura electrònica estructurada** | UC-078 + UC-055 | Renderer amb QR; manca lectura òptica i contingut verificat del PDF final de cada modalitat. El PDF no és per si sol Facturae |
| QR | [Ordre HAC/1177/2024, art. 21](https://www.boe.es/buscar/act.php?id=BOE-A-2024-22138): **30–40 mm**, ISO/IEC 18004, correcció **M**, URL oficial i NIF/número-sèrie/data/total a la URL | UC-078/055 | Codi `VerifactuFiscalPdfRenderer` incorpora QR; test físic/readback, URL TEST/PROD i variants pendents |
| Registres fiscals | [RD 1007/2023](https://www.boe.es/eli/es/rd/2023/12/05/1007/con): generació, integritat, traçabilitat i comunicació segons modalitat | Serveis centrals `InvoiceService`, registres i cua AEAT; **no** worker PDF | UC-055 només consumeix ALTA congelada i la contrasta; un retry documental no ha d'alterar el registre fiscal |
| Conservació de RF | [FAQ AEAT actualitzada 21/10/2026](https://sede.agenciatributaria.gob.es/Sede/iva/sistemas-informaticos-facturacion-verifactu/preguntas-frecuentes/caracteristicas-requisitos-sif-conservacion-accesibilidad-legibilidad.html): en modalitat VERI*FACTU, l'AEAT indica que els RF remesos ja són al seu poder i no imposa conservar-ne una còpia pròpia per aquest motiu; això **no suprimeix** altres obligacions de conservar factures/documentació | SIF global, segons mode | No afirmar que la custòdia PDF de la UC substitueix la conservació requerida d'altres registres o documents |
| Registre d'esdeveniments especial | [FAQ AEAT actualitzada 21/10/2026](https://sede.agenciatributaria.gob.es/Sede/iva/sistemas-informaticos-facturacion-verifactu/preguntas-frecuentes/caracteristicas-requisitos-sif-registro-eventos_.html): requisit específic de modalitat **NO VERI*FACTU**, no aplicable de la mateixa manera a VERI*FACTU | SIF global | `fiscal_document_access` és auditoria interna de consulta; no confondre-la amb el registre normatiu d'esdeveniments NO VERI*FACTU |
| Declaració responsable | [Ordre HAC/1177/2024, art. 15](https://www.boe.es/buscar/act.php?id=BOE-A-2024-22138) | SIF global / productora i versió | Referenciar el component documental i les versions de renderer al dossier general; **no** signar una declaració per UC |
| Documentació i UML | Convencions de PrisMa, `AGENTS.md`, decisió de quatre àmbits | Equip de desenvolupament | Evidència de qualitat interna, **no** requisit de generar sis UML per imperatiu legal |

**Terminis:** el text consolidat del RD 1007/2023 recuperat el 29/10/2026 assenyala 01/01/2027 i 01/07/2027 per als subjectes corresponents; l'AEAT també difon una previsió d'ampliació comunicada el 05/10/2026. **Una nota informativa no modifica per si sola el BOE.** No decidir l'entrada en producció o versió de declaració només amb la notícia; revalidar text publicat i assessorament fiscal al moment de l'aprovació.

**Criteri de tancament fiscal:** requeriment → article/FAQ amb data → versió del SIF/mode → implementació concreta → prova sobre bytes/entorn → revisor. Sense test dels bytes finals, URLs i modalitat efectiva, registrar `PENDENT VALIDACIÓ`, encara que el codi de render existeixi.

**Dependència física addicional detectada el 29/10/2026:** `DocumentAccessRepository::findById` SELECTa `factura_documents.STORAGE_REF`, afegit per la migració `2026_09_16_000004_add_commercial_operation_and_fiscal_fields.sql`; sense aquest DDL al servidor, la lectura pot fallar encara que la taula inicial existeixi. `DocumentRepository::registerDocument` no escriu els camps extensos nullables (`STORAGE_REF`, `DOCUMENT_VERSION`, `QR_URL`, `QR_DATA_HASH`, `VERIFACTU_TEXT`) en aquest camí, mentre `document_job` sí persisteix `GENERATOR_VERSION`. **Estat:** comportament de codi verificat estàticament, esquema aplicat per entorn **NO VERIFICABLE** i requisit de metadata estesa **pendent de decidir/validar**, no assumir-ne populació completa. [Contracte de dades detallat](19-contractes-api-cli-persistencia-2026-10-29.md#5-model-de-dades-i-migracions).

**Frontera UC-011 (migració):** el servei `InvoicePdfJobRecoveryService` exclou factures històriques/no VeriFactu i orígens MIGRACIO/MIGRATION; `HistoricalInvoiceDocumentCustodyService` és un circuit diferent i documenta `ARCHIVED/STORAGE_REF` sense crear cap ALTA. Les proves d'aquest canal són pròpies d'UC-011. [Contractes exactes UC-055/19 §6.1](19-contractes-api-cli-persistencia-2026-10-29.md).

**Validació obligatòria de modalitat abans de declarar conformitat:** `AeatInvoiceQrUrlBuilder::build()` retorna `verifactu_legend='VERI*FACTU'` sense ramificació per modalitat, i `VerifactuFiscalPdfRenderer::html()` la incorpora sense comprovar un camp `mode` en aquest component. L'art. 20.1.b de l'Ordre HAC/1177/2024 exigeix la llegenda quan s'emet mitjançant un SIF VERI*FACTU. **Això no acredita una incidència en el flux real** si només es crida aquest renderer per factures elegibles, però **no està acreditat aquí** que tots els productors/canals mantinguin aquest guard. Afegir prova per modalitat efectiva i control del canal abans de fer GO; no inferir compatibilitat NO VERI*FACTU del nom o de la configuració. [Contracte i QA](20-pla-proves-i-operacio-2026-10-29.md).

**Risc DDL d'incidències (02/11):** el worker consulta incidents `ERROR` mitjançant `errors_verifactu.IDEMPOTENCY_KEY`. La migració inicial només crea `errors_verifactu` sense aquesta columna; el DDL `2026_09_29_000010_add_incident_lifecycle.sql` l'afegeix amb UNIQUE. **No s'ha comprovat la BD real**, de manera que la preparació del manifest i del worker no basta per assegurar que pot executar-se. `R22`/`AC-55-26` exigeixen preflight d'esquema i tractament NO-GO sense migració. [SQL de lectura](21-vinculacio-sif-declaracio-i-preflight-schema-2026-10-29.md), [mètriques i diagnòstic](20-pla-proves-i-operacio-2026-10-29.md).

## 5. Riscos, decisions i dependències

1. **HTTP UC-004 inactiu:** el `503` inicial és una discrepància material amb una lectura superficial del codi posterior; no és un defecte reparat per aquesta PR documental.
2. **QA no acreditada:** 78/78 PHP locals en subconjunt no equival a MySQL8, PDF òptic ni desplegament. Actions amb zero steps no acredita execució de PHP.
3. **Separació SQL/filesystem:** no hi ha commit únic atòmic dels dos recursos; el recovery de bytes immutables és essencial. Crash físic #696 ajornat.
4. **Abast comunicacional:** `READY` no prova SMTP, adjunt, enviament ni recepció; dependències UC-049/058/080.
5. **Declaració responsable:** ja existeix un **esborrany global 1.0.0 no signable** en la documentació pendent de validació. No cal una declaració separada per UC-055; cal contrastar components/versions i acreditar aprovació, accessibilitat al sistema i possibles declaracions de components de terceres productores quan correspongui. [Annex UC-055/21](21-vinculacio-sif-declaracio-i-preflight-schema-2026-10-29.md).
6. **Estructura de repo:** no copiar `original/` ni `codi-drive/`, no restaurar renders legacy, ni fusionar #1084. El model canònic d'entorns és `sif/config/ENVIRONMENTS.md`.

> Annexos operatius que despleguen aquesta matriu sense duplicar-la: [UC-055/19 — contractes API/CLI i dades](19-contractes-api-cli-persistencia-2026-10-29.md) i [UC-055/20 — protocol de QA, evidències i recuperació](20-pla-proves-i-operacio-2026-10-29.md). Els resultats d'execució continuen sota `documentacio/05-proves-i-evidencies/` i a la issue #1087.

## 5.1. Qualitat formal de la documentació preparada (estàtica, 29/10/2026)

**Objecte:** sis fitxers documentals de la PR #1413 (README i dossiers 17–21), sobre `main@6a92f061ab17684dd98edcfbee0cf2b31fc5a7f7`. Relectura via GitHub en la branca documental; **cap test PHP, SQL o HTTP executat** en aquesta fase.

| Control documental | Resultat estàtic | Límit |
| --- | --- | --- |
| Rutes relatives de Markdown | **65 referències** detectades; 23 destins diferents, incloent 17 documents externs a la carpeta UC-055. Els 17 compartits es van obrir al repositori i existeixen; els destins de la UC també són coneguts | No certifica que el contingut de cada document compartit sigui complet o vigent |
| Fragments d'ancoratge cap a documents d'aquesta UC | 3 enllaços amb fragments cap a dossiers de la mateixa UC; coincidència amb encapçalaments documentats | Validació estàtica aproximada de les regles d'ancoratges GitHub; no prova de navegació UI |
| Blocs Markdown | Tots els `fences` estan aparellats en els sis fitxers | No renderitza l'UML ni el PDF |
| Taules Markdown | Comprovació de separadors en totes les files; una cel·la amb els estats `PENDING` i `RETRY` separats per una barra vertical que partia una taula del dossier 19 s'ha reescrit com a `PENDING` o `RETRY` | Valida estructura textual, no renderització HTML |
| UML | Sis blocs `mermaid`, casos, activitat, seqüència, estats, components i ER; separats `PrivateDocumentWriter` (worker) i `PrivateDocumentStore` (lectura HTTP), i documentats preclaim i pèrdua de lease | **No s'ha executat un compilador/renderitzador Mermaid** |
| Matriu | **16 requisits `UC55-R01…R16` i 20 escenaris `AC-55-01…20`** amb evidències i límits identificats | Les proves marcades pendents continuen sense PASS |
| Procedència | PR #1170/#1177/#1289/#1305 integrades a `main` al tall; PR #1413 encara **DRAFT** | No implica desplegament, signatura, aprovació ni fusió documental |

**Correcció semàntica verificada:** el diagrama de seqüència ja no representa `PrivateDocumentWriter` com a lector del document descarregat per HTTP. La lectura la fa `PrivateDocumentStore`, controlada per `InvoiceDocumentAccessService`, que n'audita l'accés. El pseudodiagrama d'activitat diferencia els estats SQL dels resultats `STALE`/errors del worker.

**Avaluació:** no s'ha trobat un bloqueig estructural pendent en els sis fitxers, però **qualitat formal estàtica ≠ validació d'execució, normativa final ni revisió humana**. Els requisits de QA del document 20 i la issue #1087 segueixen oberts.

## 6. Veredicte i criteri de tancament

- **Desenvolupament UC-055:** nucli implementat a main segons els paths i merges confirmats; el consumidor `before-payment-document.php` roman inactiu per 503 inicial.
- **Documentació integrada a main, abans d'aquesta PR:** **PARCIAL** (5/14 ítems documentals complets amb el criteri §1).
- **Documentació preparada en aquesta branca:** fitxa funcional i UML (17), matriu de traçabilitat i fiscalitat (18), contractes API/CLI (19), runbook de QA i operació (20) i inventari de components per a declaració global + preflight d'esquema (21). **PENDENT D'INTEGRACIÓ I REVISIÓ**. No s'ha reexecutat cap suite ni aplicat DDL.
- **Tancament global de proves/operació:** NO VERIFICAT; #1087 obert, #696 ajornat, no deploy ni canvi de flag.
- **Per a COMPLETA documental:** revisar i integrar el **conjunt de documents UC-055/17–21**, garantir enllaços des del README, revalidar coherència amb `main` al SHA del merge, preservar referències compartides i corregir qualsevol desfasament detectat. La verificació funcional i la signatura del SIF són portes **independents**.


**Ampliació de diagnòstic estàtic (02/11, tall posterior):** [UC-055/20](20-pla-proves-i-operacio-2026-10-29.md) incorpora quatre SELECTs per observar estat/attempts, coherència SQL de jobs COMPLETED, incidents ERROR sense idempotència i leases aparentment expirades. És un **protocol no executat**, amb control de zona horària (PHP Europe/Madrid versus MySQL `NOW(6)`). La matriu conté ara R22/AC-55-26, sense declarar PASS addicional.

## 7. Revalidació davant el nou main — 02/11/2026

**Nova precisió de lectura i versió (02/11):** [contracte UC-055/19 §4.1](19-contractes-api-cli-persistencia-2026-10-29.md) diferencia idempotència de job per factura+tipus+versió (no un job únic global per factura), projecció UC-004 de l'última representació i autorització UC-080 per document. El projector bloqueja un PDF READY anterior quan hi ha job més recent PENDING, o document més recent CREATED; en canvi el download intern UC-080 no crida `assertCurrentDownload`. Detectada diferència de fallback `ARCHIVED` entre projector i `InvoiceReadRepository::latestPdfStatus`. Aquests comportaments són **codi verificat estàticament** sobre blobs no canviats del nou main, no validació HTTP. `AC-55-22…25` registren els escenaris pendents.



**Tall actual contrastat:** main@dd9fb575890413e0dae155faa0a2c60c76aef890, davant main@6a92f061ab17684dd98edcfbee0cf2b31fc5a7f7. En la consulta, main havia avançat **158 commits**. La comparació directa de **32 paths seleccionats** dona **28 blobs Git idèntics i 4 modificats**. No és auditoria de tots els fitxers del repositori.

| Família | Resultat observat |
| --- | --- |
| Nucli UC-055: InvoiceService, DocumentJobRepository, FiscalDocumentJobProcessor, renderer PDF, custòdia, repositoris de documents/snapshot, API interna de descàrrega, ruta de factura prèvia, recovery, scripts, migracions documentals i proves no-DB seleccionades | **Blobs idèntics** entre els dos SHA; el 503 inicial d'UC-004 persisteix |
| AGENTS.md, README UC-055, auditoria postmerge/16, índex global de compliment i esborrany de declaració responsable | **Blobs idèntics** |
| Registre canònic de decisions | Modificat per decisions d'altres treballs; consultar-ne sempre l'estat vigent |
| sif/config/ENVIRONMENTS.md i sif/config/sif.php | Modificats: INTRANET DEV/PRE comparteixen host però tenen prefixos de ruta i destins independents |
| sif/config/pay-domain-deployment.json | Modificat: **1505** entrades a sifFiles (abans 1337), sense duplicats textuals; **27/27 paths crítics UC-055 seleccionats encara inclosos** |

**Topologia INTRANET documentada al nou main:**

| Entorn | Base URL | BD INTRA | Destí PAY |
| --- | --- | --- | --- |
| DEV | https://intranet-pre.prisma.cat/intranet-dev/ | intra_dev | PAY-DEV / sif_dev |
| PRE | https://intranet-pre.prisma.cat/intranet-pre/ | intra_pre | PAY-PRE / sif_pre |
| PROD | https://intranet.prisma.cat/ | intranet_prisma | PAY-PROD / factures |

El domini intranet-dev.prisma.cat **no és el destí documentat**. Un mateix host no equival a un mateix entorn: la prova HMAC/ACL d'UC-080 ha d'incloure prefix de ruta, rol, cookies/sessió, origen servidor i absència d'accés creuat. La segregació real al hosting no s'ha provat. Font: [decisió INTRANET 30/10](../../../00-control/01-governanca/DEC-ENV-INTRANET-SHARED-HOST-2026-10-30-01.md).

**Manifest actual:** blob aedc8aa4c8a82640c82a5ded48a330d4f5c9fe2f; environment=development; kind=complete_dev_code_release_requires_server_configuration. La ruta before-payment-document.php hi figura però **continua tornant 503** per codi. El recompte 1337 del dossier 20 és històric del 29/10. No s'han verificat bytes al FTP, DDL aplicada ni flags.

**Fonts legals revisades 02/11:** [BOE RD 1007/2023](https://www.boe.es/eli/es/rd/2023/12/05/1007/con) mostra darrera actualització publicada el **03/12/2025**; les comunicacions d'octubre de 2026 són previsió, no una reforma del text consolidat. Els requisits del QR continuen als arts. 20–21 de l'[Ordre HAC/1177/2024](https://www.boe.es/buscar/act.php?id=BOE-A-2024-22138). Revalidar norma abans de signar/activar.

**Estat de prova:** aquesta comprovació és de blobs i text, no de PHP/MySQL8, HMAC HTTP, QR òptic, custòdia física ni desplegament. L'issue #1087 continua oberta. Els resultats del 29/10 es conserven com a evidència històrica.


### 7.5. Segon avanç de main el 02/11/2026: deu commits més

Després de la reconciliació inicial amb `main@dd9fb575890413e0dae155faa0a2c60c76aef890`, el nou tall és **`main@5586b5c7e4a22498408641fbe9a637043572d3d8`**. La comparació de commits entre els dos talls dona **10 commits nous i 6 paths afectats**: `sif/config/pay-domain-deployment.json` i cinc fitxers de la pàgina WEB de competència digital (`PublicCatalogReadOnlyPage.php`, dos assets i dues proves WEB). No hi consta cap canvi al nucli PHP/SQL documental UC-055 entre aquests dos talls.

El manifest PAY-DEV canvia de blob a **`b1d8812b860e58a3550bcf8e67053b6299e8331b`**, però manté **1505 `sifFiles`**, **cap duplicat de path** i **27/27 paths crítics UC-055 seleccionats presents**. Aquest recompte és de Git, no de FTP ni de codi desplegat.

**Conclusió:** l'annex funcional UC-055/17 i els contractes UC-055/19 continuen basats en blobs de codi centrals coincidents amb el tall revisat; els nous criteris **R18–R21 i AC-55-22–25** expliciten la identitat del job per versió, la representació vigent UC-004 i la diferència amb UC-080. Les proves HTTP/host, MySQL8, òptiques i de versions **encara no estan acreditades**. Aquesta revalidació no autoritza merge, deploy, alteració de versionat ni activació de cap ruta.

### 7.6. Revalidació incremental de main a les 11 h — 02/11/2026

La branca documental estava sincronitzada amb `main@5586b5c7e4a22498408641fbe9a637043572d3d8`. El nou tall comprovat és **`main@0654d87f1fc8b04aba96ddbe10086393998ee27f`**; diferència **37 commits i 29 paths**, concentrats en WEB, evidències de WEB, una decisió de capçalera compartida, el registre canònic de decisions i el manifest PAY. No apareixen canvis directes als fitxers centrals de job, worker, custòdia, renderer, projecció, descàrrega o migracions UC-055 del període. S'han tornat a contrastar blobs concrets del nucli i de la migració `2026_09_16...`, **sense divergències**.

El manifest PAY-DEV passa a blob **`f43c0b717b32255d05f45b12cbb8cdcb5c3d7190`** i manté **1505/1505 paths `sifFiles` únics**, sense altes ni baixes en aquesta llista respecte del tall precedent; la diferència afecta el paquet WEB runtime. La presència dels 27 paths UC-055 seleccionats es manté dins la llista SIF, però no verifica fitxers FTP instal·lats ni permisos.

**Nova dependència d'operació comprovada:** el codi de consulta d'incidents `DocumentJobRepository::findTerminalErrorsWithoutIncident` usa `errors_verifactu.IDEMPOTENCY_KEY`, que només incorpora `2026_09_29_000010_add_incident_lifecycle.sql` (índex `uq_errors_verifactu_idempotency`), no la migració base de `errors_verifactu`. El preflight SQL del dossier 21 i els diagnòstics del 20 són **documentats però NO EXECUTATS**. La cobertura documental passa a **22 requisits i 26 criteris d'acceptació** en aquesta PR, no a 22 comprovacions operatives satisfetes.

**Estat:** codi revisat estàticament i documentació actualitzada; **cap MySQL real, execució de worker, prova HTTP/HMAC, lectura QR, FTP ni declaració responsable aprovada**. La PR segueix sense autorització de merge.

**Actualització immediatament posterior del mateix 02/11:** `main@befc1c18e5e1120c3b4804986b54f874eb9cdacf` incorpora 15 commits addicionals i 8 paths afectats, només WEB, evidències WEB i el manifest PAY. Aquest manifest nou (blob `5c070b1f525664c3d47eff2e65bf24aafba7329e`) manté **exactament els mateixos 1505 paths SIF**, sense altes ni baixes respecte al blob `f43c0b717b32255d05f45b12cbb8cdcb5c3d7190`; únicament augmenta la llista de runtime WEB de 764 a 765. **La nova base Git no és un deploy ni valida l'entorn SIF.**
