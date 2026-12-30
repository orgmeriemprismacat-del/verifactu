# UC-001 — Auditoria documental i traçabilitat a main (29/10/2026)

**Abast:** UC-001 «Emetre o reutilitzar factura». **Tall immutable:** main@6a92f061ab17684dd98edcfbee0cf2b31fc5a7f7 (28/10/2026). **Tipus:** auditoria documental estàtica amb lectures de fitxers GitHub, PR i decisions; **sense execució** de PHP, MySQL, navegador, AEAT, FTP o migracions. **Veredicte:** DOCUMENTACIÓ PARCIAL; aquesta nota és PREPARADA EN BRANCA, NO integrada a main fins a fusió posterior.

No s'infereix desplegament ni estat de les BD reals a partir de main. La feina documental no modifica comportament funcional, secrets, flags o DDL. Les proves històriques no es traslladen a aquest SHA.

## 1. Fonts de veritat i PR

- [AGENTS.md](../../../AGENTS.md), [README projecte](../../../README.md), [README documentació](../../README.md), [README SIF](../../../sif/README.md), [README Intranet](../../../intranet/README.md).
- [Registre de decisions](../../../00-control/01-governanca/registre-decisions.md), [protocol](../../../00-control/01-governanca/PROTOCOL-DECISIONS-2026-10-11.md), [decisió compartida FACTREL](../../../00-control/01-governanca/DEC-UC001-FACTREL-COMPARTIDA-2026-10-18-02.md), [fraccionament](../../../00-control/01-governanca/DECISIONS-FRACCIONAMENT-2026-10-11.md), [governança documental](../../00-governanca-documental/README.md).
- PR #145 (MERGED, 04/10, 04a4847037735df3892008a62b108ebe77c98941), #770 (MERGED, 12/10, a6a4c993795cb7982d479092e357bd1bc27542f6), #809 (MERGED, 12/10 UTC, fb8cd13e93bf3a2d5e19d0d20017eb02f1d04c20), **#939 (MERGED, 18/10, 185da4b8fea1d680ebc603ff665e6b5c47ddecc5)**.
- PR #999, #1015, #936 i #1337 continuaven OPEN al tall de consulta. La seva no-fusió individual **no** prova que el codi estigui absent: #939 va recuperar aportacions. Comparar blobs i mètodes efectius en main. #308 consta CLOSED/SENSE MERGE.
- Issues #294 (acceptació PRE/CSRF/concurrència) i #444 (diagnosi de valors històrics): els acords funcionals sobre NULL, 0, buit i valors invàlids estan registrats; la verificació real MySQL/HTTP està pendent.

**Contradicció documental prioritària:** [README UC-001](README.md) obre amb capçaleres de candidata PREMERGE 18/10 i text que diu «encara DRAFT», quan #939 està MERGED. [Fitxa 00](00-fitxa-i-estat-2026-10-09.md), [inventari 01](01-inventari-i-tracabilitat-2026-10-09.md), [UML 02](02-uml-actual-desenvolupat-i-final.md) i [proves 03](03-proves-evidencies-i-gates-2026-10-09.md) descriuen un main del 09/10; els documents 21 i 26 representen gates d'intranet de 33/35 fitxers, superats pel gate actual que conté 46 dependències de lectura. Preservar-los com a històric; no fer servir els recomptes com a release actual.

## 2. Funcionalitat real inspeccionada

**Emissió central (codi main):** [sif/public/api/factures/issue.php](../../../sif/public/api/factures/issue.php) és POST intern. Llegeix el cos cru; [InternalApiAuthenticator](../../../sif/src/Service/InternalApiAuthenticator.php) + [InternalInvoiceIssueScopeResolver](../../../sif/src/Service/InternalInvoiceIssueScopeResolver.php) controlen actor, HMAC, replay i àmbit; [InternalInvoiceIssuePayloadPolicy](../../../sif/src/Service/InternalInvoiceIssuePayloadPolicy.php) atribueix actor i rebutja AEAT natiu, rectificatives R/R1–R5, la via abans de pagament UC-004 i REDSYS genèric. Error explícit 405 per mètode diferent de POST; error inesperat 500 genèric; la resta de codis provenen d'excepcions SIF i requereixen matriu HTTP executada.

[InvoiceService](../../../sif/src/Service/InvoiceService.php) valida el payload, controla clau idempotent / hash, limitacions de cobertura comercial, any de factura, seqüència i bloqueig de cadena, i deriva a [InvoiceRepository](../../../sif/src/Repository/InvoiceRepository.php) per generar el graf fiscal. La mateixa transacció pot incloure cobrament/assignació inicial i traces. El POST concret inclou ara el camí de l'auditoria UC-086 per payload amb payment (PaymentActionGateway, abans del service); els UML històrics no el mostren. La cua AEAT i el PDF/QR s'executen en processos posteriors al commit: no hi ha acceptació AEAT ni custòdia verificada només perquè s'hagi retornat la factura. La cobertura comercial genèrica continua condicionada a les dades d'operació: no és prova que CURS/PACK/GRUP/fraccions tinguin tots els guards.

**Consulta i frontera de mutació:** [intranet/Uc001InvoicePageCutoverGate.php](../../../intranet/Uc001InvoicePageCutoverGate.php) requereix exactament els flags de pàgina UC-001 i consulta UC-007, fitxers/pins i aprovacions de sessió. UC-005 d'edició és opcional per a lectura. Els dos endpoints de mutació fiscal legacy són tombstones 410; [SifLegacyInvoiceMutationGuard](../../../intranet/SifLegacyInvoiceMutationGuard.php) comprova sempre primer la cobertura SIF per origen. Els dos camps històrics factures.factura_relacionada i inscripcions.FACTURA_RELACIONADA comparteixen semàntica: NULL, 0, buit = no relació legacy; dades malformades o errors MySQLi = 503, no permís implícit. La cerca i descàrrega històrica són un canal separat amb autorització repetida al SIF. No s'ha comprovat sessió o navegador desplegat.

**Entrades / sortides:** petició POST amb payload fiscal autoritzat, idempotency_key, origen i eventual payment; resposta de [JsonResponse](../../../sif/src/Http/JsonResponse.php) amb resultat calculat pel servei. El dossier ha de versionar esquema JSON de petició/resposta, errors i exemples positius/negatius extrets de tests reals: no s'ha trobat aquí un contracte OpenAPI únic i verificat al SHA auditat. Això **no** afirma absència universal d'un document fora dels camins examinats.

## 3. Persistència, contracte tècnic i infraestructura

| Tram | Evidència directa inspeccionada | Límits |
|---|---|---|
| Esquema base | [2026_06_02_000001_create_sif_core.sql](../../../sif/database/migrations/2026_06_02_000001_create_sif_core.sql): factura, factura_linia, fiscal_sequence, fiscal_chain_state, factura_registres, factura_rectificacio, payment_transaction, payment_allocation, fact_rels, fiscal_queue | Esquema inicial: no equival al delta complet de 145 migracions ni a estructura instal·lada |
| Idempotència | [2026_09_21_000007_add_idempotency_payload_hashes.sql](../../../sif/database/migrations/2026_09_21_000007_add_idempotency_payload_hashes.sql) | No s'han executat replays concurrents sobre MySQL8 al SHA actual |
| HMAC / anti-replay | [2026_09_29_000009_add_internal_api_replay_guard.sql](../../../sif/database/migrations/2026_09_29_000009_add_internal_api_replay_guard.sql): internal_api_request, REQUEST_ID únic | No s'ha comprovat el contingut de la BD de l'entorn |
| Projecció WEB | [2026_10_14_000000_prepare_web_invoice_relation_outbox.sql](../../../sif/database/migrations/2026_10_14_000000_prepare_web_invoice_relation_outbox.sql) | L'escriptura WEB requereix worker/flags/DDL i validació per entorn |
| Fronteres DEV/TEST/PRE/PROD | [sif/config/ENVIRONMENTS.md](../../../sif/config/ENVIRONMENTS.md) | És configuració documentada, no inventari efectiu del hosting |
| PDF / QR / AEAT | Dossiers compartits de [compliment fiscal](../../06-compliment-aeat/README.md), [documentació fiscal](../../00-governanca-documental/02-compliment-fiscal.md) i proves especialitzades | No imputar a UC-001 els controls exclusius UC-008/009/080 |

**Límit de transacció:** el commit local no inclou el transport remot AEAT, WEB, email ni un worker PDF executat. Davant ACK remot desconegut, l'operació de recuperació ha de reutilitzar la clau i consultar estats persistits; no emetre una factura substitutiva.

## 4. Inventari i auditoria: àrea → element → estat → evidència → acció

| Àrea | Element | Estat | Evidència | Acció |
|---|---|---|---|---|
| Governança | AGENTS, decisions, jerarquia documental | COMPLET I ACTUALITZAT | AGENTS i DEC-UC001-FACTREL | Mantenir referències |
| Funcional | Identificació, actors, flux principal, alternatives | PARCIAL | Dossiers 00, 45 i 49, baselines antics | Reconciliar exemples/estats amb main actual |
| Funcional | Criteris d'acceptació i casos límit | PARCIAL | Dossier 03, issues #294/#444 | Fixar PASS per SHA, entorn i variant |
| API | Endpoint signat, scope, inputs/errors/output | PARCIAL | issue.php, policy i validador | Versionar taula de camps i errors amb tests |
| Seguretat | HMAC, replay, rols, gates i mutadors 410 | PARCIAL | guard i gate actuals; DEC-UC001 | Revalidació HTTP/autorització a DEV |
| Fiscal | Numeració, any, snapshot, hash, cua i AEAT | PARCIAL | InvoiceService/Repository, migrations; dossier 25 | Matriu normativa i proves per versió |
| Econòmic | Payment inicial, compartició UC-002/086 | PARCIAL | issue.php PaymentActionGateway i InvoiceService | Actualitzar seqüència, contracte audit i tests |
| BD | Entitats i migracions | PARCIAL | quatre SQL inspeccionats i catàleg migration | Delta complet i traça aplicació schema |
| PDF/QR | Jobs, bytes immutables i enllaç registre | PARCIAL | dossier 35/40/45 + UC-080 | Proves worker/custòdia/QR actuals |
| Compartit | Declaració responsable SIF | PARCIAL | índex de compliment; esborrany històric | Validar versió global, signar en fase corresponent |
| UML | Casos, activitats, seqüències, estats, classes | DESACTUALITZAT | 02, 21, 26 (09–12/10) | Enllaçar addenda 52 i revalidar render |
| UML | Diagrama ER específic / delta | PARCIAL | SQL base; addenda 52 en aquesta branca | Contrastar totes les FK amb schema final |
| Proves | Matriu UC-001 | PARCIAL | 03 i runners UC001 | Enllaçar outputs nous del SHA |
| Validació | MySQL8/HTTP/navegador/PRE actuals | NO VERIFICABLE | No s'han executat en aquesta auditoria | Evidència reproductible per SHA i entorn |
| Navegació | Estat del README UC-001 | DESACTUALITZAT | Premerge #939 encara destacat | Capçalera de vigència nova |

### Cobertura documental estricta

**Criteri:** 10 blocs documentals requerits: (1) governança/decisions, (2) model central, (3) dossier funcional actualitzat, (4) contracte API, (5) BD/DDL complet, (6) matriu normativa, (7) UML al SHA, (8) matriu de proves actual, (9) evidència d'execució actual, (10) índex d'estat/navegació actual. Amb exigència de contingut coherent i referències vigents, **2/10 = 20% complet i actualitzat**, **7/10 parcials/desactualitzats**, **1/10 no verificable**. Aquest percentatge és de *completitud documental estricta*, no de funcionalitat implementada, ni de presència de fitxers; les dues categories completades són governança i descripció del nucli central. L'addenda 52 i aquesta auditoria queden preparades en branca i no augmenten automàticament la cobertura integrada a main.

## 5. Matriu requisit → document → diagrama → codi → prova → estat

| Requisit | Document | Diagrama | Codi | Prova escrita / execució al SHA | Estat |
|---|---|---|---|---|---|
| POST HMAC i rol | 00, 01, 35 | 02/D-01 | public/api/factures/issue.php; InternalApiAuthenticator | InvoiceIssueHttpEndpointTest (inspecció de font); HTTP real NO EXECUTAT | PARCIAL |
| Tancar via genèrica rectificativa/UC004/Redsys | 35, 45, 49 | 02/D-01 + 52 | InternalInvoiceIssuePayloadPolicy | InternalInvoiceIssuePayloadPolicyTest; HEAD NO EXECUTAT | PARCIAL |
| Reutilització idempotent i no duplicats | 00, 03, 45 | 02/D-01/D-04 | InvoiceService, InvoiceRepository | IssueInvoiceTest i PayloadIdempotencyFlowTest; HEAD NO EXECUTAT | PARCIAL |
| Seqüència/any/locks/hash | 00, 01, 25 | 02/D-01/D-03, 52/ER | FiscalSequenceRepository, InvoiceRepository, FiscalYearResolver | IssueInvoiceTest, FiscalYearResolverTest; MySQL actual NO EXECUTAT | PARCIAL |
| Snapshot AEAT / registre d'alta | 00, 35, compliment AEAT | 02/D-02, 52/ER | FiscalSnapshotFactory, RegistrationSnapshot, FiscalMapper | AeatFiscalMapperTest i IssueInvoiceTest; HEAD NO EXECUTAT | PARCIAL |
| Payment inicial i auditoria de moviment | 45, 49 i UC-086 | 52/seqüència | issue.php, PaymentActionGateway, InvoiceService | UC-086/composició compartida; HEAD NO EXECUTAT | PARCIAL |
| PDF immutable i QR | 35, 40, UC-080 | 02/D-02 + diagrames compartits | DocumentJobRepository/worker | FiscalDocumentJobProcessorTest; custòdia d'entorn NO VERIFICADA | PARCIAL |
| AEAT postcommit i errors | 03, 35, UC-008/009 | 02/D-02 + compartits | fiscal_queue / worker AEAT | FiscalQueueProcessorTest; AEAT entorn NO VERIFICAT | PARCIAL |
| Lectura UC-007 vs edició UC-005 | 15–19, 45–49, UC-007 | 21,26 històrics; 52 | Uc001InvoicePageCutoverGate | UC001/UC007 scripts; navegador NO EXECUTAT | PARCIAL |
| Relacions legacy i fail-closed | 43–45, DEC-UC001-FACTREL | 52/activitat | SifLegacyInvoiceMutationGuard | test-uc007-legacy-relation-mysqli; dades reals NO VERIFICADES | PARCIAL |
| Projecció WEB després del commit | 35,45, UC-014/088 | 02/D-02, 52/seqüència | web_invoice_relation_outbox + worker | Proves outbox compartides; DEV/PRE NO VERIFICATS | PARCIAL |

**Qualitat de proves:** el fitxer InvoiceIssueHttpEndpointTest comprova fragments de codi amb stringContainsString; per si sol no acredita un POST HMAC real ni un test E2E HTTP. Els scripts [run-uc001-code-complete-no-db.sh](../../../sif/tests/run-uc001-code-complete-no-db.sh) i altres runners consten a main, però no s'han executat sobre aquest SHA en aquesta passada.

## 6. UML necessari, existent i pendent

- Cas d'ús i frontera actors: **necessari; existent** a [02/D-00](02-uml-actual-desenvolupat-i-final.md), però ús de flowchart com a vista de relacions; revalidar dependències post-merge.
- Activitat (reintents, errors, legacy): **necessària; existent** a [02/D-04/D-05](02-uml-actual-desenvolupat-i-final.md); la vista antiga de pàgina és desactualitzada.
- Seqüència (API, transacció i postcommit): **necessària; existent** a 02 i **delta actual** a [52](52-uml-delta-main-2026-10-29.md) per UC-086 i workers.
- Estats factura/document/cua: **necessaris; existent** a 02/D-06; els cicles específics de document i AEAT són compartits, evitar duplicació.
- Components/classes: **necessari; existent** a 02/D-02/D-03; revisar constructor de InvoiceService actual i PaymentActionGateway.
- ER de taules afectades: **necessari; addenda parcial** a [52](52-uml-delta-main-2026-10-29.md), únicament relacions acreditades per esquema base inspeccionat.
- Desplegament: **no cal un UML específic UC-001**; enllaçar [arquitectura WWW/PAY](../../01-arquitectura-i-context/SEPARACIO-WWW-PAY-2026-10-11.md) i ENVIRONMENTS.

**Comptatge:** 6 tipus necessaris; 5 ja tenien una representació versionada a main però amb base antiga, 1 (ER focal) es prepara en addenda. **0/6 certificats al SHA actual** fins a validació de semàntica completa i render, encara que hi hagi 6 fonts disponibles després de la branca.

## 7. VeriFactu/SIF: obligació vs decisió tècnica

**Impacte fiscal DIRECTE.** Fonts normatives oficials verificades el 29/10/2026:
- RD 1007/2023 consolidat: https://www.boe.es/buscar/act.php?id=BOE-A-2023-24840
- Ordre HAC/1177/2024: https://www.boe.es/buscar/act.php?id=BOE-A-2024-22138
- AEAT modalitats: https://sede.agenciatributaria.gob.es/Sede/iva/sistemas-informaticos-facturacion-verifactu/cuestiones-generales/modalidades-cumplimiento-obligaciones.html
- AEAT declaració responsable: https://sede.agenciatributaria.gob.es/Sede/iva/sistemas-informaticos-facturacion-verifactu/cuestiones-generales/certificacion-sistemas-informaticos_.html

Obligacions reglamentàries a verificar per **sistema/versió**, no una declaració independent per UC: registres, hash i encadenament, traçabilitat i inalterabilitat, contingut fiscal/QR, conservació i accés, modalitat de remissió i, quan pertoqui, declaració responsable accessible de la versió i components. En NO VERI*FACTU existeixen exigències addicionals de signatura i registre d'esdeveniments que no s'han de projectar automàticament a VERI*FACTU. Mermaid, ADR, manifest de PR, carpetes i CI són controls **interns** recomanables, no documents legalment exigits individualment per cada UC.

[Índex fiscal global](../../00-governanca-documental/02-compliment-fiscal.md) encara classifica la declaració responsable com a **esborrany històric, NO SIGNAT**. La vigència normativa de calendari s'ha de consultar al BOE (la comunicació del 05/10/2026 sobre eventual 2028 no substitueix una norma publicada). Sense configuració i proves efectives, **no certificar compliment total**.

## 8. Pendents concrets i criteri de tancament

1. Actualitzar fitxa funcional i contracte d'API amb versió/JSON/codis reals, errors/rollback i callers; conservar documents 00–50 com a historial datat.
2. Revalidar UML de 02/21/26 amb HEAD incloent UC-086 i diferenciar clarament «main» de «PRODUCCIÓ». Addenda 52 no és certificació visual.
3. Completar ER segons migracions efectives i traça d'aplicació sobre sif_dev/sif_test/sif_pre, sense executar DDL des d'aquesta auditoria.
4. Executar runner UC-001 sobre checkout exacte del HEAD, MySQL8, dos processos, POST HMAC real, regressions de guard MySQLi, navegador UC-007/005 i recuperació PDF/AEAT. Capturar stdout/exit code, horari, hash, entorn i fixtures sanejades.
5. Verificar igualment els fronts dependents UC-002/003/004/005/007/008/009/014/015/016/023/074/080/086 sense confondre tests compartits amb certificació individual.
6. Revalidar declaració responsable global del SIF i matriu de requisits reglamentaris abans de signar/publicar i activar.
7. Després de proves documentals, actualitzar índex i reavaluar percentatge; només llavors etiquetar DOCUMENTACIÓ COMPLETA si s'integra amb main.

**Veredicte del tall:** DOCUMENTACIÓ PARCIAL. La PR d'aquesta nota pot quedar DOCUMENTACIÓ PREPARADA, però fins a la integració no converteix la UC en «COMPLETA». **Desenvolupament, verificació funcional, fiscalitat, hosting i desplegament són eixos independents.**
